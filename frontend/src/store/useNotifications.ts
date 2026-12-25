import { create } from 'zustand'
import { api, apiBase, currentToken } from '../services/api'
import { CURRENT } from '../lib/version'
import { deviceId } from '../lib/device'

export interface AppNote {
  id: number | string
  type: string
  title: string
  body: string | null
  link: string | null
  read: boolean
  created_at: string
}

interface NotesState {
  items: AppNote[]
  unread: number
  /** The newest note that arrived live (shown as a banner for a few seconds). */
  toast: AppNote | null
  connected: boolean
  load: () => Promise<void>
  markAllRead: () => Promise<void>
  /** Remove notifications from the list (and the server): some ids, or 'all'. */
  clear: (ids: AppNote['id'][] | 'all') => Promise<void>
  addLocal: (note: Omit<AppNote, 'id' | 'read' | 'created_at'>) => void
  dismissToast: () => void
  start: () => void
  stop: () => void
}

/** Fired when the server says a new version is ready: UpdatePrompt checks at once. */
export const UPDATE_CHECK_EVENT = 'shopstock:update-check'

/** Silent signals: acted on, never listed under the bell. */
const SIGNALS = ['app.refresh', 'notes.changed']

/** The developer asked every open app to reload its figures. */
function refreshEverything() {
  void import('../lib/refresh').then(({ refreshData }) => refreshData()).catch(() => undefined)
  void import('../services/syncManager').then(({ refreshCatalogue }) => refreshCatalogue()).catch(() => undefined)
  void import('./useAuthStore').then(({ useAuthStore }) => useAuthStore.getState().refreshMe()).catch(() => undefined)
}

let controller: AbortController | null = null
let running = false
let lastId = 0

/**
 * Notifications: the bell list plus a live connection (server-sent events
 * read with fetch, so the sign-in token goes along). The server closes each
 * connection after ~25 s; we reconnect from the last id, so nothing is lost.
 */
export const useNotifications = create<NotesState>()((set, get) => {
  function receive(note: AppNote) {
    if (get().items.some((n) => n.id === note.id)) return
    lastId = Math.max(lastId, Number(note.id) || 0)
    // Signals from the developer, not messages for the bell.
    if (note.type === 'app.refresh') { refreshEverything(); return }
    if (note.type === 'notes.changed') { void get().load().catch(() => undefined); return }
    if (note.type === 'app.update') window.dispatchEvent(new Event(UPDATE_CHECK_EVENT))
    set((s) => ({ items: [note, ...s.items].slice(0, 80), unread: s.unread + (note.read ? 0 : 1), toast: note }))
    // Access or look changed by the developer: take it up straight away.
    if (note.type === 'access.changed' || note.type === 'layout.changed') {
      void import('./useAuthStore').then(({ useAuthStore }) => useAuthStore.getState().refreshMe()).catch(() => undefined)
    }
  }

  async function connectOnce(): Promise<void> {
    const token = currentToken()
    if (!token) throw new Error('signed out')
    controller = new AbortController()
    const r = await fetch(`${apiBase}/notifications/stream?after=${lastId}`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'text/event-stream', 'Last-Event-ID': String(lastId), 'X-App-Build': CURRENT.built, 'X-App-Version': CURRENT.version, 'X-Device-Id': deviceId() },
      signal: controller.signal,
      cache: 'no-store',
    })
    if (!r.ok || !r.body) throw new Error(`stream ${r.status}`)
    set({ connected: true })
    const reader = r.body.getReader()
    const decoder = new TextDecoder()
    let buffer = ''
    for (;;) {
      const { value, done } = await reader.read()
      if (done) break
      buffer += decoder.decode(value, { stream: true })
      let cut
      while ((cut = buffer.indexOf('\n\n')) >= 0) {
        const block = buffer.slice(0, cut)
        buffer = buffer.slice(cut + 2)
        let event = 'message'
        let data = ''
        for (const line of block.split('\n')) {
          if (line.startsWith('event:')) event = line.slice(6).trim()
          else if (line.startsWith('data:')) data += line.slice(5).trim()
        }
        if (event === 'notification' && data) receive(JSON.parse(data) as AppNote)
        if (event === 'unread' && data) set({ unread: Number(data) || 0 })
      }
    }
  }

  async function loop() {
    let wait = 1000
    while (running) {
      if (!navigator.onLine || document.visibilityState === 'hidden') {
        set({ connected: false })
        await new Promise((r) => setTimeout(r, 3000))
        continue
      }
      try {
        await connectOnce()
        wait = 1000 // normal end of a connection: reconnect quickly
      } catch {
        if (!running) break
        wait = Math.min(wait * 2, 30_000)
      }
      set({ connected: false })
      await new Promise((r) => setTimeout(r, wait))
    }
  }

  return {
    items: [],
    unread: 0,
    toast: null,
    connected: false,

    load: async () => {
      const { data: all, meta } = await api.list<AppNote[]>('/notifications')
      lastId = Math.max(lastId, ...all.map((n) => Number(n.id) || 0))
      const data = all.filter((n) => !SIGNALS.includes(n.type))
      const local = get().items.filter((n) => typeof n.id === 'string')
      set({ items: [...local, ...data], unread: Number(meta.unread ?? 0) + local.filter((n) => !n.read).length })
    },

    markAllRead: async () => {
      set((s) => ({ items: s.items.map((n) => ({ ...n, read: true })), unread: 0 }))
      await api.post('/notifications/read').catch(() => undefined)
    },

    clear: async (ids) => {
      const before = get().items
      const gone = ids === 'all' ? before : before.filter((n) => ids.includes(n.id))
      const left = before.filter((n) => !gone.includes(n))
      set({ items: left, unread: Math.max(0, get().unread - gone.filter((n) => !n.read).length) })
      const serverIds = gone.map((n) => n.id).filter((id): id is number => typeof id === 'number')
      if (ids !== 'all' && serverIds.length === 0) return
      try {
        const r = await api.post<{ unread: number }>('/notifications/clear', ids === 'all' ? { all: true } : { ids: serverIds })
        set({ unread: r.unread + get().items.filter((n) => typeof n.id === 'string' && !n.read).length })
      } catch (e) {
        set({ items: before }) // could not reach the server: put them back
        throw e
      }
    },

    addLocal: (note) => {
      const id = `local-${note.type}`
      if (get().items.some((n) => n.id === id)) return
      const full: AppNote = { ...note, id, read: false, created_at: new Date().toISOString() }
      set((s) => ({ items: [full, ...s.items], unread: s.unread + 1, toast: full }))
    },

    dismissToast: () => set({ toast: null }),

    start: () => {
      if (running) return
      running = true
      void get().load().catch(() => undefined)
      void loop()
    },

    stop: () => {
      running = false
      controller?.abort()
      lastId = 0
      set({ items: [], unread: 0, toast: null, connected: false })
    },
  }
})
