/** This build of the app (set at build time). */
export const CURRENT = { version: __APP_VERSION__, built: __APP_BUILT__ }

export interface BuildInfo { version: string; built: string }

/** e.g. "1.1.0 · 24 Dec, 14:05" */
export function versionLabel(b: BuildInfo): string {
  const d = new Date(b.built)
  const when = Number.isNaN(d.getTime()) ? '' : ` · ${d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}, ${d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })}`
  return `${b.version}${when}`
}

/** What the server has now (never cached). */
export async function latestBuild(): Promise<BuildInfo | null> {
  try {
    const r = await fetch(`/version.json?t=${Date.now()}`, { cache: 'no-store' })
    if (!r.ok) return null
    const j = (await r.json()) as Partial<BuildInfo>
    return j.version && j.built ? { version: j.version, built: j.built } : null
  } catch {
    return null
  }
}
