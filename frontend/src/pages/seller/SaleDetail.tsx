import { Undo2 } from 'lucide-react'
import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { BottomSheet } from '../../components/BottomSheet'
import { TopBar } from '../../components/TopBar'
import { ErrorCard, Pill, QtyStepper, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { longDate, money, time } from '../../lib/format'
import { boxLabel } from '../../lib/pricing'
import { ApiError } from '../../services/api'
import { admin, shop, type Sale } from '../../services/shop'
import { useAuthStore } from '../../store/useAuthStore'

/** One sale. Profit appears only when the API includes it (owner/developer). The owner can return items. */
export default function SaleDetail() {
  const id = Number(useParams().id)
  const canReturn = useAuthStore((s) => s.can('sales.return'))
  const { data: sale, error, reload } = useApi(() => shop.sale(id), [id])
  const [returning, setReturning] = useState(false)
  const [refund, setRefund] = useState<string | null>(null)
  const returnable = sale?.items?.some((i) => i.qty > (i.returned_qty ?? 0)) ?? false

  return (
    <>
      <TopBar title={sale?.number ?? 'Sale'} refresh />
      <div className="px-5 pb-8">
        {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
        {!sale && !error && <Skeleton className="h-64" />}
        {sale && (
          <>
            <div className="rounded-(--radius-card) bg-sun p-5">
              <p className="text-[13px] text-ink-soft">{longDate(sale.sold_at)} · {time(sale.sold_at)}</p>
              <p className="mt-1 text-[36px] font-semibold leading-none tracking-tight tabular-nums">{money(sale.total)}</p>
              <p className="mt-2 text-[14px]">Paid · by {sale.sold_by}</p>
              {(sale.customer_name || sale.customer_phone) && (
                <Link to={`/customers/view?key=${encodeURIComponent(sale.customer_phone ? `p:${sale.customer_phone}` : `n:${(sale.customer_name ?? '').toLowerCase()}`)}`}
                  className="mt-1 inline-block text-[14px] font-medium underline underline-offset-4">
                  Customer: {sale.customer_name ?? 'No name'}{sale.customer_phone ? ` · ${sale.customer_phone}` : ''}
                </Link>
              )}
              <div className="mt-3 flex flex-wrap gap-2">
                {sale.profit !== undefined && <Pill className="bg-inverse text-white">Profit {money(sale.profit)}</Pill>}
                {sale.status !== 'completed' && <Pill className="bg-card/70">{sale.status === 'returned' ? 'Fully returned' : 'Partly returned'}</Pill>}
              </div>
            </div>
            {refund && <p role="status" className="mt-3 rounded-[18px] bg-leaf px-4 py-3 text-[14px] text-leaf-ink">Return saved. Refund the customer {money(refund)}.</p>}
            <ul className="mt-4 divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
              {sale.items?.map((i) => (
                <li key={i.id} className="flex items-center gap-3 px-5 py-3.5">
                  <span className="grid size-9 place-items-center rounded-full bg-cream-deep text-[14px] font-semibold">{i.qty}</span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-medium">{i.name}</span>
                    <span className="text-[13px] text-muted">{(i.units_per_box ?? 1) > 1 ? boxLabel(i.qty, i.units_per_box ?? 1) : `${money(i.unit_price)} each`}{(i.returned_qty ?? 0) > 0 ? ` · ${i.returned_qty} returned` : ''}</span>
                  </span>
                  <span className="font-semibold tabular-nums">{money(i.line_total)}</span>
                </li>
              ))}
            </ul>
            <Link to={`/sales/${sale.id}/receipt`} className="mt-4 flex h-14 items-center justify-center rounded-full bg-inverse text-[17px] font-medium text-white">Receipt</Link>
            {canReturn && returnable && (
              <button type="button" onClick={() => setReturning(true)} className="mt-2 flex h-12 w-full items-center justify-center gap-2 rounded-full bg-card font-medium shadow-soft">
                <Undo2 className="size-5" /> Return items
              </button>
            )}
          </>
        )}
      </div>
      {sale && returning && (
        <ReturnSheet sale={sale} onClose={() => setReturning(false)} onDone={(r) => { setReturning(false); setRefund(r); void reload() }} />
      )}
    </>
  )
}

function ReturnSheet({ sale, onClose, onDone }: { sale: Sale; onClose: () => void; onDone: (refund: string) => void }) {
  const [qty, setQty] = useState<Record<number, number>>({})
  const [damaged, setDamaged] = useState<Record<number, boolean>>({})
  const [reason, setReason] = useState('')
  const [error, setError] = useState<ApiError | null>(null)
  const [busy, setBusy] = useState(false)
  const lines = (sale.items ?? []).filter((i) => (qty[i.id] ?? 0) > 0)

  async function save() {
    setBusy(true)
    setError(null)
    try {
      const { refund } = await admin.returnItems(sale.id, {
        reason,
        items: lines.map((i) => ({ sale_item_id: i.id, qty: qty[i.id]!, restock: !damaged[i.id] })),
      })
      onDone(refund)
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong.'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <BottomSheet open onClose={onClose} title="Return items">
      <ul className="-mx-6 flex max-h-[42dvh] flex-col gap-2 overflow-y-auto px-6">
        {sale.items?.map((i) => {
          const left = i.qty - (i.returned_qty ?? 0)
          if (left <= 0) return null
          return (
            <li key={i.id} className="rounded-[20px] bg-card p-3.5 shadow-soft">
              <div className="flex items-center justify-between gap-2">
                <span className="min-w-0"><span className="block truncate font-medium">{i.name}</span><span className="text-[12.5px] text-muted">{left} can be returned</span></span>
                <QtyStepper label={`Return ${i.name}`} value={qty[i.id] ?? 0} min={0} max={left} onChange={(v) => setQty((q) => ({ ...q, [i.id]: v }))} />
              </div>
              {(qty[i.id] ?? 0) > 0 && (
                <label className="mt-2 flex items-center gap-2 text-[13px]">
                  <input type="checkbox" checked={damaged[i.id] ?? false} onChange={(e) => setDamaged((d) => ({ ...d, [i.id]: e.target.checked }))} className="size-5 accent-ink" />
                  Item is damaged (do not put back on the shelf)
                </label>
              )}
            </li>
          )
        })}
      </ul>
      <textarea value={reason} onChange={(e) => setReason(e.target.value)} rows={2} placeholder="Reason (required)"
        className="mt-3 w-full rounded-[22px] bg-cream-deep px-5 py-4 text-base outline-none focus:bg-white focus:ring-2 focus:ring-ink" />
      {error && <p role="alert" className="mt-2 rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error.field('reason') ?? Object.values(error.errors)[0]?.[0] ?? error.message}</p>}
      <button type="button" disabled={busy || lines.length === 0 || reason.trim().length < 3} onClick={() => void save()}
        className="mt-3 h-14 w-full rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-50">
        {busy ? 'Saving…' : `Return ${lines.reduce((n, i) => n + (qty[i.id] ?? 0), 0)} item(s)`}
      </button>
    </BottomSheet>
  )
}
