/**
 * Native-app rotation: an installed phone app stays upright (portrait), an
 * installed tablet app turns freely. The manifest says "orientation": "any"
 * (a manifest lock would lock tablets too), so the phone lock is set here.
 *
 * Browsers that cannot lock (iPhone/iPad Safari, a normal browser tab) keep
 * working: a sideways phone shows the portrait layout centred (index.css).
 */

type Lockable = ScreenOrientation & { lock?: (o: 'portrait-primary') => Promise<void>; unlock?: () => void }

/** Opened from the home-screen icon (installed app), not a browser tab. */
export function isStandalonePWA(): boolean {
  return window.matchMedia('(display-mode: standalone)').matches
    || window.matchMedia('(display-mode: fullscreen)').matches
    || (navigator as Navigator & { standalone?: boolean }).standalone === true
}

/**
 * The screen's short side in CSS pixels. Uses the screen, not the window,
 * so the answer does not change when the device turns.
 */
const shortSide = () => Math.min(window.screen.width, window.screen.height)

/**
 * Phones have a short side under ~480px; 7–8" Android tablets start at 600px,
 * so 600 keeps those tablets free to turn.
 */
export const isPhone = () => shortSide() < 600
export const isTablet = () => !isPhone()

export async function applyOrientationPolicy(): Promise<void> {
  try {
    if (!isStandalonePWA()) return
    const o = screen.orientation as Lockable | undefined
    if (!o?.lock) return
    if (isPhone()) await o.lock('portrait-primary')
    else o.unlock?.()
  } catch {
    // iPhone/iPad and browser tabs cannot lock: nothing to do.
  }
}

let started = false
/** Apply now and again after the window changes (debounced). Never throws. */
export function startOrientationPolicy(): void {
  if (started || typeof window === 'undefined') return
  started = true
  void applyOrientationPolicy()
  let t: ReturnType<typeof setTimeout> | undefined
  const again = () => { clearTimeout(t); t = setTimeout(() => void applyOrientationPolicy(), 300) }
  window.addEventListener('resize', again)
  window.addEventListener('orientationchange', again)
  // Installing while the page is open switches it to the app window.
  window.matchMedia('(display-mode: standalone)').addEventListener?.('change', again)
}
