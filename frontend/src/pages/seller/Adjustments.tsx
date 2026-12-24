import { Plus, Search } from 'lucide-react'
import { useState } from 'react'
import { BottomSheet } from '../../components/BottomSheet'
import { ProductThumb } from '../../components/ProductThumb'
import { TopBar } from '../../components/TopBar'
import { EmptyState, ErrorCard, QtyStepper, Skeleton } from '../../components/ui'
import { useApi, useDebounced } from '../../hooks/useApi'
import { shortDate } from '../../lib/format'
import { ApiError } from '../../services/api'
import { admin, shop, type AdjustmentType, type Product } from '../../services/shop'

const TYPES: { value: AdjustmentType; label: string; emoji: string; hint: string }[] = [
  { value: 'damage', label: 'Damaged', emoji: '💥', hint: 'Broken, leaking or expired in the shop' },
  { value: 'found', label: 'Found', emoji: '🔎', hint: 'Extra units found on the shelf' },
  { value: 'count_correction', label: 'Count fix', emoji: '🧮', hint: 'Shelf count differs (+ or −)' },
  { value: 'other', label: 'Other', emoji: '✏️', hint: 'Any other correction (+ or −)' },
]

/**
 * Stock adjustments: damaged or found items and count fixes. Each one needs
 * a reason and changes stock straight away.
 */
export default function Adjustments() {
  const { data, error, loading, reload } = useApi(() => admin.adjustments(), [])
  const [creating, setCreating] = useState(false)

  return (
    <>
      <TopBar title="Stock adjustments" refresh />
      <div className="px-5 pb-28">
        <div>
          {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
          {loading && !data && <Skeleton className="h-48" />}
          {data && data.length === 0 && <EmptyState emoji="🧾" title="No adjustments yet">Damaged or found items and count fixes appear here.</EmptyState>}
          <ul className="flex flex-col gap-2.5">
            {data?.map((a) => (
              <li key={a.id} className="rounded-[22px] bg-card p-4 shadow-soft">
                <div className="flex items-start gap-3">
                  <span className="text-2xl" aria-hidden>{TYPES.find((t) => t.value === a.type)?.emoji}</span>
                  <div className="min-w-0 flex-1">
                    <p className="truncate font-medium">{a.product?.name}</p>
                    <p className="text-[13px] text-ink-soft">{a.reason}</p>
                    <p className="mt-1 text-[12px] text-muted">{a.created_by} · {shortDate(a.created_at)}</p>
                  </div>
                  <p className={`text-[20px] font-semibold tabular-nums ${a.qty < 0 ? 'text-danger' : 'text-leaf-ink'}`}>{a.qty > 0 ? `+${a.qty}` : a.qty}</p>
                </div>
              </li>
            ))}
          </ul>
        </div>
      </div>

      <button type="button" onClick={() => setCreating(true)} aria-label="New adjustment"
        className="float-above-nav fixed bottom-[100px] right-[max(20px,calc(50vw_-_var(--app-w)/2_+_20px))] z-20 grid size-14 place-items-center rounded-full bg-sun shadow-soft">
        <Plus className="size-6" strokeWidth={2} />
      </button>
      {creating && <NewAdjustmentSheet onClose={() => setCreating(false)} onDone={() => { setCreating(false); void reload() }} />}
    </>
  )
}

function NewAdjustmentSheet({ onClose, onDone }: { onClose: () => void; onDone: () => void }) {
  const [product, setProduct] = useState<Product | null>(null)
  const [q, setQ] = useState('')
  const search = useDebounced(q)
  const results = useApi(() => (product ? Promise.resolve({ items: [], total: 0, lastPage: 1 }) : shop.products({ q: search, per_page: 20 })), [search, product])
  const [type, setType] = useState<AdjustmentType>('damage')
  const [qty, setQty] = useState(1)
  const [minus, setMinus] = useState(true)
  const [reason, setReason] = useState('')
  const [error, setError] = useState<ApiError | null>(null)
  const [busy, setBusy] = useState(false)
  const signed = type === 'damage' ? -qty : type === 'found' ? qty : minus ? -qty : qty

  async function save() {
    if (!product) return
    setBusy(true)
    setError(null)
    try {
      await admin.createAdjustment({ product_id: product.id, type, qty: signed, reason })
      onDone()
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong.'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <BottomSheet open onClose={onClose} title="Adjust stock">
      {!product ? (
        <>
          <label className="flex h-12 items-center gap-3 rounded-full bg-card px-4 ring-2 ring-ink">
            <Search className="size-5 text-muted" aria-hidden />
            <input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Which product?" aria-label="Search products" className="h-full flex-1 bg-transparent text-base outline-none" />
          </label>
          <ul className="-mx-6 mt-2 max-h-[48dvh] overflow-y-auto px-6">
            {results.data?.items.map((p) => (
              <li key={p.id}>
                <button type="button" onClick={() => setProduct(p)} className="flex w-full items-center gap-3 py-2.5 text-left">
                  <ProductThumb product={p} size="sm" />
                  <span className="min-w-0 flex-1"><span className="block truncate font-medium">{p.name}</span><span className="text-[13px] text-muted">{p.stock_on_hand} in stock</span></span>
                </button>
              </li>
            ))}
          </ul>
        </>
      ) : (
        <div className="flex flex-col gap-3">
          <button type="button" onClick={() => setProduct(null)} className="flex items-center gap-3 rounded-[20px] bg-card p-3 text-left shadow-soft">
            <ProductThumb product={product} size="sm" />
            <span className="min-w-0 flex-1"><span className="block truncate font-medium">{product.name}</span><span className="text-[13px] text-muted">{product.stock_on_hand} in stock · tap to change</span></span>
          </button>
          <div className="grid grid-cols-2 gap-2">
            {TYPES.map((t) => (
              <button key={t.value} type="button" onClick={() => setType(t.value)} aria-pressed={type === t.value}
                className={`rounded-[18px] p-3 text-left ${type === t.value ? 'bg-inverse text-white' : 'bg-card shadow-soft'}`}>
                <span className="text-lg">{t.emoji}</span> <span className="font-medium">{t.label}</span>
                <span className={`mt-0.5 block text-[11.5px] ${type === t.value ? 'text-white/60' : 'text-muted'}`}>{t.hint}</span>
              </button>
            ))}
          </div>
          <div className="flex items-center justify-between">
            {(type === 'count_correction' || type === 'other') ? (
              <div className="flex rounded-full bg-cream-deep p-1">
                <button type="button" onClick={() => setMinus(true)} className={`h-10 rounded-full px-4 font-medium ${minus ? 'bg-card shadow-soft' : ''}`}>Fewer</button>
                <button type="button" onClick={() => setMinus(false)} className={`h-10 rounded-full px-4 font-medium ${!minus ? 'bg-card shadow-soft' : ''}`}>More</button>
              </div>
            ) : <span className="font-medium">{type === 'damage' ? 'Units damaged' : 'Units found'}</span>}
            <QtyStepper label="Quantity" value={qty} min={1} onChange={setQty} />
          </div>
          <label>
            <span className="sr-only">Reason</span>
            <textarea value={reason} onChange={(e) => setReason(e.target.value)} rows={2} placeholder="Reason (required)"
              className={`w-full rounded-[22px] px-5 py-4 text-base outline-none focus:bg-white focus:ring-2 focus:ring-ink ${error?.field('reason') ? 'bg-danger-soft/60 ring-1 ring-danger' : 'bg-cream-deep'}`} />
          </label>
          {error?.field('reason') && <p className="-mt-2 ml-5 text-[13px] text-danger">{error.field('reason')}</p>}
          {error && !error.field('reason') && <p role="alert" className="rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error.message}</p>}
          <p className="text-center text-[14px]">Stock {product.stock_on_hand} → <span className="font-semibold">{Math.max(0, product.stock_on_hand + signed)}</span></p>
          <button type="button" disabled={busy || reason.trim().length < 3} onClick={() => void save()} className="h-14 rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-50">
            {busy ? 'Saving…' : 'Save adjustment'}
          </button>
        </div>
      )}
    </BottomSheet>
  )
}
