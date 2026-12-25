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

/** One position (rough is fine), or the reason it failed. */
export function currentFix(timeoutMs = 10_000): Promise<Fix> {
  return new Promise((resolve, reject) => {
    if (!locationSupported()) { reject(new Error('This phone cannot share its location.')); return }
    navigator.geolocation.getCurrentPosition(
      (p) => resolve({ lat: +p.coords.latitude.toFixed(5), lng: +p.coords.longitude.toFixed(5), accuracy_m: Math.round(p.coords.accuracy) }),
      (e) => reject(new Error(e.code === e.PERMISSION_DENIED
        ? 'Location is blocked for this app. Allow it in the phone settings (Location → Browser), then try again.'
        : 'The phone could not find its location. Try again outside or with Wi-Fi on.')),
      { enableHighAccuracy: false, maximumAge: 10 * 60_000, timeout: timeoutMs },
    )
  })
}

/** What the check-in carries: a position when on, a "forget it" when switched off. */
export async function locationForCheckIn(): Promise<Partial<Fix> & { share_location?: boolean }> {
  let stored: string | null = null
  try { stored = localStorage.getItem(KEY) } catch { /* ignore */ }
  if (stored === 'off') return { share_location: false }
  if (stored !== 'on') return {}
  try { return { share_location: true, ...(await currentFix(8_000)) } } catch { return {} }
}
