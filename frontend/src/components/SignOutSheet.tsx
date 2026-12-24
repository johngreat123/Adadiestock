import { createPortal } from 'react-dom'
import { CircleCheck, CloudUpload, Loader2, LogOut, ShieldCheck, Smartphone, TriangleAlert } from 'lucide-react'
import { useEffect, useState } from 'react'
import { syncNow, useSyncStore } from '../services/syncManager'
import { useAuthStore } from '../store/useAuthStore'

type Phase = 'ask' | 'leaving' | 'bye'

/**
 * "Wish to leave?" — a frosted-glass pop-up before signing out. It checks
 * that every sale made offline has reached the server, offers to send them
 * first, then waves goodbye.
 */
export function SignOutSheet({ open, onClose }: { open: boolean; onClose: () => void }) {
  const user = useAuthStore((s) => s.user)
  const logout = useAuthStore((s) => s.logout)
  const { pending, conflicts, online, syncing } = useSyncStore()
  const [phase, setPhase] = useState<Phase>('ask')
  const [closing, setClosing] = useState(false)

  useEffect(() => {
    if (!open) return
    setPhase('ask')
    setClosing(false)
    void useSyncStore.getState().refresh()
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') stay() }
    window.addEventListener('keydown', esc)
    return () => window.removeEventListener('keydown', esc)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open])

  if (!open || !user) return null

  function stay() {
    setClosing(true)
    setTimeout(onClose, 220)
  }

  async function leave() {
    setPhase('leaving')
    await Promise.all([logout().catch(() => undefined), new Promise((r) => setTimeout(r, 700))])
    // logout() clears the session; the app moves to the sign-in screen on its own.
  }

  const unsent = pending + conflicts
  const first = user.name.split(' ')[0] ?? user.name
  const since = user.last_login_at
    ? new Date(user.last_login_at).toLocaleString(undefined, { weekday: 'short', hour: '2-digit', minute: '2-digit' })
    : null

  return createPortal((
    <div className={`fixed inset-0 z-[70] mx-auto flex max-w-[600px] items-end justify-center p-3 pb-[max(env(safe-area-inset-bottom),12px)] sm:items-center ${closing ? 'animate-out-fade' : 'animate-fade'}`}
      role="alertdialog" aria-modal="true" aria-labelledby="leave-title" aria-describedby="leave-body">
      {/* Backdrop: dimmed, blurred, with slow drifting colour */}
      <button type="button" aria-label="Stay signed in" onClick={stay} className="absolute inset-0 overflow-hidden bg-black/35 backdrop-blur-md">
        <span className="animate-blob absolute -left-16 top-[18%] size-64 rounded-full bg-sun/70 blur-3xl" />
        <span className="animate-blob-slow absolute -right-10 top-[42%] size-72 rounded-full bg-tangerine/60 blur-3xl" />
        <span className="animate-blob absolute bottom-[8%] left-[30%] size-56 rounded-full bg-sky-300/50 blur-3xl [animation-delay:-4s]" />
      </button>

      <div className={`relative w-full overflow-hidden rounded-[34px] border border-white/60 bg-card/85 p-6 shadow-[0_30px_80px_rgb(28_28_28/0.35),inset_0_1px_0_rgb(255_255_255/0.8)] backdrop-blur-2xl backdrop-saturate-150 ${closing ? 'animate-out-pop' : 'animate-pop'}`}>
        {/* light sheen across the glass */}
        <span aria-hidden className="animate-sheen pointer-events-none absolute -inset-y-10 -left-1/2 w-1/3 rotate-12 bg-gradient-to-r from-transparent via-white/45 to-transparent" />

        {phase === 'bye' || phase === 'leaving' ? (
          <div className="relative flex flex-col items-center py-8 text-center" aria-live="polite">
            <span className="animate-wave text-[64px] leading-none" aria-hidden>👋</span>
            <p className="mt-4 text-[22px] font-semibold">See you soon, {first}</p>
            <p className="mt-1 flex items-center gap-2 text-[14px] text-ink-soft"><Loader2 className="size-4 animate-spin" /> Signing you out safely…</p>
          </div>
        ) : (
          <div className="relative">
            <div className="flex items-center gap-4">
              <span className="relative grid size-16 shrink-0 place-items-center rounded-full bg-gradient-to-br from-tangerine to-sun text-2xl font-semibold text-ink shadow-[0_10px_24px_rgb(240_138_75/0.45)]">
                {first.charAt(0)}
                <span className="animate-wave absolute -bottom-1 -right-2 text-[26px]" aria-hidden>👋</span>
              </span>
              <div className="min-w-0">
                <p className="text-[13px] font-medium uppercase tracking-[0.08em] text-ink-soft">Sign out</p>
                <h2 id="leave-title" className="text-[24px] font-semibold leading-tight tracking-tight">Wish to leave, {first}?</h2>
              </div>
            </div>
            <p id="leave-body" className="mt-3 text-[14.5px] text-ink-soft">You will need your password to sign in again on this phone.</p>

            <ul className="mt-4 space-y-2">
              <Row delay={0} icon={unsent === 0 ? <CircleCheck className="size-5 text-emerald-600" /> : <TriangleAlert className="size-5 text-amber-600" />}
                title={unsent === 0 ? 'All sales are sent' : `${unsent} ${unsent === 1 ? 'sale is' : 'sales are'} not sent yet`}
                note={unsent === 0 ? 'Nothing is waiting on this phone.' : 'They stay on this phone and are sent after the next sign-in.'}
                action={unsent > 0 && online ? (
                  <button type="button" onClick={() => void syncNow()} disabled={syncing}
                    className="flex items-center gap-1.5 rounded-full bg-inverse px-3 py-2 text-[13px] font-medium text-white disabled:opacity-60">
                    {syncing ? <Loader2 className="size-4 animate-spin" /> : <CloudUpload className="size-4" />} Send now
                  </button>
                ) : undefined} />
              <Row delay={80} icon={<Smartphone className="size-5" />} title={user.role_label}
                note={since ? `Signed in since ${since}` : user.email} />
              <Row delay={160} icon={<ShieldCheck className="size-5 text-emerald-600" />} title="Your data stays safe"
                note="Signing out removes your login from this phone only." />
            </ul>

            <div className="mt-5 grid grid-cols-2 gap-2">
              <button type="button" onClick={stay} autoFocus
                className="h-14 rounded-full border border-white/70 bg-card/70 text-[16px] font-medium shadow-soft transition active:scale-[0.97]">
                Stay
              </button>
              <button type="button" onClick={() => void leave()}
                className="flex h-14 items-center justify-center gap-2 rounded-full bg-danger text-[16px] font-semibold text-white shadow-[0_12px_28px_rgb(220_38_38/0.35)] transition active:scale-[0.97]">
                <LogOut className="size-5" /> Sign out
              </button>
            </div>
          </div>
        )}
      </div>
    </div>
  ), document.body)
}

function Row({ icon, title, note, action, delay }: { icon: React.ReactNode; title: string; note: string; action?: React.ReactNode; delay: number }) {
  return (
    <li className="animate-rise flex items-center gap-3 rounded-[20px] border border-white/60 bg-card/60 px-4 py-3" style={{ animationDelay: `${120 + delay}ms` }}>
      <span className="grid size-9 shrink-0 place-items-center rounded-full bg-card/80">{icon}</span>
      <span className="min-w-0 flex-1">
        <span className="block truncate text-[14.5px] font-medium">{title}</span>
        <span className="block text-[12.5px] text-ink-soft">{note}</span>
      </span>
      {action}
    </li>
  )
}
