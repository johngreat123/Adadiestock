import { Building2, Phone } from 'lucide-react'
import { phoneHint, typePhone } from '../../lib/phone'
import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { ConfirmSheet } from '../../components/ConfirmSheet'
import { Field } from '../../components/Field'
import { MoneyInput } from '../../components/MoneyInput'
import { TopBar } from '../../components/TopBar'
import { EmptyState } from '../../components/ui'
import { money, todayIso } from '../../lib/format'
import { boxLabel, fromPesewas, toPesewas } from '../../lib/pricing'
import { ApiError } from '../../services/api'
import { leases } from '../../services/shop'
import { cartTotal, useCartStore } from '../../store/useCartStore'

/**
 * New lease from the items ticked on Items: who takes them, what they pay
 * now, and when they will pay the rest. The goods leave stock at once.
 */
export default function LeaseNew() {
  const navigate = useNavigate()
  const lines = useCartStore((s) => s.lines)
  const clear = useCartStore((s) => s.clear)
  const cart = Object.values(lines)
  const total = cartTotal(cart)
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [deposit, setDeposit] = useState('')
  const [dueDate, setDueDate] = useState('')
  const [dueAmount, setDueAmount] = useState('')
  const [note, setNote] = useState('')
  const [confirming, setConfirming] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)

  const balance = fromPesewas(Math.max(0, toPesewas(total) - toPesewas(deposit || '0')))
  const err = (k: string) => error?.errors[k]?.[0]

  async function save() {
    setConfirming(false); setBusy(true); setError(null)
    try {
      const lease = await leases.create({
        customer_name: name.trim(), customer_phone: phone.trim() || undefined, note: note.trim() || undefined,
        items: cart.map((l) => ({ product_id: l.product.id, qty: l.qty })),
        deposit: deposit || '0', next_due_date: dueDate || undefined, next_due_amount: dueDate && dueAmount ? dueAmount : undefined,
      })
      clear()
      navigate(`/credit-sales/${lease.id}`, { replace: true })
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Could not save. Check your connection.'))
    } finally { setBusy(false) }
  }

  if (cart.length === 0) {
    return (
      <>
        <TopBar title="New credit sale" fallback="/credit-sales" />
        <div className="px-5">
          <EmptyState emoji="🛒" title="Pick the goods first" action={<Link to="/items" className="mt-2 inline-flex h-12 items-center rounded-full bg-inverse px-6 font-medium text-white">Go to Items</Link>}>
            Tick what the customer takes on Items, tap Create Sale, then “Sell on credit”.
          </EmptyState>
        </div>
      </>
    )
  }

  return (
    <div className="min-h-dvh pb-10">
      <TopBar title="New credit sale" fallback="/credit-sales" />
      <div className="flex flex-col gap-4 px-5">
        <section className="rounded-(--radius-card) bg-card p-4 shadow-soft">
          <p className="text-[13px] font-medium text-muted">Goods taken now</p>
          <ul className="mt-1 divide-y divide-line">
            {cart.map((l) => (
              <li key={l.product.id} className="flex justify-between gap-3 py-2 text-[14.5px]">
                <span className="min-w-0 truncate">{boxLabel(l.qty, l.product.units_per_box)} · {l.product.name}</span>
                <span className="shrink-0 tabular-nums">{money(cartTotal([l]))}</span>
              </li>
            ))}
          </ul>
          <p className="mt-2 flex justify-between border-t border-ink pt-2 font-semibold"><span>Total</span><span className="tabular-nums">{money(total)}</span></p>
          {err('items') && <p className="mt-1 text-[13px] text-danger">{err('items')}</p>}
        </section>

        <Field label="Customer or company" icon={Building2} value={name} onChange={(e) => setName(e.target.value)} placeholder="Accra Mall" error={err('customer_name')} />
        <Field label="Phone (optional)" icon={Phone} type="tel" value={phone} onChange={(e) => setPhone(typePhone(e.target.value))} inputMode="tel" placeholder="024 123 4567" error={err('customer_phone') ?? phoneHint(phone) ?? undefined} />

        <MoneyInput label="Paid now (first payment)" value={deposit} onChange={setDeposit} max={total} error={err('deposit')}
          hint="Leave empty if nothing is paid today." />
        <div className="rounded-(--radius-card) bg-sun p-4">
          <p className="flex justify-between text-[15px]"><span>Balance to pay later</span><b className="tabular-nums">{money(balance)}</b></p>
        </div>

        {toPesewas(balance) > 0 && (
          <section className="rounded-(--radius-card) bg-card p-4 shadow-soft">
            <p className="font-semibold">Next payment (optional)</p>
            <p className="text-[12.5px] text-muted">When the customer says they will pay. You can change it later.</p>
            <input type="date" min={todayIso()} value={dueDate} onChange={(e) => setDueDate(e.target.value)} aria-label="Next payment date"
              className="mt-3 h-12 w-full rounded-full bg-cream-deep px-4 outline-none" />
            {err('next_due_date') && <p className="mt-1 text-[13px] text-danger">{err('next_due_date')}</p>}
            {dueDate && <div className="mt-3"><MoneyInput label="Amount expected" value={dueAmount} onChange={setDueAmount} max={balance} hint="Empty = the whole balance." error={err('next_due_amount')} /></div>}
          </section>
        )}

        <textarea value={note} onChange={(e) => setNote(e.target.value)} rows={2} maxLength={500} placeholder="Note (optional)" aria-label="Note"
          className="rounded-[20px] bg-cream-deep p-4 outline-none focus:bg-card focus:ring-2 focus:ring-ink" />

        {error && Object.keys(error.errors).length === 0 && <p role="alert" className="rounded-2xl bg-danger-soft px-4 py-3 text-[14px] text-danger">{error.message}</p>}
        {error?.code === 'STOCK_INSUFFICIENT' && <p role="alert" className="rounded-2xl bg-danger-soft px-4 py-3 text-[14px] text-danger">Stock changed. Go back to Items and lower the quantities.</p>}

        <button type="button" onClick={() => setConfirming(true)} disabled={busy || name.trim().length < 2}
          className="flex h-14 items-center justify-center rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-50">
          {busy ? 'Saving…' : 'Create credit sale'}
        </button>
      </div>

      <ConfirmSheet open={confirming} title="Create this credit sale?" confirmLabel="Yes, create credit sale" busy={busy}
        onCancel={() => setConfirming(false)} onConfirm={() => void save()}>
        <p className="font-semibold">{name.trim()}</p>
        <ul className="mt-2 text-[14.5px]">
          <li className="flex justify-between"><span>Goods</span><span className="tabular-nums">{money(total)}</span></li>
          <li className="flex justify-between"><span>Paid now</span><span className="tabular-nums">{money(deposit || '0')}</span></li>
          <li className="flex justify-between border-t border-ink pt-1 font-semibold"><span>Balance</span><span className="tabular-nums">{money(balance)}</span></li>
        </ul>
        <p className="mt-2 text-[13px] text-muted">The goods leave your stock now.</p>
      </ConfirmSheet>
    </div>
  )
}
