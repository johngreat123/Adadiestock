import { ArrowDown, CheckCircle2, Database, Loader2, Sparkles, TriangleAlert } from 'lucide-react'
import { api } from '../services/api'
import { useEffect, useRef, useState } from 'react'
import { registerSW } from 'virtual:pwa-register'
import { CURRENT, latestBuild, versionLabel, type BuildInfo } from '../lib/version'
import { useCartStore } from '../store/useCartStore'
import { UPDATE_CHECK_EVENT, useNotifications } from '../store/useNotifications'

/** Fallback check when the live connection is down (the server normally tells us at once). */
const CHECK_EVERY = 5 * 60 * 1000
/** Seconds the pop-up counts down before updating by itself. */
const AUTO_SECONDS = 10
const SNOOZE_MS = 10 * 60 * 1000
const UPDATED_FROM = 'shopstock-updated-from'
/** Screens where a reload would lose what is being typed. */
const FORM_SCREEN = /\/(new|edit|import)(\/|$)|^\/(stock-count|change-password|register|setup)(\/|$)/

/** Why the update must wait a little, or null when it is safe now. */
function busyReason(): string | null {
  if (Object.keys(useCartStore.getState().lines).length > 0) return 'after this sale'
  if (FORM_SCREEN.test(window.location.pathname)) return 'when you finish this screen'
  if (document.querySelector('[role=dialog]')) return 'when you close this window'
  const a = document.activeElement
  if (a && ['INPUT', 'TEXTAREA', 'SELECT'].includes(a.tagName)) return 'when you finish typing'
  return null
}

export type CheckResult = 'new' | 'latest' | 'offline' | 'error'
let manualCheck: (() => Promise<CheckResult>) | null = null
/** More → Check for updates. Shows the update pop-up when there is a new version. */
export const checkForUpdates = (): Promise<CheckResult> => manualCheck?.() ?? Promise.resolve('latest')

/**
 * When a new version is uploaded, the server tells every phone at once (a
 * live "app.update" notification). This pops up with the version on this
 * phone and the new one and — unless the developer turned automatic updates
 * off — counts down and updates by itself: database first, then one reload,
 * so every screen shows the new version and fresh figures. It never updates
 * in the middle of a sale, a form or while typing: it waits, then goes on.
 * In the background (app not on screen) it updates straight away.
 */
export function UpdatePrompt() {
  const [ready, setReady] = useState(false)
  const [latest, setLatest] = useState<BuildInfo | null>(null)
  const [snoozed, setSnoozed] = useState(false)
  const [busy, setBusy] = useState(false)
  const [auto, setAuto] = useState(true)
  const [countdown, setCountdown] = useState<number | null>(null)
  const [waitFor, setWaitFor] = useState<string | null>(null)
  const applying = useRef(false)
  const [db, setDb] = useState<{ state: 'busy' | 'ok' | 'error'; text: string } | null>(null)
  const update = useRef<((reload?: boolean) => Promise<void>) | null>(null)
  const reg = useRef<ServiceWorkerRegistration | undefined>(undefined)

  useEffect(() => {
    update.current = registerSW({
      immediate: true,
      onNeedRefresh: () => {
        setReady(true)
        setSnoozed(false)
        void Promise.all([latestBuild(), autoUpdates()]).then(([b, on]) => {
          setLatest(b)
          setAuto(on)
          if (!on) useNotifications.getState().addLocal({ type: 'app.update', title: 'Update available', body: `New version ${b ? versionLabel(b) : ''} is ready. Tap Update now.`, link: null })
        })
      },
      onRegisteredSW: (_url, r) => { reg.current = r },
    })

    // Look for a new version now and then, and whenever the app is opened again.
    const check = async () => {
      if (!navigator.onLine) return
      const b = await latestBuild()
      if (b && b.built !== CURRENT.built) {
        setLatest(b)
        setAuto(await autoUpdates())
        await reg.current?.update().catch(() => undefined)
        // No service worker (plain http): a reload is all it takes.
        if (!navigator.serviceWorker?.controller) { setReady(true); setSnoozed(false) }
      }
    }
    // The server says a new version is ready: look now, not in 5 minutes.
    const onSignal = () => { setSnoozed(false); void check() }
    window.addEventListener(UPDATE_CHECK_EVENT, onSignal)

    // Just updated: say so.
    const from = sessionStorage.getItem(UPDATED_FROM)
    if (from) {
      sessionStorage.removeItem(UPDATED_FROM)
      if (from !== CURRENT.built) {
        useNotifications.setState({ toast: { id: 'local-updated', type: 'app.update', title: `Updated ✓ ShopStock ${versionLabel(CURRENT)}`, body: 'You have the newest version. Everything on screen is fresh.', link: null, read: true, created_at: new Date().toISOString() } })
      }
    }
    manualCheck = async () => {
      if (!navigator.onLine) return 'offline'
      const b = await latestBuild()
      if (!b) return navigator.onLine ? 'error' : 'offline'
      if (b.built === CURRENT.built) return 'latest'
      setLatest(b)
      await reg.current?.update().catch(() => undefined)
      setSnoozed(false)
      setReady(true)
      return 'new'
    }
    const t = setInterval(() => void check(), CHECK_EVERY)
    document.addEventListener('visibilitychange', check)
    const first = setTimeout(() => void check(), 5000)
    return () => { manualCheck = null; clearInterval(t); clearTimeout(first); document.removeEventListener('visibilitychange', check); window.removeEventListener(UPDATE_CHECK_EVENT, onSignal) }
  }, [])

  // Automatic update: count down, wait while the phone is busy, then go.
  useEffect(() => {
    if (!ready || !auto || snoozed || busy) { setCountdown(null); return }
    const tick = () => {
      if (applying.current) return
      const reason = busyReason()
      if (reason) { setWaitFor(reason); setCountdown(null); return }
      setWaitFor(null)
      // Not on screen: nobody is looking, update now.
      if (document.visibilityState === 'hidden') { void apply(); return }
      setCountdown((c) => {
        const next = c === null ? AUTO_SECONDS : c - 1
        if (next <= 0) void apply()
        return Math.max(next, 0)
      })
    }
    tick()
    const t = setInterval(tick, 1000)
    return () => clearInterval(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ready, auto, snoozed, busy])

  // "Not now" comes back after a while.
  useEffect(() => {
    if (!snoozed || !auto) return
    const t = setTimeout(() => setSnoozed(false), SNOOZE_MS)
    return () => clearTimeout(t)
  }, [snoozed, auto])

  if (!ready || snoozed) return null

  async function apply() {
    if (applying.current) return
    applying.current = true
    setBusy(true)
    setCountdown(null)
    // First the server: new tables and columns for the new version (a backup is made first).
    setDb({ state: 'busy', text: 'Updating the database…' })
    try {
      const r = await api.post<{ ok: boolean; applied: number; waiting: number; error: string | null }>('/update/database')
      setDb(r.ok
        ? { state: 'ok', text: r.applied ? `Database updated ✓ ${r.applied} change${r.applied === 1 ? '' : 's'} applied` : 'Database up to date ✓' }
        : { state: 'error', text: `Database not updated: ${r.error ?? 'try again'}. Support can tap Update database.` })
      if (!r.ok) { setBusy(false); applying.current = false; return }
    } catch {
      setDb({ state: 'ok', text: 'Offline: the database updates when you are back online' })
    }
    await new Promise((done) => setTimeout(done, 900))
    // A new version that is still downloading: wait for it first.
    const installing = reg.current?.installing
    if (installing) {
      await new Promise<void>((done) => {
        installing.addEventListener('statechange', () => { if (installing.state !== 'installing') done() })
        setTimeout(done, 8000)
      })
    }
    sessionStorage.setItem(UPDATED_FROM, CURRENT.built)
    await update.current?.(true)
    // If the browser did not reload by itself, do it once.
    setTimeout(() => window.location.reload(), 1500)
  }

  return (
    <div data-tour-allow className="fixed inset-x-0 bottom-0 z-[65] mx-auto max-w-[600px] px-3 pb-[max(env(safe-area-inset-bottom),12px)]" role="alertdialog" aria-labelledby="update-title">
      <div className="animate-rise rounded-[30px] bg-inverse p-5 text-white shadow-[0_20px_60px_rgb(28_28_28/0.35)]">
        <div className="flex items-center gap-3">
          <span className="grid size-12 shrink-0 place-items-center rounded-full bg-sun text-ink"><Sparkles className="size-6" /></span>
          <div className="min-w-0">
            <h2 id="update-title" className="text-[19px] font-semibold leading-tight">{auto ? 'Updating ShopStock' : 'Update available'}</h2>
            <p className="text-[13.5px] text-white/70" aria-live="polite">
              {busy ? 'Updating now…' : !auto ? 'A new version of ShopStock is ready.' : waitFor ? `New version ready — updates ${waitFor}.` : `New version ready — updating in ${countdown ?? AUTO_SECONDS}s.`}
            </p>
          </div>
        </div>

        <div className="mt-4 rounded-[20px] bg-card/10 p-3 text-[14px]">
          <div className="flex items-center justify-between gap-3">
            <span className="text-white/60">On this phone</span>
            <span className="font-medium tabular-nums">{versionLabel(CURRENT)}</span>
          </div>
          <ArrowDown className="mx-auto my-1 size-4 text-white/40" aria-hidden />
          <div className="flex items-center justify-between gap-3">
            <span className="text-white/60">New version</span>
            <span className="font-semibold text-sun tabular-nums">{latest ? versionLabel(latest) : 'Ready'}</span>
          </div>
        </div>
        {auto && !busy && !waitFor && (
          <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-card/15" aria-hidden>
            <div className="h-full rounded-full bg-sun transition-[width] duration-1000 ease-linear" style={{ width: `${(((AUTO_SECONDS - (countdown ?? AUTO_SECONDS)) / AUTO_SECONDS) * 100).toFixed(0)}%` }} />
          </div>
        )}
        <p className="mt-2 text-[12.5px] text-white/60">Your sales, stock and anything saved offline stay as they are.</p>
        {db && (
          <p role="status" className={`mt-2 flex items-center gap-2 rounded-2xl px-3 py-2 text-[13px] ${db.state === 'error' ? 'bg-danger text-white' : 'bg-card/10'}`}>
            {db.state === 'busy' ? <Loader2 className="size-4 animate-spin" /> : db.state === 'ok' ? <CheckCircle2 className="size-4 text-sun" /> : <TriangleAlert className="size-4" />}
            <Database className="size-4 opacity-60" /> {db.text}
          </p>
        )}

        <div className="mt-4 grid grid-cols-[1fr_1.6fr] gap-2">
          <button type="button" onClick={() => setSnoozed(true)} className="h-13 rounded-full bg-card/10 py-3.5 text-[15px] font-medium">{auto ? 'Not now' : 'Later'}</button>
          <button type="button" onClick={() => void apply()} disabled={busy}
            className="flex items-center justify-center gap-2 rounded-full bg-sun py-3.5 text-[16px] font-semibold text-ink disabled:opacity-70">
            {busy && <Loader2 className="size-5 animate-spin" />} Update now
          </button>
        </div>
      </div>
    </div>
  )
}

/** Whether the developer lets phones update by themselves (default yes). */
async function autoUpdates(): Promise<boolean> {
  try {
    const r = await api.get<{ auto_update: boolean }>('/release')
    return r.auto_update !== false
  } catch {
    return true
  }
}
