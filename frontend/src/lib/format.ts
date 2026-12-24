/**
 * Display helpers. Money arrives from the API as decimal strings ("180.00")
 * and is only ever formatted here, never used for arithmetic in floats.
 */

/** "180.00" → "GHS 180"; "25.50" → "GHS 25.50"; "1615.00" → "GHS 1,615". */
export function money(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') return 'GHS 0'
  const [whole = '0', fraction = '00'] = String(value).split('.')
  const negative = whole.startsWith('-')
  const digits = negative ? whole.slice(1) : whole
  const grouped = digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',')
  const cents = fraction.padEnd(2, '0').slice(0, 2)
  return `${negative ? '-' : ''}GHS ${grouped}${cents === '00' ? '' : `.${cents}`}`
}

/** Compact amount for chart labels: 1615 → "1.6k". */
export function compact(value: string | number): string {
  const n = Number(value)
  return n >= 1000 ? `${(n / 1000).toFixed(n >= 10000 ? 0 : 1)}k` : String(Math.round(n))
}

export function shortDate(iso: string): string {
  return new Date(iso.length === 10 ? `${iso}T12:00:00` : iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })
}

export function longDate(iso: string): string {
  return new Date(iso.length === 10 ? `${iso}T12:00:00` : iso).toLocaleDateString('en-GB', {
    weekday: 'short', day: 'numeric', month: 'short', year: 'numeric',
  })
}

export function time(iso: string): string {
  return new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })
}

export function todayIso(): string {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

export function relativeDays(days: number): string {
  if (days === 0) return 'Today'
  if (days === 1) return 'Yesterday'
  return `${days} days ago`
}

/**
 * RFC 4122 v4 UUID for idempotency keys. crypto.randomUUID() exists only on
 * HTTPS/localhost, so on plain-HTTP LAN testing we build one from
 * crypto.getRandomValues (available everywhere).
 */
export function uuid(): string {
  if (typeof crypto.randomUUID === 'function') return crypto.randomUUID()
  const b = crypto.getRandomValues(new Uint8Array(16))
  b[6] = (b[6]! & 0x0f) | 0x40
  b[8] = (b[8]! & 0x3f) | 0x80
  const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('')
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`
}
