import { useEffect } from 'react'
import { useLocation } from 'react-router-dom'

/**
 * Scrolling down hides the bottom tabs and the top bar (with its icons) so the
 * screen has more room; scrolling up a little, or reaching the top, brings
 * them back. Sets <html data-chrome="hidden">; the CSS in index.css moves:
 *   .chrome-bottom  the bottom tabs and the guest bar (slide down)
 *   .chrome-top     the sticky top of a screen (slides up)
 *   .float-above-nav floating buttons (drop into the tabs' space)
 */
export function useHideOnScroll() {
  const { pathname } = useLocation()

  useEffect(() => {
    const root = document.documentElement
    let lastY = window.scrollY
    let travel = 0 // distance moved in the current direction
    let frame = 0

    const set = (hidden: boolean) => {
      if (hidden) root.dataset.chrome = 'hidden'
      else delete root.dataset.chrome
    }

    const update = () => {
      frame = 0
      const y = Math.max(0, window.scrollY)
      const dy = y - lastY
      lastY = y
      if (y < 60) { travel = 0; set(false); return } // near the top: always shown
      const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName ?? '')
      if (typing || document.querySelector('[aria-modal="true"]')) return // keep still while a form or sheet is open
      travel = Math.sign(dy) === Math.sign(travel) ? travel + dy : dy
      if (travel > 24) set(true)        // a real scroll down
      else if (travel < -12) set(false) // any scroll up shows them again
    }
    const onScroll = () => { if (!frame) frame = requestAnimationFrame(update) }

    window.addEventListener('scroll', onScroll, { passive: true })
    return () => {
      window.removeEventListener('scroll', onScroll)
      if (frame) cancelAnimationFrame(frame)
      set(false)
    }
  }, [pathname]) // a new screen starts with everything shown
}
