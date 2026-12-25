import { create } from 'zustand'

/**
 * Tour: before signing in, people can look around the real app with sample
 * figures. Nothing reaches the server (the API layer answers from
 * src/tour/fixtures.json) and every action asks them to sign in or sign up.
 */

/** What a visitor can look at (never anything that changes data). */
export const TOUR_PERMISSIONS = ['goods.view', 'sales.view', 'sales.create', 'products.view', 'reports.view']

/** Server calls that work without signing in. */
export const PUBLIC_API = /^\/(auth\/(login|forgot|reset|register)|setup|release|update\/database|health|invite\/open)(\/|\?|$)/

export const useTour = create<{ asking: boolean; ask: () => void; close: () => void }>()((set) => ({
  asking: false,
  ask: () => set({ asking: true }),
  close: () => set({ asking: false }),
}))

type Fixture = { data: unknown; meta: Record<string, unknown> }
let fixtures: Record<string, Fixture> | null = null

/** The sample answer for a GET while touring, or null if there is none. */
export async function tourAnswer(path: string): Promise<Fixture | null> {
  fixtures ??= ((await import('../tour/fixtures.json')).default as unknown) as Record<string, Fixture>
  const url = new URL(path, 'http://tour')
  const key = url.pathname
  const hit = fixtures[key] ?? fixtures[key.replace(/\/\d+(?=\/|$)/g, '/:id')]
  if (!hit) return null
  const copy = structuredClone(hit)
  // Products: let search and category filters work on the sample list.
  if (key === '/products' && Array.isArray(copy.data)) {
    const q = (url.searchParams.get('q') ?? '').trim().toLowerCase()
    const cat = Number(url.searchParams.get('category_id') ?? 0)
    copy.data = (copy.data as { name: string; category_id?: number; category?: { id: number } }[])
      .filter((p) => (!q || p.name.toLowerCase().includes(q)) && (!cat || (p.category_id ?? p.category?.id) === cat))
  }
  return copy
}
