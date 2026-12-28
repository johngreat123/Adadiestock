import { ArrowRight, CalendarDays, Loader2, Plus, Search, Trash2 } from 'lucide-react'
import { refreshCatalogue } from '../../services/syncManager'
import { useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { BottomSheet } from '../../components/BottomSheet'
import { countPieces, startCount, StockCalc, type Count } from '../../components/StockCalc'
import { ConfirmSheet } from '../../components/ConfirmSheet'
import { ProductThumb } from '../../components/ProductThumb'
import { TopBar } from '../../components/TopBar'
import { EmptyState, QtyStepper } from '../../components/ui'
import { useApi, useDebounced } from '../../hooks/useApi'
import { todayIso } from '../../lib/format'
import { ApiError } from '../../services/api'
import { shop, type Product } from '../../services/shop'

interface Line {
  product: Product
  /** How it was counted: boxes × pieces in each box + loose pieces. */
  count: Count
  /** Always in pieces (= the count's total). */
  quantity: number
  damaged: number
}

/**
 * Add stock: the date, then products with the
 * quantity that arrived and how many were damaged. One save puts the good
 * units into stock.
 */
export default function ReceiveNew() {
  const navigate = useNavigate()
  const [date, setDate] = useState(todayIso())
  const [notes, setNotes] = useState('')
  const [lines, setLines] = useState<Line[]>([])
  const [pickerOpen, setPickerOpen] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)
  const [busy, setBusy] = useState(false)
  const [confirming, setConfirming] = useState(false)

  const totals = useMemo(() => lines.reduce(
    (t, l) => ({ quantity: t.quantity + l.quantity, damaged: t.damaged + l.damaged }), { quantity: 0, damaged: 0 },
  ), [lines])

  function update(productId: number, patch: Partial<Line>) {
    setLines((ls) => ls.map((l) => {
      if (l.product.id !== productId) return l
      const next = { ...l, ...patch }
      if (patch.count) next.quantity = countPieces(patch.count)
      return { ...next, damaged: Math.min(next.damaged, next.quantity) }
    }))
  }

  async function save() {
    setConfirming(false)
    setBusy(true)
    setError(null)
    try {
      const receipt = await shop.receiveGoods({
        received_on: date,
        notes: notes || undefined,
        items: lines.map((l) => ({ product_id: l.product.id, quantity: l.quantity, damaged: l.damaged })),
      })
      void refreshCatalogue().catch(() => undefined) // Items and offline selling see the new stock at once
      navigate(`/receive/${receipt.id}`, { replace: true })
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong.'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <TopBar title="Add stock" />
      <div className="px-5 pb-32">
        {/* Date (today by default) */}
        <label className="flex h-14 items-center gap-3 rounded-full bg-card px-5 shadow-soft">
          <CalendarDays className="size-[18px] shrink-0" strokeWidth={1.75} />
          <span className="text-[14px] text-muted">Date</span>
          <input type="date" aria-label="Date the stock arrived" value={date} max={todayIso()} onChange={(e) => setDate(e.target.value)}
            className="min-w-0 flex-1 bg-transparent text-right text-[15px] font-medium outline-none" />
        </label>
        {error?.field('received_on') && <p className="mt-1.5 ml-4 text-[13px] text-danger">{error.field('received_on')}</p>}

        {/* Lines */}
        <div className="mt-5 flex flex-col gap-2.5">
          {lines.length === 0 && (
            <>
              <EmptyState emoji="📦" title="What arrived?">Add each product you counted, with how many and any damaged.</EmptyState>
              <HowToCount />
            </>
          )}
          {lines.map((l, index) => {
            const lineError = error?.field(`items.${index}.product_id`) ?? error?.field(`items.${index}.damaged`) ?? error?.field(`items.${index}.quantity`)
            return (
              <div key={l.product.id} className={`rounded-[22px] bg-card p-3.5 shadow-soft ${lineError ? 'ring-2 ring-danger' : ''}`}>
                <div className="flex items-center gap-3">
                  <ProductThumb product={l.product} size="sm" />
                  <div className="min-w-0 flex-1">
                    <p className="truncate font-medium">{l.product.name}</p>
                    <p className="text-[13px] text-muted">{l.product.size} · now {l.product.stock_on_hand} in stock</p>
                  </div>
                  <button type="button" aria-label={`Remove ${l.product.name}`} onClick={() => setLines((ls) => ls.filter((x) => x.product.id !== l.product.id))}
                    className="tap grid place-items-center text-muted"><Trash2 className="size-[18px]" strokeWidth={1.75} /></button>
                </div>
                <div className="mt-3">
                  <p className="mb-1 ml-2 text-[12px] font-medium text-muted">Received</p>
                  <StockCalc label={l.product.name} value={l.count} productBox={Math.max(1, l.product.units_per_box)}
                    onChange={(c) => update(l.product.id, { count: c })} />
                </div>
                <Damaged name={l.product.name} value={l.damaged} max={l.quantity} onChange={(v) => update(l.product.id, { damaged: v })} />
                <p className="mt-2 ml-2 text-[13px]">
                  <span className="font-semibold text-leaf-ink">+{l.quantity - l.damaged}</span> into stock
                </p>
                {lineError && <p className="mt-1 ml-2 text-[13px] text-danger">{lineError}</p>}
              </div>
            )
          })}
          <button type="button" onClick={() => setPickerOpen(true)}
            className="flex h-14 items-center justify-center gap-2 rounded-full border-2 border-dashed border-ink/20 font-medium disabled:opacity-50">
            <Plus className="size-5" /> Add product
          </button>
        </div>

        <label className="mt-4 block">
          <span className="sr-only">Notes</span>
          <textarea value={notes} onChange={(e) => setNotes(e.target.value)} rows={2} placeholder="Notes (optional)"
            className="w-full rounded-[22px] bg-cream-deep px-5 py-4 text-base outline-none focus:bg-white focus:ring-2 focus:ring-ink" />
        </label>

        {error && Object.keys(error.errors).length === 0 && (
          <p role="alert" className="mt-3 rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error.message}</p>
        )}
      </div>

      {/* Sticky summary + save */}
      <div className="safe-bottom fixed inset-x-0 bottom-0 z-30 mx-auto max-w-(--app-w) rounded-t-[28px] bg-card px-5 pt-4 shadow-[0_-10px_30px_rgb(28_28_28/0.08)]">
        <div className="mb-3 flex justify-between text-[14px]">
          <span className="text-muted">{lines.length} product{lines.length === 1 ? '' : 's'} · {totals.quantity} received · {totals.damaged} damaged</span>
          <span className="font-semibold text-leaf-ink">+{totals.quantity - totals.damaged}</span>
        </div>
        <button type="button" onClick={() => setConfirming(true)} disabled={busy || lines.length === 0}
          className="flex h-14 w-full items-center justify-between rounded-full bg-inverse pl-8 pr-6 text-[17px] font-medium text-white disabled:opacity-50">
          <span className="flex-1 text-center">{busy ? 'Saving…' : 'Add to stock'}</span>
          {busy ? <Loader2 className="size-5 animate-spin" /> : <ArrowRight className="size-5" />}
        </button>
      </div>

      <ConfirmSheet open={confirming} title="Add to stock?" confirmLabel="Yes, add to stock" busy={busy}
        onCancel={() => setConfirming(false)} onConfirm={() => void save()}>
        <p className="mb-2 text-[13px] text-muted">Stock arriving on {date}</p>
        <ul className="divide-y divide-line">
          {lines.map((l) => (
            <li key={l.product.id} className="flex justify-between gap-3 py-2 text-[15px]">
              <span className="min-w-0">
                <span className="block truncate">{l.product.name}{l.product.size ? ` · ${l.product.size}` : ''}</span>
                <span className="block text-[12px] text-muted tabular-nums">
                  {l.count.boxes > 0 ? `${l.count.boxes} × ${l.count.perBox}` : ''}{l.count.boxes > 0 && l.count.loose > 0 ? ' + ' : ''}{l.count.loose > 0 ? `${l.count.loose} loose` : ''} = {l.quantity} pcs
                </span>
              </span>
              <span className="shrink-0 tabular-nums">+{l.quantity - l.damaged}{l.damaged ? <span className="ml-1 text-[12px] text-danger">({l.damaged} damaged)</span> : null}</span>
            </li>
          ))}
        </ul>
        <p className="mt-2 border-t border-ink pt-2 text-right font-semibold">{totals.quantity - totals.damaged} pieces into stock</p>
      </ConfirmSheet>

      <ProductPicker open={pickerOpen} onClose={() => setPickerOpen(false)}
        exclude={lines.map((l) => l.product.id)}
        onPick={(p) => { const perBox = Math.max(1, p.units_per_box); setLines((ls) => [...ls, { product: p, count: startCount(perBox), quantity: countPieces(startCount(perBox)), damaged: 0 }]); setPickerOpen(false) }}
        onNew={() => navigate('/products/new')} />
    </>
  )
}

function ProductPicker({ open, onClose, exclude, onPick, onNew }: {
  open: boolean; onClose: () => void; exclude: number[]; onPick: (p: Product) => void; onNew: () => void
}) {
  const [q, setQ] = useState('')
  const search = useDebounced(q)
  const products = useApi(
    () => (open ? shop.products({ q: search, per_page: 50 }) : Promise.resolve({ items: [], total: 0, lastPage: 1 })),
    [open, search],
  )
  const items = (products.data?.items ?? []).filter((p) => !exclude.includes(p.id))

  return (
    <BottomSheet open={open} onClose={onClose} title="Add product">
      <label className="flex h-12 items-center gap-3 rounded-full bg-card px-4 ring-2 ring-ink">
        <Search className="size-5 text-muted" strokeWidth={1.75} aria-hidden />
        <input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search name, brand or barcode" aria-label="Search products"
          className="h-full flex-1 bg-transparent text-base outline-none" />
      </label>
      <ul className="-mx-6 mt-3 max-h-[46dvh] overflow-y-auto px-6">
        {items.map((p) => (
          <li key={p.id}>
            <button type="button" onClick={() => onPick(p)} className="flex w-full items-center gap-3 rounded-[18px] py-2.5 text-left">
              <ProductThumb product={p} size="sm" />
              <span className="min-w-0 flex-1">
                <span className="block truncate font-medium">{p.name}</span>
                <span className="text-[13px] text-muted">{p.size} · {p.stock_on_hand} in stock</span>
              </span>
              <Plus className="size-5" />
            </button>
          </li>
        ))}
        {products.data && items.length === 0 && <p className="py-6 text-center text-muted">No products found.</p>}
      </ul>
      <button type="button" onClick={onNew} className="mt-3 h-12 w-full rounded-full bg-sun font-medium">+ New product</button>
    </BottomSheet>
  )
}

/** Worked examples of boxes × pieces in each box (shown before the first product). */
function HowToCount() {
  const rows = [
    { say: '5 boxes, 12 pieces in each box', boxes: 5, per: 12, loose: 0 },
    { say: '1 box of 12', boxes: 1, per: 12, loose: 0 },
    { say: '3 boxes of 24, plus 5 loose', boxes: 3, per: 24, loose: 5 },
    { say: '8 single pieces (no box)', boxes: 0, per: 12, loose: 8 },
  ]
  return (
    <div className="mt-3 rounded-[22px] bg-card p-4 shadow-soft">
      <p className="font-semibold">How to count</p>
      <p className="text-[13px] text-muted">Enter <b>Boxes</b> × <b>Pieces in each box</b>, then any <b>Loose pieces</b>. ShopStock adds them up.</p>
      <ul className="mt-3 divide-y divide-line text-[13.5px]">
        {rows.map((r) => (
          <li key={r.say} className="flex items-center justify-between gap-3 py-2">
            <span className="min-w-0">{r.say}</span>
            <span className="shrink-0 rounded-full bg-cream-deep px-2.5 py-1 font-medium tabular-nums">
              {r.boxes > 0 ? `${r.boxes} × ${r.per}` : ''}{r.boxes > 0 && r.loose > 0 ? ' + ' : ''}{r.loose > 0 ? `${r.loose}` : ''} = <b>{r.boxes * r.per + r.loose}</b>
            </span>
          </li>
        ))}
      </ul>
    </div>
  )
}

/** Damaged pieces: hidden until needed, so the usual case stays one step. */
function Damaged({ name, value, max, onChange }: { name: string; value: number; max: number; onChange: (v: number) => void }) {
  const [open, setOpen] = useState(value > 0)
  if (!open) {
    return (
      <button type="button" onClick={() => setOpen(true)} className="mt-2 ml-2 text-[13px] font-medium text-ink-soft underline underline-offset-4">
        + Some were damaged?
      </button>
    )
  }
  return (
    <div className="mt-3 flex items-center justify-between">
      <p className="ml-2 text-[13px] font-medium text-muted">Damaged (pieces)</p>
      <QtyStepper label={`${name} damaged`} value={value} min={0} max={max} onChange={onChange} />
    </div>
  )
}
