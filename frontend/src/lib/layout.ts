import { useEffect, useState } from 'react'

/**
 * Look & layout chosen by the developer for the whole shop (Support →
 * Look & layout). Applied as attributes on <html> that index.css turns into
 * card shape, card style, font and text size; Items reads product_view.
 * The last layout is kept on the phone so it shows before sign-in too.
 */
export interface Layout {
  product_view: 'grid' | 'large' | 'compact' | 'list'
  corners: 'round' | 'soft' | 'square'
  card_style: 'shadow' | 'outline' | 'flat'
  font: 'inter' | 'system' | 'rounded' | 'serif'
  text_size: 'small' | 'normal' | 'large' | 'xlarge'
}

export const DEFAULT_LAYOUT: Layout = { product_view: 'grid', corners: 'round', card_style: 'shadow', font: 'inter', text_size: 'normal' }
const KEY = 'shopstock-layout'
const EVENT = 'shopstock:layout'

export function storedLayout(): Layout {
  try {
    return { ...DEFAULT_LAYOUT, ...(JSON.parse(localStorage.getItem(KEY) ?? '{}') as Partial<Layout>) }
  } catch {
    return DEFAULT_LAYOUT
  }
}

/** Show a layout now. `save: false` is a preview only (the developer trying options). */
export function applyLayout(layout: Partial<Layout> | null | undefined, save = true) {
  const l = { ...DEFAULT_LAYOUT, ...(layout ?? {}) }
  const d = document.documentElement.dataset
  d.corners = l.corners
  d.card = l.card_style
  d.font = l.font
  d.text = l.text_size
  d.view = l.product_view
  if (save) localStorage.setItem(KEY, JSON.stringify(l))
  window.dispatchEvent(new CustomEvent(EVENT, { detail: l }))
}

/** The layout in use, updating live when it changes. */
export function useLayout(): Layout {
  const [layout, setLayout] = useState<Layout>(() => ({ ...storedLayout(), product_view: (document.documentElement.dataset.view as Layout['product_view']) ?? storedLayout().product_view }))
  useEffect(() => {
    const on = (e: Event) => setLayout((e as CustomEvent<Layout>).detail)
    window.addEventListener(EVENT, on)
    return () => window.removeEventListener(EVENT, on)
  }, [])
  return layout
}
