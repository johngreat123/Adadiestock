import { api } from './api'

/* ---------- Types (mirror the Laravel API Resources) ---------- */

export interface StarterCategory { name: string; icon: string; colour: string }
export interface StarterCategoryList { items: StarterCategory[]; shops: number; icons: string[] }

export interface Category {
  id: number
  name: string
  slug: string
  icon: string | null
  colour: string | null
  sort_order: number
  is_active: boolean
  products_count?: number
}

export interface ProductImage {
  id: number
  url: string
  thumb_url: string
}

export type StockStatus = 'in_stock' | 'low_stock' | 'out_of_stock'
export type Unit = 'piece' | 'pack' | 'bottle' | 'carton' | 'sachet' | 'cup' | 'litre' | 'gallon' | 'kg' | 'dozen'

export interface Product {
  id: number
  name: string
  brand: string | null
  description: string | null
  size: string | null
  unit: Unit
  /** Pieces in one box/carton (1 = sold and counted in pieces only). */
  units_per_box: number
  sku: string
  barcode: string | null
  selling_price: string
  /** Selling price of a full box; null = box priced as pieces × piece price. */
  box_price: string | null
  /** Present only for users allowed to see cost (owner/developer). */
  cost_price?: string | null
  margin?: string | null
  reorder_level: number
  stock_on_hand: number
  stock_status: StockStatus
  is_active: boolean
  is_archived: boolean
  category_id: number
  category?: { id: number; name: string; icon: string | null; colour: string | null }
  images?: ProductImage[]
}

export interface PriceChange {
  id: number
  field: 'selling_price' | 'box_price' | 'cost_price'
  old_price: string | null
  new_price: string | null
  changed_by: string | null
  created_at: string
}

export interface GoodsReceipt {
  id: number
  reference: string
  received_on: string
  notes: string | null
  received_by?: string
  totals: { lines: number; quantity: number; damaged: number; good: number } | null
  items?: {
    id: number
    product_id: number
    product_name: string | null
    product_size: string | null
    quantity: number
    damaged: number
    good: number
  }[]
}

export type PaymentMethod = 'cash' | 'momo' | 'card'

export interface Sale {
  id: number
  number: string
  payment_method: PaymentMethod
  payment_label: string
  momo_ref: string | null
  customer_name?: string | null
  customer_phone?: string | null
  total: string
  status: string
  sold_at: string
  sold_by?: string
  items_count?: number
  profit?: string
  items?: { id: number; product_id: number; name: string | null; size: string | null; qty: number; units_per_box?: number; boxes?: number; loose?: number; unit_price: string; box_price?: string | null; line_total: string; returned_qty?: number }[]
}

export interface Dashboard {
  sales: {
    today_total: string
    today_count: number
    period_total: string
    period_count: number
    period_units: number
    period_returned: number
    last_7_days: { date: string; label: string; total: string }[]
  }
  stock: { total_units: number; products: number; in_stock: number; low_stock: number; out_of_stock: number; damaged_units: number }
  last_receipt: {
    id: number; reference: string; received_on: string; days_ago: number
    lines: number; units: number; damaged: number
  } | null
  low_stock: { id: number; name: string; size: string | null; stock_on_hand: number; reorder_level: number }[]
  high_demand: { id: number; name: string; brand: string | null; size: string | null; stock_on_hand: number; sold_30_days: number }[]
}

export interface SaleInput {
  idempotency_key: string
  /** Not asked any more: a sale means the customer has paid. */
  payment_method?: PaymentMethod
  momo_ref?: string
  /** Set for sales made offline: when the sale happened on the till. */
  sold_at?: string
  /** Who bought (optional). */
  customer_name?: string
  customer_phone?: string
  items: { product_id: number; qty: number }[]
}

export interface Paged<T> {
  items: T
  total: number
  lastPage: number
}

/* ---------- Calls ---------- */

function qs(params: Record<string, string | number | boolean | null | undefined>): string {
  const p = new URLSearchParams()
  for (const [k, v] of Object.entries(params)) if (v !== undefined && v !== null && v !== '') p.set(k, String(v))
  const s = p.toString()
  return s ? `?${s}` : ''
}

export type ProductInput = Partial<Pick<Product, 'name' | 'brand' | 'description' | 'size' | 'unit' | 'units_per_box' | 'sku' | 'barcode' | 'selling_price' | 'box_price' | 'reorder_level' | 'is_active' | 'category_id'>> & {
  cost_price?: string | null
  /** Buying price for a whole box; the server converts it to a per-piece cost. */
  cost_price_box?: string | null
  /** Pieces in hand when the product is first added (create only). */
  opening_stock?: number
  confirm_duplicate?: boolean
}

export const shop = {
  dashboard: (params: { period?: string } = {}) => api.get<Dashboard>(`/dashboard${qs(params)}`),

  categories: (activeOnly = false) => api.get<Category[]>(`/categories${qs({ active_only: activeOnly ? 1 : undefined })}`),
  createCategory: (body: Partial<Category>) => api.post<Category>('/categories', body),
  updateCategory: (id: number, body: Partial<Category>) => api.patch<Category>(`/categories/${id}`, body),
  deleteCategory: (id: number) => api.delete<null>(`/categories/${id}`),
  reorderCategories: (ids: number[]) => api.put<Category[]>('/categories/reorder', { ids }),
  /** Ready-made categories from the developer that this shop does not have yet. */
  categorySuggestions: () => api.get<StarterCategory[]>('/categories/suggestions'),

  products: async (params: { q?: string; category_id?: number | null; status?: string; stock?: string; per_page?: number } = {}): Promise<Paged<Product[]>> => {
    const { data, meta } = await api.list<Product[]>(`/products${qs(params)}`)
    return { items: data, total: Number(meta.total ?? data.length), lastPage: Number(meta.last_page ?? 1) }
  },
  product: (id: number) => api.get<Product>(`/products/${id}`),
  lookup: (code: string) => api.get<Product>(`/products/lookup${qs({ code })}`),
  createProduct: (body: ProductInput) => api.post<Product>('/products', body),
  /** One product in several sizes at once (each size its own product). */
  createSizes: (body: { name: string; category_id: number; unit: Unit; brand?: string | null; sizes: { size: string; selling_price: string; opening_stock?: number; cost_price?: string }[]; confirm_duplicate?: boolean }) =>
    api.post<Product[]>('/products/sizes', body),
  updateProduct: (id: number, body: ProductInput) => api.patch<Product>(`/products/${id}`, body),
  archiveProduct: (id: number) => api.post<Product>(`/products/${id}/archive`),
  restoreProduct: (id: number) => api.post<Product>(`/products/${id}/restore`),
  deleteProduct: (id: number) => api.delete<null>(`/products/${id}`),
  priceHistory: (id: number) => api.get<PriceChange[]>(`/products/${id}/price-history`),
  addImage: (id: number, file: File) => {
    const form = new FormData()
    form.append('image', file)
    return api.upload<Product>(`/products/${id}/images`, form)
  },
  removeImage: (id: number, imageId: number) => api.delete<Product>(`/products/${id}/images/${imageId}`),

  receipts: async (params: { per_page?: number } = {}) => {
    const { data, meta } = await api.list<GoodsReceipt[]>(`/goods-receipts${qs(params)}`)
    return { items: data, total: Number(meta.total ?? data.length) }
  },
  receipt: (id: number) => api.get<GoodsReceipt>(`/goods-receipts/${id}`),
  receiveGoods: (body: { received_on: string; notes?: string; items: { product_id: number; quantity: number; damaged: number }[] }) =>
    api.post<GoodsReceipt>('/goods-receipts', body),

  sales: async (date?: string) => {
    const { data, meta } = await api.list<Sale[]>(`/sales${qs({ date })}`)
    return { items: data, meta: meta as { date: string; count: number; total: string; by_method: Record<string, { total: string; count: number }> } }
  },
  sale: (id: number) => api.get<Sale>(`/sales/${id}`),
  createSale: (body: SaleInput) =>
    api.post<Sale>('/sales', body),
}

/* ---------- Settings, adjustments, import, activity ---------- */

export interface Settings {
  business_name: string
  currency: string
}

export interface StaffUser {
  id: number
  name: string
  email: string
  phone: string | null
  role: 'developer' | 'seller'
  role_label: string
  is_active: boolean
  is_locked: boolean
  /** Signed up, waiting for support to approve. */
  is_pending: boolean
  /** Confirmed their email with the 6-digit code: can be emailed. */
  email_verified: boolean
  must_change_password: boolean
  last_login_at: string | null
}

export type AdjustmentType = 'damage' | 'found' | 'count_correction' | 'other'

export interface Adjustment {
  id: number
  product: { id: number; name: string; size: string | null; stock_on_hand: number } | null
  type: AdjustmentType
  qty: number
  reason: string
  created_by: string | null
  created_at: string
}

export interface ImportPreview {
  token: string
  valid: number
  invalid: number
  rows: { line: number; name: string | null; brand: string | null; category: string | null; size: string | null; units_per_box: number; selling_price: string | null; box_price: string | null; errors: string[]; warnings: string[] }[]
}

export interface ActivityEntry {
  id: number
  action: string
  user: string | null
  subject_type: string | null
  subject_id: number | null
  old_values: Record<string, unknown> | null
  new_values: Record<string, unknown> | null
  ip: string | null
  created_at: string
}

export const admin = {
  settings: () => api.get<Settings>('/settings'),
  updateSettings: (body: Partial<Settings>) => api.patch<Settings>('/settings', body),

  users: () => api.get<StaffUser[]>('/users'),
  resetPassword: (id: number) => api.post<{ user: StaffUser; temporary_password: string }>(`/users/${id}/reset-password`),
  unlock: (id: number) => api.post<StaffUser>(`/users/${id}/unlock`),
  createUser: (body: { name: string; email: string; phone: string }) =>
    api.post<{ user: StaffUser; temporary_password: string }>('/users', body),
  removeUser: (id: number) => api.delete<null>(`/users/${id}`),
  setActive: (id: number, active: boolean) => api.post<StaffUser>(`/users/${id}/${active ? 'activate' : 'deactivate'}`),

  adjustments: () => api.get<Adjustment[]>('/stock-adjustments'),
  createAdjustment: (body: { product_id: number; type: AdjustmentType; qty: number; reason: string }) => api.post<Adjustment>('/stock-adjustments', body),
  stockCount: (items: { product_id: number; counted: number }[], reason: string) =>
    api.post<Adjustment[]>('/stock-counts', { items, reason }),

  /** Returns the updated sale and the exact refund (decimal string) computed by the server. */
  returnItems: async (saleId: number, body: { reason: string; items: { sale_item_id: number; qty: number; restock: boolean }[] }) => {
    const { data, meta } = await api.postMeta<Sale>(`/sales/${saleId}/returns`, body)
    return { sale: data, refund: String(meta.refund ?? '0.00') }
  },

  importPreview: (file: File) => {
    const form = new FormData()
    form.append('file', file)
    return api.upload<ImportPreview>('/products/import/preview', form)
  },
  importConfirm: (token: string) => api.post<{ imported: number; skipped: number }>('/products/import/confirm', { token }),

  activity: async (beforeId?: number) => {
    const { data, meta } = await api.list<ActivityEntry[]>(`/activity-logs${beforeId ? `?before_id=${beforeId}` : ''}`)
    return { items: data, next: (meta.next_before_id as number | null) ?? null }
  },
}

/* ---------- Reports ---------- */

export interface SalesReport {
  from: string
  to: string
  totals: { net_sales: string; sales_count: number; units: number; average_sale: string; returns_value: string; returned_units: number; profit?: string }
  daily: { date: string; total: string; count: number; units: number; profit?: string }[]
  by_category: { id: number; name: string; icon: string | null; total: string; units: number }[]
  top_products: { id: number; name: string; size: string | null; units: number; total: string }[]
  by_payment: { method: PaymentMethod; total: string; count: number }[]
}

export interface StockReport {
  totals: { products: number; units: number; retail_value: string; received_units?: number; sold_units: number; sold_value: string; cost_value?: string; in_stock: number; low_stock: number; out_of_stock: number }
  by_category: { name: string; icon: string | null; units: number; retail_value: string }[]
  products: {
    id: number; name: string; size: string | null; sku: string; category: string | null; category_icon: string | null
    stock_on_hand: number; units_per_box: number; boxes: number; loose: number; reorder_level: number; stock_status: StockStatus
    selling_price: string; box_price?: string; box_price_set?: boolean; retail_value: string; cost_value?: string
    sold_qty: number; sold_boxes: number; sold_loose: number; sold_value: string; received_qty?: number; leased_qty?: number; other_qty?: number; tally_ok?: boolean
  }[]
}

export const reports = {
  sales: (from: string, to: string) => api.get<SalesReport>(`/reports/sales${qs({ from, to })}`),
  stock: () => api.get<StockReport>('/reports/stock'),
  salesPdf: (from: string, to: string) => api.download(`/reports/sales/pdf${qs({ from, to })}`, `sales-${from}-to-${to}.pdf`),
  stockPdf: () => api.download('/reports/stock/pdf', 'stock.pdf'),
  /** PDFs made for sending: buying prices and profit are left out. */
  salesPdfFile: (from: string, to: string) => api.file(`/reports/sales/pdf${qs({ from, to, share: 1 })}`, `sales-${from}-to-${to}.pdf`),
  stockPdfFile: () => api.file('/reports/stock/pdf?share=1', 'stock.pdf'),
}

/* ---------- Developer support ---------- */

export interface SystemStatus {
  owners: StaffUser[]
  audit: { ok: boolean; broken_at: number | null; entries: number; at: string } | null
  stock_mismatches: number
  pending_updates: number
  security: {
    blocked: { ip: string; reason: string; at: string; until: string }[]
    failed_logins_24h: number
    lockouts_24h: number
    recent: { action: string; ip: string | null; detail: string | null; at: string }[]
  }
  last_backup: { ok: boolean; at: string; name?: string; size?: number; offsite?: boolean; photos?: number; error?: string } | null
  backups: { name: string; size: number; created_at: string; offsite: boolean }[]
  offsite_configured: boolean
  checks: { key: string; label: string; ok: boolean; fix: string }[]
  app: { environment: string; debug: boolean; php: string; laravel: string; time: string }
}

export interface AccessSettings {
  choices: string[]
  blocked: string[]
  hidden_tabs: string[]
  tabs: string[]
}

export const system = {
  status: () => api.get<SystemStatus>('/system/status'),
  layout: () => api.get<{ layout: import('../lib/layout').Layout; options: Record<string, string[]>; defaults: import('../lib/layout').Layout }>('/system/layout'),
  updateLayout: (body: import('../lib/layout').Layout) => api.put<{ layout: import('../lib/layout').Layout }>('/system/layout', body),
  access: () => api.get<AccessSettings>('/system/access'),
  updateAccess: (body: { blocked: string[]; hidden_tabs: string[] }) => api.put<AccessSettings>('/system/access', body),
  auditCheck: () => api.post<NonNullable<SystemStatus['audit']>>('/system/audit-check'),
  backup: () => api.post<{ name: string; size: number; offsite: boolean; tables: number; photos: number }>('/system/backups'),
  migrate: () => api.post<{ ran: string[]; message: string }>('/system/migrate'),
  unblock: (ip: string) => api.post<{ ip: string }>('/system/unblock', { ip }),
  shop: () => api.get<ShopOverview>('/system/shop'),
  /** Every shop (each person has their own). */
  shops: () => api.get<ShopRow[]>('/system/shops'),
  hideShop: (id: number, reason: string) => api.post<unknown>(`/system/shops/${id}/hide`, { reason: reason || null }),
  showShop: (id: number) => api.post<unknown>(`/system/shops/${id}/show`),
  /** Remove a shop and everything in it; its name must be typed to confirm. */
  removeShop: (id: number, confirm: string) => api.delete<{ removed: Record<string, number> }>(`/system/shops/${id}`, { confirm }),
  mail: () => api.get<MailSettings>('/system/mail'),
  updateMail: (body: Partial<MailSettingsInput & RelayInput & { relay_off: boolean }>) => api.put<MailSettings>('/system/mail', body),
  testMail: (to: string, sender: 'account' | 'info') => api.post<MailSettings>('/system/mail/test', { to, sender }),
  /** Sign in to the mail server with one mailbox; sends nothing. */
  checkMail: (sender: 'account' | 'info' | 'relay') => api.post<MailSettings & { check: MailCheck }>('/system/mail/check', { sender }),
  /** Forget the email settings saved in the app (the server's own settings apply). */
  resetMail: () => api.delete<MailSettings>('/system/mail'),
  /** Clear one entry of the email log, or all of it (no id). */
  clearMailLog: (id?: number) => api.delete<MailSettings>(id ? `/system/mail/log/${id}` : '/system/mail/log'),
  starterCategories: () => api.get<StarterCategoryList>('/system/categories'),
  saveStarterCategories: (items: StarterCategory[]) => api.put<StarterCategoryList>('/system/categories', { items }),
  pushCategory: (item: { name: string; icon?: string; colour?: string }) => api.post<StarterCategoryList & { added_to: number }>('/system/categories/push', item),
  news: (subject: string, body: string) => api.post<{ emails: number }>('/system/news', { subject, body }),
  emails: (body: { audience: 'all' | 'chosen'; user_ids?: number[]; subject: string; body: string; in_app: boolean }) =>
    api.post<{ emailed: number; in_app: number; unconfirmed: number; unconfirmed_names: string[]; opted_out: number; missing: number }>('/system/emails', body),
  release: () => api.get<ReleaseInfo>('/system/release'),
  updateRelease: (body: { auto_update?: boolean; notes?: string | null }) => api.put<ReleaseInfo>('/system/release', body),
  pushUpdate: (message?: string) => api.post<{ version: string }>('/system/release/push', { message: message || null }),
  refreshEveryone: () => api.post<{ sent: boolean }>('/system/release/refresh'),
  devices: () => api.list<DeviceSummary[]>('/system/devices'),
  removeDevice: (id: number) => api.delete<null>(`/system/devices/${id}`),
  /** In the app; with email: also by email (confirmed emails only). */
  message: (body: { user_id: number; device_id?: number | null; title: string; body?: string; email?: boolean }) => api.post<{ to: string; emailed: boolean }>('/system/messages', body),
  danger: (body: { action: DangerAction; password: string; confirm: string; include_users?: boolean; without_backup?: boolean }) => api.post<Record<string, number | string>>('/system/danger', body),
  downloadBackup: (name: string) => api.download(`/system/backups/${encodeURIComponent(name)}`, name),
}

export type DangerAction = 'zero_stock' | 'clear_sales' | 'delete_products' | 'empty_all'

export interface ShopRow {
  id: number; name: string; hidden: boolean; hidden_reason: string | null; hidden_at: string | null; created_at: string | null
  owner: { id: number; name: string; email: string; phone: string | null } | null
  users: number; products: number; sales: number; sales_value: string
}

export interface ShopOverview {
  name: string
  owners: { id: number; name: string; email: string; phone: string | null; active: boolean; pending: boolean; last_login_at: string | null }[]
  counts: { products: number; pieces: number; categories: number; sales: number; deliveries: number; sales_value: string }
}

export interface MailSettingsInput {
  host: string
  port: number
  encryption: 'ssl' | 'tls' | 'none'
  from_name: string
  account_address: string
  account_password: string
  info_address: string
  info_password: string
  events: Record<string, boolean>
}

/** The email service (relay) that sends every email when it is set up. */
export interface RelayInput { relay_host: string; relay_port: number; relay_encryption: 'ssl' | 'tls'; relay_username: string; relay_password: string }

export interface MailSettings extends Omit<MailSettingsInput, 'account_password' | 'info_password'>, Omit<RelayInput, 'relay_password'> {
  relay_password_set: boolean
  relay_ready: boolean
  account_password_set: boolean
  info_password_set: boolean
  ready: boolean
  event_labels: Record<string, string>
  last_sent: { at: string; subject: string; via: string; from?: string } | null
  last_error: { at: string; subject: string; error: string; from?: string } | null
  /** "saved" in the app, or "env" from the server's settings file. */
  sources?: Record<string, 'saved' | 'env'>
  /** The latest emails: sent or failed, and why. */
  log?: { id: number; sender: string; from: string | null; to: string[]; subject: string; status: 'sent' | 'failed' | 'logged'; error: string | null; at: string | null }[]
}

export interface MailCheck { ok: boolean; sender: 'account' | 'info' | 'relay'; address: string; message: string; server: string | null }

export type EmailFile = 'sales_pdf' | 'sales_csv' | 'stock_pdf' | 'stock_csv'
export type EmailPrefs = { login_alert: boolean; news: boolean; stock: boolean }

export const mail = {
  prefs: () => api.get<{ email: string; prefs: EmailPrefs }>('/me/email-prefs'),
  updatePrefs: (prefs: Partial<EmailPrefs>) => api.put<{ email: string; prefs: EmailPrefs }>('/me/email-prefs', { prefs }),
  export: (body: { to: string[]; subject?: string; message?: string; files: EmailFile[]; from?: string; until?: string; share?: boolean }) =>
    api.post<{ sent: boolean; to: string[] }>('/mail/export', body),
}

/* ------------------------------ Leases ------------------------------ */

export interface LeaseSummary {
  id: number
  number: string
  customer_name: string
  customer_phone: string | null
  total: string
  paid: string
  balance: string
  status: 'open' | 'paid'
  next_due_date: string | null
  next_due_amount: string | null
  due: 'overdue' | 'today' | 'later' | null
  items_count: number
  leased_at: string
  paid_at: string | null
}

export interface Lease extends LeaseSummary {
  note: string | null
  created_by: string | null
  items: { id: number; product_id: number; name: string; size: string | null; qty: number; units_per_box: number; boxes: number; loose: number; unit_price: string; box_price: string | null; line_total: string }[]
  payments: { id: number; amount: string; balance_after: string; note: string | null; paid_at: string; received_by: string | null }[]
}

export interface LeaseInput {
  customer_name: string
  customer_phone?: string
  note?: string
  items: { product_id: number; qty: number }[]
  deposit?: string
  next_due_date?: string
  next_due_amount?: string
}

export const leases = {
  list: (status: 'open' | 'paid', q = '') => api.get<{ leases: LeaseSummary[]; totals: { open: number; owed: string; due_now: number } }>(`/leases${qs({ status, q: q || undefined })}`),
  get: (id: number | string) => api.get<Lease>(`/leases/${id}`),
  create: (body: LeaseInput) => api.post<Lease>('/leases', body),
  pay: (id: number, body: { amount: string; note?: string; next_due_date?: string; next_due_amount?: string }) => api.post<Lease>(`/leases/${id}/payments`, body),
  schedule: (id: number, body: { next_due_date: string | null; next_due_amount?: string | null }) => api.put<Lease>(`/leases/${id}/schedule`, body),
}

export interface ReleaseInfo {
  server: { version: string; built: string } | null
  auto_update: boolean
  notes: string | null
  announced: string | null
  users: { id: number; name: string; role: string; version: string | null; built: string | null; seen_at: string | null; latest: boolean }[]
}

export interface Customer {
  key: string
  name: string | null
  phone: string | null
  sales_count: number
  sales_total: string
  credit_count: number
  credit_total: string
  owed: string
  last_at: string | null
}

export interface CustomerHistory {
  key: string
  name: string | null
  phone: string | null
  sales_total: string
  credit_total: string
  owed: string
  sales: { id: number; number: string; total: string; sold_at: string; items: { name: string | null; qty: number; units_per_box: number }[] }[]
  credit: { id: number; number: string; total: string; paid: string; balance: string; status: 'open' | 'paid'; items_count: number; leased_at: string; next_due_date: string | null }[]
}

export const customers = {
  list: (q = '') => api.list<Customer[]>(`/customers${q ? `?q=${encodeURIComponent(q)}` : ''}`),
  history: (key: string) => api.get<CustomerHistory>(`/customers/history?key=${encodeURIComponent(key)}`),
}

export interface DeviceSummary {
  id: number
  code: string
  label: string
  type: 'phone' | 'tablet' | 'desktop'
  os: string | null
  os_version: string | null
  brand: string | null
  model: string | null
  browser: string | null
  installed: boolean
  screen: string | null
  app_version: string | null
  user_id: number | null
  user_name: string | null
  user_code: string | null
  first_seen_at: string | null
  last_seen_at: string | null
}
