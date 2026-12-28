import { Trash2 } from 'lucide-react'
import { useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { BottomSheet } from '../../components/BottomSheet'
import { ConfirmSheet } from '../../components/ConfirmSheet'
import { CustomerFields, type CustomerValue } from '../../components/CustomerFields'
import { ProductThumb } from '../../components/ProductThumb'
import { QuantitySheet } from '../../components/QuantitySheet'
import { QtyStepper } from '../../components/ui'
import { money, uuid } from '../../lib/format'
import { boxLabel, splitBoxes } from '../../lib/pricing'
import { ApiError } from '../../services/api'
import { queueSale } from '../../services/offlineDB'
import { shop, type Product, type SaleInput } from '../../services/shop'
import { useSyncStore } from '../../services/syncManager'
import { cartTotal, useCartStore } from '../../store/useCartStore'

/**
 * The sale: each ticked product with its quantity (pieces by default; tap the
 * number to type it, with an optional Boxes switch), Remove, total,
 * then a "Create this sale?" confirmation.
 * One idempotency key per checkout attempt: if the network drops and the
 * seller taps again, the server returns the same sale instead of a duplicate.
 */
export type SaleDone = { offline: false; id: number } | { offline: true; key: string }

/** Phones and smaller tablets: the sale slides up from the bottom. */
export default function CartSheet({ open, onClose, onDone }: { open: boolean; onClose: () => void; onDone: (result: SaleDone) => void }) {
  return (
    <BottomSheet open={open} onClose={onClose} title="New sale">
      <CartBody onClose={onClose} onDone={onDone} />
    </BottomSheet>
  )
}

/**
 * The sale itself. Shown in the sheet above, or always open beside the
 * products on a tablet in landscape (`panel`: taller list, no sheet).
 */
export function CartBody({ onClose, onDone, panel = false }: { onClose?: () => void; onDone: (result: SaleDone) => void; panel?: boolean }) {
  const lines = useCartStore((s) => s.lines)
  const setQty = useCartStore((s) => s.setQty)
  const clear = useCartStore((s) => s.clear)
  const cart = Object.values(lines)
  const [error, setError] = useState<ApiError | null>(null)
  const [busy, setBusy] = useState(false)
  const [editing, setEditing] = useState<Product | null>(null)
  const [confirming, setConfirming] = useState(false)
  const [customer, setCustomer] = useState<CustomerValue>({ name: '', phone: '' })
  const keyRef = useRef<string>(uuid())
  const navigate = useNavigate()

  function payload(): SaleInput {
    return {
      idempotency_key: keyRef.current,
      ...(customer.name.trim() ? { customer_name: customer.name.trim() } : {}),
      ...(customer.phone.trim() ? { customer_phone: customer.phone.trim() } : {}),
      items: cart.map((l) => ({ product_id: l.product.id, qty: l.qty })),
    }
  }

  function finish(result: SaleDone) {
    clear()
    setCustomer({ name: '', phone: '' })
    keyRef.current = uuid() // next checkout is a new sale
    onDone(result)
  }

  async function complete() {
    setConfirming(false)
    setBusy(true)
    setError(null)
    try {
      const sale = await shop.createSale(payload())
      finish({ offline: false, id: sale.id })
    } catch (e) {
      const err = e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong.')
      // No connection: keep the sale on the phone (same key) and sync later.
      if (err.status === 0) {
        const p = { ...payload(), sold_at: new Date().toISOString() }
        await queueSale(p, cart.map((l) => ({ name: l.product.name, qty: l.qty, line_total: cartTotal([l]) })), cartTotal(cart))
        await useSyncStore.getState().refresh()
        finish({ offline: true, key: p.idempotency_key })
        return
      }
      // A stock error means this attempt is over: a fresh key for the corrected cart.
      if (err.code === 'STOCK_INSUFFICIENT' || err.code === 'VALIDATION_FAILED') keyRef.current = uuid()
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <div className={panel ? '-mx-5 min-h-0 flex-1 overflow-y-auto px-5' : '-mx-6 max-h-[44dvh] overflow-y-auto px-6'}>
        {cart.length === 0 && <p className="py-6 text-center text-muted">{panel ? 'Tick the products sold — they appear here.' : 'No products ticked. Close this and tick the products sold.'}</p>}
        <ul className="flex flex-col gap-2.5">
          {cart.map(({ product, qty }) => {
            const stockErr = error?.errors[`product_${product.id}`]?.[0]
            return (
              <li key={product.id} className={`rounded-[22px] bg-card p-3 shadow-soft ${stockErr ? 'ring-2 ring-danger' : ''}`}>
                <div className="flex items-center gap-3">
                  <ProductThumb product={product} size="sm" />
                  <div className="min-w-0 flex-1">
                    <p className="truncate font-medium">{product.name}{product.size ? <span className="text-ink-soft"> · {product.size}</span> : null}</p>
                    <p className="text-[13px] text-muted">
                      {money(product.selling_price)}/pc{product.units_per_box > 1 && product.box_price ? ` · ${money(product.box_price)}/box` : ''} · {product.units_per_box > 1 ? boxLabel(product.stock_on_hand, product.units_per_box) : `${product.stock_on_hand} pcs`} in stock
                    </p>
                  </div>
                  <button type="button" aria-label={`Remove ${product.name} from the sale`} onClick={() => setQty(product.id, 0)}
                    className="flex h-10 items-center gap-1 rounded-full bg-danger-soft px-3 text-[13px] font-medium text-danger">
                    <Trash2 className="size-4" strokeWidth={2} /> Remove
                  </button>
                </div>
                <div className="mt-2 flex items-center justify-between gap-2">
                  <QtyStepper label={`${product.name} quantity`} value={qty} min={1} max={product.stock_on_hand} onChange={(v) => setQty(product.id, v)} />
                  <span className="font-semibold tabular-nums">{money(cartTotal([{ product, qty }]))}</span>
                </div>
                <button type="button" onClick={() => setEditing(product)}
                  className="mt-2 flex h-10 w-full items-center justify-between rounded-full bg-cream-deep px-4 text-[13.5px] font-medium">
                  <span>{product.units_per_box > 1 ? boxLabel(qty, product.units_per_box) : `${qty} pcs`}</span>
                  <span className="text-ink-soft underline underline-offset-2">{product.units_per_box > 1 ? 'Enter boxes & pieces' : 'Type quantity'}</span>
                </button>
                {product.units_per_box > 1 && (
                  <p className="mt-2 rounded-2xl bg-cream px-3 py-2 text-[12.5px] leading-snug text-ink-soft">
                    Takes <b className="text-ink">{boxLabel(qty, product.units_per_box)}</b>
                    {' '}→ left: <b className="text-ink">{boxLabel(product.stock_on_hand - qty, product.units_per_box)}</b>
                    {(() => {
                      const have = splitBoxes(product.stock_on_hand, product.units_per_box)
                      const take = splitBoxes(qty, product.units_per_box)
                      return take.loose > have.loose ? ' (one box is opened for the loose pieces)' : ''
                    })()}
                  </p>
                )}
                {stockErr && <p className="mt-2 text-[13px] text-danger">{stockErr}</p>}
              </li>
            )
          })}
        </ul>
      </div>

      {error && Object.keys(error.errors).length === 0 && (
        <p role="alert" className="mt-3 rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error.message}</p>
      )}
      {error?.code === 'STOCK_INSUFFICIENT' && (
        <p role="alert" className="mt-3 rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">
          Stock changed since you opened this screen. Lower the marked quantities and try again.
        </p>
      )}

      <div className="mt-5 flex items-center justify-between">
        <span className="text-muted">Total</span>
        <span className="text-[30px] font-semibold tracking-tight tabular-nums">{money(cartTotal(cart))}</span>
      </div>
      {cart.length > 0 && <CustomerFields value={customer} onChange={setCustomer} />}
      {error?.errors.customer_phone && <p role="alert" className="mt-1 text-[13px] text-danger">{error.errors.customer_phone[0]}</p>}
      <button type="button" onClick={() => setConfirming(true)} disabled={busy || cart.length === 0}
        className="mt-3 flex h-14 w-full items-center justify-center gap-2 rounded-full bg-inverse text-[17px] font-medium text-white transition active:scale-[0.99] disabled:opacity-50">
        {busy ? 'Saving…' : 'Complete Sale'}
      </button>
      <button type="button" onClick={() => { onClose?.(); navigate('/credit-sales/new') }} disabled={busy || cart.length === 0}
        className="mt-2 flex h-12 w-full items-center justify-center rounded-full bg-cream-deep text-[15px] font-medium disabled:opacity-50">
        Sell on credit — customer pays in parts
      </button>

      <QuantitySheet product={editing} initial={editing ? (lines[editing.id]?.qty ?? 0) : 0} onClose={() => setEditing(null)}
        onSave={(pieces) => { if (editing) setQty(editing.id, pieces); setEditing(null) }} />

      <ConfirmSheet open={confirming} title="Create this sale?" confirmLabel="Yes, create sale" busy={busy}
        onCancel={() => setConfirming(false)} onConfirm={() => void complete()}>
        <ul className="divide-y divide-line">
          {cart.map((l) => (
            <li key={l.product.id} className="flex justify-between gap-3 py-2 text-[15px]">
              <span className="min-w-0 truncate">{l.product.units_per_box > 1 ? boxLabel(l.qty, l.product.units_per_box) : `${l.qty} ×`} {l.product.name}</span>
              <span className="shrink-0 tabular-nums">{money(cartTotal([l]))}</span>
            </li>
          ))}
        </ul>
        {(customer.name.trim() || customer.phone.trim()) && (
          <p className="mt-2 rounded-2xl bg-cream-deep px-3 py-2 text-[14px]">Customer: <b>{customer.name.trim() || 'No name'}</b>{customer.phone.trim() && ` · ${customer.phone.trim()}`}</p>
        )}
        <div className="mt-2 flex items-baseline justify-between border-t border-ink pt-2">
          <span className="font-medium">Customer paid</span>
          <span className="text-[22px] font-semibold tabular-nums">{money(cartTotal(cart))}</span>
        </div>
      </ConfirmSheet>
    </>
  )
}
