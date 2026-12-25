import { RefreshCw, Wrench } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import { useAuthStore } from '../store/useAuthStore'

/**
 * Support switched on maintenance mode: the app shows "back soon" instead of
 * working. It checks again every minute and when the app is opened, and lets
 * itself go as soon as support switches it off (or its end time passes).
 */
export function MaintenanceGate({ children }: { children: ReactNode }) {
  const info = useAuthStore((s) => s.user?.maintenance ?? null)
  const refreshMe = useAuthStore((s) => s.refreshMe)
  const logout = useAuthStore((s) => s.logout)
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    if (!info) return
    const t = setInterval(() => void refreshMe().catch(() => undefined), 60_000)
    return () => clearInterval(t)
  }, [info, refreshMe])

  if (!info) return children
  const until = info.until ? new Date(info.until) : null
  return (
    <main className="grid min-h-dvh place-items-center bg-cream px-6 text-center" role="alert">
      <div className="max-w-[420px]">
        <span className="mx-auto grid size-20 place-items-center rounded-[26px] bg-gradient-to-br from-[#FCEB8E] to-[#F39A5B] shadow-soft">
          <Wrench className="size-10 text-ink" />
        </span>
        <h1 className="mt-6 text-[26px] font-semibold tracking-tight">Back soon</h1>
        <p className="mt-3 text-[16px] text-ink-soft">{info.message}</p>
        {until && <p className="mt-2 text-[14px] text-ink-soft">Expected back by {until.toLocaleString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}.</p>}
        <p className="mt-2 text-[13px] text-ink-soft">Sales you already made on this phone are kept and sent when the app is back.</p>
        <button type="button" disabled={busy} onClick={() => { setBusy(true); void refreshMe().catch(() => undefined).finally(() => setBusy(false)) }}
          className="mt-7 inline-flex h-12 items-center gap-2 rounded-full bg-ink px-6 text-[15px] font-semibold text-white disabled:opacity-60">
          <RefreshCw className={`size-4 ${busy ? 'animate-spin' : ''}`} /> Try again
        </button>
        <button type="button" onClick={() => void logout()} className="mt-4 block w-full text-[14px] font-medium text-ink-soft underline">Sign out</button>
      </div>
    </main>
  )
}
