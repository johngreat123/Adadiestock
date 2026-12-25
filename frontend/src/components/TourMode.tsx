import { Eye, LogIn, UserPlus, X } from 'lucide-react'
import { useEffect, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { Link } from 'react-router-dom'
import { useTour } from '../lib/tour'

/** Links that only look around (allowed). Anything that changes data is not. */
const ACTION_LINK = /\/(new|edit|import)(\/|$|\?)|\/(stock-count|support|settings|activity|categories|adjustments|change-password|sync|credit-sales\/new)(\/|$|\?)|^(tel|sms|mailto|https?):/

/**
 * Signed out: the real app with sample figures. People can move between the
 * tabs and open screens, but every button, form and action asks them to sign
 * in or create an account first. Nothing is sent to the server.
 */
// [data-tour-look] marks things that only show figures (e.g. tapping a chart
// bar to read a day), which guests may use.
export function TourMode({ children }: { children: ReactNode }) {
  const ask = useTour((s) => s.ask)

  useEffect(() => {
    const allowed = (el: Element) => !!el.closest('[data-tour-allow], [data-tour-look], nav[aria-label="Main"]')

    const onClick = (e: MouseEvent) => {
      const el = (e.target as Element | null)?.closest('a, button, input, select, textarea, label, summary, [role=button], [role=checkbox], [role=switch], [role=tab]')
      if (!el || allowed(el)) return
      if (el instanceof HTMLAnchorElement) {
        const href = el.getAttribute('href') ?? ''
        if (href.startsWith('/') && !ACTION_LINK.test(href)) return // just looking: fine
      }
      e.preventDefault()
      e.stopPropagation()
      e.stopImmediatePropagation()
      ask()
    }
    const onFocus = (e: FocusEvent) => {
      const el = e.target as HTMLElement | null
      if (el && /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) && !allowed(el)) { el.blur(); ask() }
    }
    const onSubmit = (e: Event) => { if (!allowed(e.target as Element)) { e.preventDefault(); e.stopPropagation(); ask() } }

    document.addEventListener('click', onClick, true)
    document.addEventListener('focusin', onFocus, true)
    document.addEventListener('submit', onSubmit, true)
    return () => {
      document.removeEventListener('click', onClick, true)
      document.removeEventListener('focusin', onFocus, true)
      document.removeEventListener('submit', onSubmit, true)
      useTour.getState().close()
    }
  }, [ask])

  return (
    <>
      {children}
      <TourBanner />
      <SignInSheet />
    </>
  )
}

/** Sits just above the bottom tabs on every screen of the tour. */
function TourBanner() {
  return createPortal(
    <div data-tour-allow className="chrome-bottom fixed inset-x-0 bottom-[calc(env(safe-area-inset-bottom)+68px)] z-30 mx-auto max-w-(--app-w) px-3 tablet:bottom-4 tablet:left-(--rail) tablet:max-w-[560px]">
      <div className="flex items-center gap-2 rounded-full bg-inverse py-1.5 pl-4 pr-1.5 text-white shadow-[0_12px_30px_rgb(28_28_28/0.3)]">
        <Eye className="size-4 shrink-0 text-sun" aria-hidden />
        <p className="min-w-0 flex-1 truncate text-[13px]">Just looking around</p>
        <Link to="/login" className="flex h-9 items-center gap-1 rounded-full bg-card/10 px-3 text-[13px] font-medium">
          <LogIn className="size-4" /> Sign in
        </Link>
        <Link to="/register" className="flex h-9 items-center gap-1 rounded-full bg-sun px-3 text-[13px] font-semibold text-ink">
          <UserPlus className="size-4" /> Sign up
        </Link>
      </div>
    </div>,
    document.body,
  )
}

function SignInSheet() {
  const { asking, close } = useTour()
  useEffect(() => {
    if (!asking) return
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') close() }
    window.addEventListener('keydown', esc)
    return () => window.removeEventListener('keydown', esc)
  }, [asking, close])
  if (!asking) return null

  return createPortal(
    <div data-tour-allow className="fixed inset-0 z-[75] mx-auto flex max-w-[600px] flex-col justify-end" role="dialog" aria-modal="true" aria-labelledby="tour-title">
      <button type="button" aria-label="Close" onClick={close} className="animate-fade absolute inset-0 bg-black/45" />
      <div className="animate-sheet safe-bottom relative rounded-t-[32px] bg-cream px-6 pb-4 pt-3">
        <div className="mx-auto mb-4 h-1.5 w-10 rounded-full bg-ink/15" aria-hidden />
        <div className="flex items-start justify-between gap-3">
          <span className="grid size-12 shrink-0 place-items-center rounded-full bg-sun text-[22px]" aria-hidden>🔒</span>
          <button type="button" onClick={close} aria-label="Close" className="grid size-10 place-items-center rounded-full bg-card"><X className="size-5" /></button>
        </div>
        <h2 id="tour-title" className="mt-3 text-[24px] font-semibold leading-tight tracking-tight">Sign in to use ShopStock</h2>
        <p className="mt-2 text-[15px] leading-snug text-ink-soft">
          You are looking around with sample figures. Sign in, or create your account, to add stock, sell and see your own shop.
        </p>
        <div className="mt-5 grid gap-2">
          <Link to="/login" onClick={close} className="flex h-14 items-center justify-center gap-2 rounded-full bg-inverse text-[17px] font-medium text-white">
            <LogIn className="size-5" /> Sign in
          </Link>
          <Link to="/register" onClick={close} className="flex h-14 items-center justify-center gap-2 rounded-full bg-sun text-[17px] font-semibold">
            <UserPlus className="size-5" /> Create an account
          </Link>
          <button type="button" onClick={close} className="h-12 rounded-full text-[15px] font-medium text-ink-soft">Keep looking around</button>
        </div>
      </div>
    </div>,
    document.body,
  )
}
