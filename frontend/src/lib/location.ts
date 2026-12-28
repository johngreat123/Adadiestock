/**
 * "Share this phone's location with support" (More). Off unless the person
 * switches it on; the phone also asks its own permission. When on, the
 * position goes along with the device check-in at each app start, so support
 * can see where a phone is when it is lost or not working. Off = forgotten.
 */
const KEY = 'shopstock-share-location'

export type Fix = { lat: number; lng: number; accuracy_m: number }

export function sharingLocation(): boolean {
  try { return localStorage.getItem(KEY) === 'on' } catch { return false }
}

export function setSharingLocation(on: boolean): void {
  try { localStorage.setItem(KEY, on ? 'on' : 'off') } catch { /* private mode */ }
}

export function locationSupported(): boolean {
  return typeof navigator !== 'undefined' && 'geolocation' in navigator
}

function onePosition(high: boolean, timeoutMs: number): Promise<GeolocationPosition> {
  return new Promise((resolve, reject) => navigator.geolocation.getCurrentPosition(resolve, reject,
    { enableHighAccuracy: high, maximumAge: 5 * 60_000, timeout: timeoutMs }))
}

/**
 * The phone's position, as exact as it can find (GPS first, then Wi-Fi or
 * mobile network if GPS is slow), or the reason it failed.
 */
export async function currentFix(timeoutMs = 10_000): Promise<Fix> {
  if (!locationSupported()) throw new Error('This phone cannot share its location.')
  let p: GeolocationPosition
  try {
    p = await onePosition(true, timeoutMs)
  } catch (e) {
    const err = e as GeolocationPositionError
    if (err?.code === 1) throw new Error('Location is blocked for this app. Allow it in the phone settings (Location → Browser), then try again.')
    try {
      p = await onePosition(false, timeoutMs)
    } catch {
      throw new Error('The phone could not find its location. Switch on Location (GPS), then try again.')
    }
  }
  return { lat: +p.coords.latitude.toFixed(5), lng: +p.coords.longitude.toFixed(5), accuracy_m: Math.round(p.coords.accuracy) }
}

const ASKED = 'shopstock-location-asked'
const ASK_AGAIN_DAYS = 14

/**
 * Whether to ask, once, if the person will share their location: only when
 * they have never chosen on or off, and not again for two weeks after "Not now".
 */
export function shouldAskForLocation(): boolean {
  if (!locationSupported()) return false
  try {
    if (localStorage.getItem(KEY) !== null) return false
    const at = Number(localStorage.getItem(ASKED) ?? 0)
    return !at || Date.now() - at > ASK_AGAIN_DAYS * 86_400_000
  } catch { return false }
}

export function askedForLocation(): void {
  try { localStorage.setItem(ASKED, String(Date.now())) } catch { /* private mode */ }
}

/** What the check-in carries: a position when on, a "forget it" when switched off. */
export async function locationForCheckIn(): Promise<Partial<Fix> & { share_location?: boolean }> {
  let stored: string | null = null
  try { stored = localStorage.getItem(KEY) } catch { /* ignore */ }
  if (stored === 'off') return { share_location: false }
  if (stored !== 'on') return {}
  try { return { share_location: true, ...(await currentFix(8_000)) } } catch { return {} }
}
