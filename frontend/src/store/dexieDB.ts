import Dexie, { type Table } from 'dexie'
import type { Product, SaleInput } from '../services/shop'

/**
 * On-device storage (IndexedDB) for offline selling:
 * - products: last known catalogue, so the POS works without internet
 * - pendingSales: sales made offline, waiting to sync (keyed by idempotency key)
 * - conflicts: sales the server refused after syncing (e.g. not enough stock);
 *   kept until the owner resolves them — nothing is ever dropped silently.
 */
export interface PendingSale {
  key: string
  payload: SaleInput
  total: string
  summary: { name: string; qty: number; line_total: string }[]
  created_at: string
  attempts: number
  last_error?: string
}

export interface SyncConflict extends PendingSale {
  code: string
  message: string
  errors: Record<string, string[]>
  failed_at: string
}

class ShopDB extends Dexie {
  products!: Table<Product, number>
  pendingSales!: Table<PendingSale, string>
  conflicts!: Table<SyncConflict, string>
  meta!: Table<{ key: string; value: string }, string>

  constructor() {
    super('shopstock')
    this.version(1).stores({
      products: 'id, name, category_id, sender_id',
      pendingSales: 'key, created_at',
      conflicts: 'key, failed_at',
      meta: 'key',
    })
    // v2: senders removed, so the products index no longer includes sender_id.
    this.version(2).stores({ products: 'id, name, category_id' })
  }
}

export const db = new ShopDB()
