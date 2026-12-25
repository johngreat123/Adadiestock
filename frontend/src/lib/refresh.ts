/**
 * "Refresh data": every screen's data reloads in place (no page reload),
 * offline sales are sent, and the saved product list is updated.
 */
export const REFRESH_EVENT = 'shopstock:refresh'

export function onRefresh(cb: () => void): () => void {
  window.addEventListener(REFRESH_EVENT, cb)
  return () => window.removeEventListener(REFRESH_EVENT, cb)
}

export function refreshData(): void {
  window.dispatchEvent(new Event(REFRESH_EVENT))
}

/**
 * Something happened in the shop (a sale, stock received, a price changed):
 * screens reload quietly, with no spinner, keeping what they show if it fails.
 */
export const LIVE_EVENT = 'shopstock:live'

export function onLive(cb: () => void): () => void {
  window.addEventListener(LIVE_EVENT, cb)
  return () => window.removeEventListener(LIVE_EVENT, cb)
}

export function liveRefresh(): void {
  window.dispatchEvent(new Event(LIVE_EVENT))
}
