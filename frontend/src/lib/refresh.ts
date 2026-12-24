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
