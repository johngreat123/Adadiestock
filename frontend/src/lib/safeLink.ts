/**
 * A link that may only open a screen inside the app: "/sales/5" yes;
 * "https://other.site", "//other.site", "/\\other.site" or "javascript:…" no.
 * Anything else gives null, so a notification can never send someone away.
 */
export function inAppPath(link: string | null | undefined): string | null {
  if (typeof link !== 'string') return null
  const l = link.trim()
  if (!l.startsWith('/') || l.startsWith('//') || l.startsWith('/\\') || /[\u0000-\u001f\\]/.test(l)) return null
  try {
    const u = new URL(l, window.location.origin)
    return u.origin === window.location.origin ? u.pathname + u.search + u.hash : null
  } catch {
    return null
  }
}

/** Only an https:// link to one of these sites (e.g. wa.me), else null. */
export function externalLink(link: string | null | undefined, hosts: string[]): string | null {
  try {
    const u = new URL(String(link))
    return u.protocol === 'https:' && hosts.includes(u.hostname) ? u.href : null
  } catch {
    return null
  }
}
