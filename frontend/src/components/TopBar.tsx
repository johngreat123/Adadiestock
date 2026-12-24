import { ChevronLeft, MoreHorizontal } from 'lucide-react'
import type { ReactNode } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { RefreshButton } from './RefreshButton'
import { NotificationBell } from './Notifications'
import { useAuthStore } from '../store/useAuthStore'

interface TopBarProps {
  title: string
  onBack?: () => void
  /** Where Back goes when there is no earlier screen (page reloaded or opened from a link). Defaults to the parent path. */
  fallback?: string
  /** Set false on root screens that have no back button. */
  back?: boolean
  menu?: ReactNode
  onMenu?: () => void
  /** Show the refresh button (reloads this screen's data, not the page). */
  refresh?: boolean
}

/** Circular back button, centred title, circular "…" menu (reference: Overview / Items screens). */
export function TopBar({ title, onBack, fallback, back = true, menu, onMenu, refresh = false }: TopBarProps) {
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const signedIn = useAuthStore((s) => !!s.user && !s.user.must_change_password)

  function goBack() {
    // React Router numbers history entries; idx 0 means nothing to go back to.
    const idx = (window.history.state as { idx?: number } | null)?.idx ?? 0
    if (idx > 0) navigate(-1)
    else navigate(fallback ?? (pathname.replace(/\/[^/]+\/?$/, '') || '/'), { replace: true })
  }

  return (
    <header className="sticky top-0 z-20 flex items-center justify-between bg-cream/90 px-5 pb-3 pt-[max(env(safe-area-inset-top),16px)] backdrop-blur">
      {back ? (
        <CircleButton label="Back" onClick={onBack ?? goBack}>
          <ChevronLeft className="size-5" />
        </CircleButton>
      ) : (
        // Main tabs have no back button: the bell sits here.
        signedIn ? <NotificationBell /> : <span className="size-11" />
      )}
      <h1 className="min-w-0 flex-1 truncate px-2 text-center text-[17px] font-medium">{title}</h1>
      {(() => {
        const right = menu ?? (onMenu ? (
          <CircleButton label="More options" onClick={onMenu}>
            <MoreHorizontal className="size-5" />
          </CircleButton>
        ) : null)
        if (!refresh) return right ?? <span className="size-11" />
        return <div className="flex items-center gap-2">{right}<RefreshButton /></div>
      })()}
    </header>
  )
}

export function CircleButton({ label, onClick, children }: { label: string; onClick?: () => void; children: ReactNode }) {
  return (
    <button
      type="button"
      aria-label={label}
      onClick={onClick}
      className="tap grid size-11 place-items-center rounded-full bg-card shadow-soft transition active:scale-95"
    >
      {children}
    </button>
  )
}
