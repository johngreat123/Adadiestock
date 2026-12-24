import { LogOut, RefreshCw } from 'lucide-react'
import { useState } from 'react'
import { refreshData } from '../lib/refresh'
import { refreshCatalogue, syncNow } from '../services/syncManager'
import { useAuthStore } from '../store/useAuthStore'
import { SignOutSheet } from './SignOutSheet'

/**
 * Refresh + sign out, joined in one capsule: fresh data on this screen
 * without reloading the page, and a quick way out. Sign out opens the
 * "Wish to leave?" pop-up, which first checks for sales not yet sent.
 */
export function RefreshButton({ className = '', signOut = true }: { className?: string; signOut?: boolean }) {
  const [spinning, setSpinning] = useState(false)
  const [leaving, setLeaving] = useState(false)
  const signedIn = useAuthStore((s) => !!s.user)

  async function refresh() {
    if (spinning) return
    setSpinning(true)
    refreshData()
    await Promise.allSettled([
      syncNow(),
      refreshCatalogue(),
      useAuthStore.getState().refreshMe(),
      new Promise((r) => setTimeout(r, 700)), // let the spin be seen
    ])
    setSpinning(false)
  }

  const withExit = signOut && signedIn

  return (
    <div className={`flex h-11 shrink-0 items-center rounded-full bg-card shadow-soft ${className}`}>
      <button type="button" onClick={() => void refresh()} aria-label="Refresh data" aria-busy={spinning}
        className={`tap grid h-11 place-items-center rounded-full transition active:scale-90 ${withExit ? 'w-10 pl-0.5' : 'w-11'}`}>
        <RefreshCw className={`size-5 ${spinning ? 'animate-spin' : ''}`} strokeWidth={1.9} />
      </button>
      {withExit && (
        <>
          <span className="h-5 w-px bg-ink/15" aria-hidden />
          <button type="button" onClick={() => setLeaving(true)} aria-label="Sign out"
            className="tap grid h-11 w-10 place-items-center rounded-full pr-0.5 text-danger transition active:scale-90">
            <LogOut className="size-[19px]" strokeWidth={1.9} />
          </button>
          <SignOutSheet open={leaving} onClose={() => setLeaving(false)} />
        </>
      )}
    </div>
  )
}
