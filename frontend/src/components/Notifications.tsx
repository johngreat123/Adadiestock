import { AlertTriangle, Bell, BellOff, CheckCheck, PackageMinus, PackagePlus, ShieldAlert, ShoppingBag, Sparkles, UserPlus, UserCheck, MessageSquareText, UserCog, X } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import { useNavigate } from 'react-router-dom'
import { useNotifications, type AppNote } from '../store/useNotifications'
import { BottomSheet } from './BottomSheet'

/** Icon and colour for each kind of notification. */
const LOOK: Record<string, { icon: ReactNode; tone: string }> = {
  'sale.created': { icon: <ShoppingBag className="size-5" />, tone: 'bg-leaf text-leaf-ink' },
  'stock.low': { icon: <PackageMinus className="size-5" />, tone: 'bg-sky-500 text-white' },
  'stock.out': { icon: <AlertTriangle className="size-5" />, tone: 'bg-danger text-white' },
  'stock.added': { icon: <PackagePlus className="size-5" />, tone: 'bg-sun text-ink' },
  'user.pending': { icon: <UserPlus className="size-5" />, tone: 'bg-tangerine text-white' },
  'dev.message': { icon: <MessageSquareText className="size-5" />, tone: 'bg-sky-500 text-white' },
  'user.approved': { icon: <UserCheck className="size-5" />, tone: 'bg-leaf text-leaf-ink' },
  'access.changed': { icon: <UserCog className="size-5" />, tone: 'bg-inverse text-white' },
  'security.blocked': { icon: <ShieldAlert className="size-5" />, tone: 'bg-danger text-white' },
  'security.locked': { icon: <ShieldAlert className="size-5" />, tone: 'bg-danger text-white' },
  'app.update': { icon: <Sparkles className="size-5" />, tone: 'bg-sun text-ink' },
}
const look = (type: string) => LOOK[type] ?? { icon: <Bell className="size-5" />, tone: 'bg-cream-deep text-ink' }

function ago(iso: string): string {
  const s = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000)
  if (s < 60) return 'just now'
  if (s < 3600) return `${Math.floor(s / 60)} min ago`
  if (s < 86400) return `${Math.floor(s / 3600)} h ago`
  return new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })
}

/** Round bell with the unread count; opens the list. */
export function NotificationBell({ className = '' }: { className?: string }) {
  const unread = useNotifications((s) => s.unread)
  const dismissToast = useNotifications((s) => s.dismissToast)
  const [open, setOpen] = useState(false)
  return (
    <>
      <button type="button" onClick={() => { dismissToast(); setOpen(true) }} aria-label={unread ? `Notifications, ${unread} new` : 'Notifications'}
        className={`tap relative grid size-11 place-items-center rounded-full bg-card shadow-soft transition active:scale-95 ${className}`}>
        <Bell className="size-5" strokeWidth={1.9} />
        {unread > 0 && (
          <span className="absolute -right-0.5 -top-0.5 grid h-5 min-w-5 place-items-center rounded-full bg-danger px-1 text-[11px] font-bold text-white ring-2 ring-cream" aria-hidden>
            {unread > 99 ? '99+' : unread}
          </span>
        )}
      </button>
      <NotificationsSheet open={open} onClose={() => setOpen(false)} />
    </>
  )
}

function NotificationsSheet({ open, onClose }: { open: boolean; onClose: () => void }) {
  const { items, unread, markAllRead, load, connected } = useNotifications()
  const navigate = useNavigate()
  useEffect(() => { if (open) void load().catch(() => undefined) }, [open, load])

  function go(n: AppNote) {
    onClose()
    if (n.link) navigate(n.link)
  }

  return (
    <BottomSheet open={open} onClose={onClose} title="Notifications">
      <div className="mb-3 flex items-center justify-between text-[13px]">
        <span className="flex items-center gap-1.5 text-muted">
          <span className={`size-2 rounded-full ${connected ? 'bg-leaf-ink' : 'bg-ink/30'}`} aria-hidden />
          {connected ? 'Live' : 'Reconnecting…'}
        </span>
        {unread > 0 && (
          <button type="button" onClick={() => void markAllRead()} className="flex items-center gap-1.5 rounded-full bg-card px-3 py-1.5 font-medium shadow-soft">
            <CheckCheck className="size-4" /> Mark all read
          </button>
        )}
      </div>
      {items.length === 0 ? (
        <div className="flex flex-col items-center gap-2 py-10 text-center text-muted">
          <BellOff className="size-8" />
          <p className="font-medium text-ink">No notifications yet</p>
          <p className="text-[13.5px]">Sales, low stock, out of stock and new stock show up here as they happen.</p>
        </div>
      ) : (
        <ul className="-mx-1 flex max-h-[min(62dvh,560px)] flex-col gap-2 overflow-y-auto overscroll-contain px-1 pb-4">
          {items.map((n) => {
            const l = look(n.type)
            return (
              <li key={n.id}>
                <button type="button" onClick={() => go(n)}
                  className={`flex w-full items-start gap-3 rounded-[20px] p-3.5 text-left shadow-soft transition active:scale-[0.99] ${n.read ? 'bg-card' : 'bg-card ring-2 ring-sun'}`}>
                  <span className={`grid size-10 shrink-0 place-items-center rounded-full ${l.tone}`}>{l.icon}</span>
                  <span className="min-w-0 flex-1">
                    <span className="flex items-start justify-between gap-2">
                      <span className="font-semibold leading-snug">{n.title}</span>
                      {!n.read && <span className="mt-1.5 size-2 shrink-0 rounded-full bg-danger" aria-label="new" />}
                    </span>
                    {n.body && <span className="mt-0.5 block text-[13.5px] leading-snug text-ink-soft">{n.body}</span>}
                    <span className="mt-1 block text-[12px] text-muted">{ago(n.created_at)}</span>
                  </span>
                </button>
              </li>
            )
          })}
        </ul>
      )}
    </BottomSheet>
  )
}

/** A banner at the top when a notification arrives live; tap to open it. */
export function NotificationToast() {
  const toast = useNotifications((s) => s.toast)
  const dismiss = useNotifications((s) => s.dismissToast)
  const navigate = useNavigate()
  useEffect(() => {
    if (!toast) return
    const t = setTimeout(dismiss, 6000)
    return () => clearTimeout(t)
  }, [toast, dismiss])
  if (!toast) return null
  const l = look(toast.type)
  return (
    <div className="pointer-events-none fixed inset-x-0 top-0 z-[80] mx-auto max-w-[600px] px-3 pt-[max(env(safe-area-inset-top),10px)]">
      <div role="status" className="animate-rise pointer-events-auto flex items-start gap-3 rounded-[22px] bg-inverse p-3.5 text-white shadow-[0_16px_40px_rgb(28_28_28/0.35)]">
        <button type="button" onClick={() => { dismiss(); if (toast.link) navigate(toast.link) }} className="flex min-w-0 flex-1 items-start gap-3 text-left">
          <span className={`grid size-10 shrink-0 place-items-center rounded-full ${l.tone}`}>{l.icon}</span>
          <span className="min-w-0">
            <span className="block font-semibold leading-snug">{toast.title}</span>
            {toast.body && <span className="mt-0.5 line-clamp-2 block text-[13px] text-white/75">{toast.body}</span>}
          </span>
        </button>
        <button type="button" onClick={dismiss} aria-label="Close" className="grid size-8 shrink-0 place-items-center rounded-full bg-card/10"><X className="size-4" /></button>
      </div>
    </div>
  )
}
