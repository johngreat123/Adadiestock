import { create } from 'zustand'
import { db } from '../store/dexieDB'
import { api, ApiError, setConnectivityHandler } from './api'
import { cacheCatalogue } from './offlineDB'
import { shop, type Product } from './shop'

/**
 * Sends sales made offline to the server, oldest first.
 *
 * - Each sale keeps its idempotency key, so a retry after a dropped
 *   connection can never create a duplicate (the server returns the same sale).
 * - No connection → stop and try again later.
 * - The server refuses a sale (e.g. stock ran out meanwhile) → it moves to
 *   "conflicts" for the owner to resolve. Nothing is discarded silently.
 */
interface SyncState {
  online: boolean
  syncing: boolean
  pending: number
  conflicts: number
  lastSyncAt: string | null
  refresh: () => Promise<void>
}

export const useSyncStore = create<SyncState>()((set) => ({
  online: typeof navigator === 'undefined' ? true : navigator.onLine,
  syncing: false,
  pending: 0,
  conflicts: 0,
  lastSyncAt: null,
  refresh: async () => set({ pending: await db.pendingSales.count(), conflicts: await db.conflicts.count() }),
}))

let running: Promise<void> | null = null

export function syncNow(): Promise<void> {
  running ??= run().finally(() => { running = null })
  return running
}

async function run(): Promise<void> {
  const store = useSyncStore.getState()
  if (!navigator.onLine) return
  useSyncStore.setState({ syncing: true })
  try {
    const queue = await db.pendingSales.orderBy('created_at').toArray()
    for (const sale of queue) {
      try {
        await shop.createSale(sale.payload)
        await db.pendingSales.delete(sale.key)
      } catch (e) {
        const err = e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', String(e))
        if (err.status === 0 || err.status >= 500 || err.status === 429) {
          await db.pendingSales.update(sale.key, { attempts: sale.attempts + 1, last_error: err.message })
          break // offline or server trouble: keep the rest queued, in order
        }
        if (err.status === 401) break // signed out: sync after the next sign-in
        await db.transaction('rw', db.pendingSales, db.conflicts, async () => {
          await db.conflicts.put({ ...sale, code: err.code, message: err.message, errors: err.errors, failed_at: new Date().toISOString() })
          await db.pendingSales.delete(sale.key)
        })
      }
    }
    useSyncStore.setState({ lastSyncAt: new Date().toISOString() })
  } finally {
    useSyncStore.setState({ syncing: false })
    await store.refresh()
  }
}

/** Start listening for connectivity and retry periodically. Call once at startup. */
export function startSync(): void {
  const update = () => {
    useSyncStore.setState({ online: navigator.onLine })
    if (navigator.onLine) void syncNow()
  }
  // Wi-Fi can be "on" with no internet: trust whether the server answers.
  setConnectivityHandler((reachable) => {
    const was = useSyncStore.getState().online
    if (was !== reachable) useSyncStore.setState({ online: reachable })
    if (reachable && !was) void syncNow()
  })
  window.addEventListener('online', update)
  window.addEventListener('offline', update)
  document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && void syncNow())
  setInterval(() => void syncNow(), 30_000)
  void useSyncStore.getState().refresh()
  void syncNow()
}

/** Resolve a conflict by sending a corrected sale (same key: still one sale at most). */
export async function retryConflict(key: string, items: { product_id: number; qty: number }[]): Promise<void> {
  const c = await db.conflicts.get(key)
  if (!c) return
  await shop.createSale({ ...c.payload, items })
  await db.conflicts.delete(key)
  await useSyncStore.getState().refresh()
}

/** The owner decided this sale should not be recorded (explicit, never automatic). */
export async function discardConflict(key: string): Promise<void> {
  await db.conflicts.delete(key)
  await useSyncStore.getState().refresh()
}

/** Download the whole active catalogue (all pages) into the device cache. */
export async function refreshCatalogue(): Promise<void> {
  if (!navigator.onLine) return
  const all: Product[] = []
  for (let page = 1; page <= 50; page++) {
    const { data, meta } = await api.list<Product[]>(`/products?per_page=100&page=${page}`)
    all.push(...data)
    if (page >= Number(meta.last_page ?? 1)) break
  }
  await cacheCatalogue(all)
}
