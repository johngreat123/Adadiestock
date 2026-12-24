import { create } from 'zustand'
import { fromPesewas, linePesewas } from '../lib/pricing'
import type { Product } from '../services/shop'

export interface CartLine {
  product: Product
  qty: number
}

interface CartState {
  lines: Record<number, CartLine>
  toggle: (product: Product) => void
  setQty: (productId: number, qty: number) => void
  /** Add the product with an exact quantity, or update it if already in the cart. */
  setLine: (product: Product, qty: number) => void
  clear: () => void
  /** Fresh product data from the server (stock changed): keeps the cart's limits right. */
  refreshProducts: (products: Product[]) => void
}

/**
 * POS cart. Quantities are capped by the stock the screen last saw; the
 * server re-checks stock (with row locks) when the sale is submitted.
 */
export const useCartStore = create<CartState>()((set) => ({
  lines: {},

  refreshProducts: (products) =>
    set((s) => {
      let changed = false
      const lines = { ...s.lines }
      for (const p of products) {
        const line = lines[p.id]
        if (line && line.product.stock_on_hand !== p.stock_on_hand) {
          changed = true
          if (p.stock_on_hand <= 0) delete lines[p.id]
          else lines[p.id] = { product: p, qty: Math.min(line.qty, p.stock_on_hand) }
        }
      }
      return changed ? { lines } : s
    }),

  toggle: (product) =>
    set((s) => {
      const lines = { ...s.lines }
      if (lines[product.id]) delete lines[product.id]
      else if (product.stock_on_hand > 0) lines[product.id] = { product, qty: 1 }
      return { lines }
    }),

  setQty: (productId, qty) =>
    set((s) => {
      const line = s.lines[productId]
      if (!line) return s
      const lines = { ...s.lines }
      if (qty <= 0) delete lines[productId]
      else lines[productId] = { ...line, qty: Math.min(qty, line.product.stock_on_hand) }
      return { lines }
    }),

  setLine: (product, qty) =>
    set((s) => {
      const lines = { ...s.lines }
      if (qty <= 0) delete lines[product.id]
      else lines[product.id] = { product, qty: Math.min(qty, product.stock_on_hand) }
      return { lines }
    }),

  clear: () => set({ lines: {} }),
}))

/** Cart total → "123.50", using the box rule (full boxes at the box price). */
export function cartTotal(lines: CartLine[]): string {
  return fromPesewas(lines.reduce((sum, l) => sum + linePesewas(l.product.selling_price, l.product.box_price, l.product.units_per_box, l.qty), 0))
}
