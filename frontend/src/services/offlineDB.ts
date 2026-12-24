import { currentToken } from './api'
import { db, type PendingSale } from '../store/dexieDB'
import type { Product, SaleInput } from './shop'

/**
 * Catalogue cache + offline sale queue helpers.
 */

/** Replace the cached catalogue with a fresh full list from the server. */
export async function cacheCatalogue(products: Product[]): Promise<void> {
  if (!currentToken()) return // the tour's sample products never go on the phone
  await db.transaction('rw', db.products, db.meta, async () => {
    await db.products.clear()
    await db.products.bulkPut(products)
    await db.meta.put({ key: 'catalogue_at', value: new Date().toISOString() })
  })
}

/** Update cached products individually (e.g. after a sale reduced stock). */
export async function cacheProducts(products: Product[]): Promise<void> {
  if (!currentToken()) return
  await db.products.bulkPut(products)
}

/** Offline search over the cached catalogue, minus stock already sold offline. */
export async function cachedProducts(filter: { q?: string; category_id?: number | null }): Promise<Product[]> {
  if (!currentToken()) return [] // guests never see a shop's saved products
  const q = filter.q?.trim().toLowerCase() ?? ''
  const held = await heldStock()
  const all = await db.products.orderBy('name').toArray()
  return all
    .filter((p) => !p.is_archived && p.is_active)
    .filter((p) => !filter.category_id || p.category_id === filter.category_id)
    .filter((p) => !q || p.name.toLowerCase().includes(q) || (p.brand ?? '').toLowerCase().includes(q) || p.sku.toLowerCase() === q || p.barcode === q)
    .map((p) => withHeld(p, held))
    .filter((p) => p.stock_on_hand > 0) // only stock can be sold
}

export async function cachedLookup(code: string): Promise<Product | undefined> {
  if (!currentToken()) return undefined
  const c = code.trim()
  const held = await heldStock()
  const p = (await db.products.toArray()).find((x) => x.barcode === c || x.sku === c.toUpperCase())
  return p ? withHeld(p, held) : undefined
}

export async function catalogueAge(): Promise<string | null> {
  return (await db.meta.get('catalogue_at'))?.value ?? null
}

/** Units sold offline and not yet synced, per product (so the POS can't oversell locally). */
export async function heldStock(): Promise<Map<number, number>> {
  const held = new Map<number, number>()
  if (!currentToken()) return held
  for (const s of await db.pendingSales.toArray()) {
    for (const i of s.payload.items) held.set(i.product_id, (held.get(i.product_id) ?? 0) + i.qty)
  }
  return held
}

/** Apply units sold offline (not yet synced) to a fresh server list. */
export async function applyHeld(products: Product[]): Promise<Product[]> {
  const held = await heldStock()
  return held.size ? products.map((p) => withHeld(p, held)) : products
}

function withHeld(p: Product, held: Map<number, number>): Product {
  const sold = held.get(p.id) ?? 0
  if (!sold) return p
  const left = Math.max(0, p.stock_on_hand - sold)
  return { ...p, stock_on_hand: left, stock_status: left === 0 ? 'out_of_stock' : left <= p.reorder_level ? 'low_stock' : 'in_stock' }
}

export async function queueSale(payload: SaleInput, summary: PendingSale['summary'], total: string): Promise<PendingSale> {
  const sale: PendingSale = { key: payload.idempotency_key, payload, summary, total, created_at: payload.sold_at ?? new Date().toISOString(), attempts: 0 }
  await db.pendingSales.put(sale)
  return sale
}
