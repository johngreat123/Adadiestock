/*
 * Ghana phone numbers: exactly 10 digits starting 02, 03 or 05
 * (024 123 4567). +233 24 123 4567 is the same number. The server checks
 * the same rule (backend Phone::normalize).
 */

export const PHONE_MESSAGE = 'Enter a Ghana phone number: 10 digits starting with 0, e.g. 024 123 4567.'

/** The number as 0XXXXXXXXX, or null when it is not a Ghana number. */
export function ghanaPhone(value: string | null | undefined): string | null {
  const v = (value ?? '').trim()
  if (!v || !/^\+?[\d\s().-]+$/.test(v)) return null
  let d = v.replace(/\D/g, '')
  if (d.startsWith('00233')) d = d.slice(2)
  if (d.startsWith('233') && d.length === 12) d = '0' + d.slice(3)
  else if (d.length === 9 && /^[235]/.test(d)) d = '0' + d
  return /^0[235]\d{8}$/.test(d) ? d : null
}

/**
 * While typing: digits only (and a leading + for +233), never more than a
 * Ghana number can have, shown as 024 123 4567.
 */
export function typePhone(value: string): string {
  const plus = value.trim().startsWith('+')
  let d = value.replace(/\D/g, '')
  if (plus || d.startsWith('233')) {
    d = d.slice(0, 12)
    return (plus ? '+' : '') + [d.slice(0, 3), d.slice(3, 5), d.slice(5, 8), d.slice(8)].filter(Boolean).join(' ')
  }
  d = d.slice(0, 10)
  return [d.slice(0, 3), d.slice(3, 6), d.slice(6)].filter(Boolean).join(' ')
}

/** A short live hint under a phone box, or null when there is nothing to say. */
export function phoneHint(value: string): string | null {
  const v = value.trim()
  if (!v) return null
  if (ghanaPhone(v)) return null
  const d = v.replace(/\D/g, '')
  if (!v.startsWith('+') && !d.startsWith('233')) {
    if (d[0] !== '0') return 'Start with 0, e.g. 024 123 4567.'
    if (!/^0[235]/.test(d)) return 'Ghana numbers start with 02, 03 or 05.'
    if (d.length < 10) return `${10 - d.length} more digit${10 - d.length === 1 ? '' : 's'}.`
  }
  return PHONE_MESSAGE
}
