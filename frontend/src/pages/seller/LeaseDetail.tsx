import { CalendarClock, CheckCircle2, HandCoins, Phone } from 'lucide-react'
import { useState } from 'react'
import { useParams } from 'react-router-dom'
import { BottomSheet } from '../../components/BottomSheet'
import { MoneyInput } from '../../components/MoneyInput'
import { TopBar } from '../../components/TopBar'
import { ErrorCard, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { money, shortDate, time, todayIso } from '../../lib/format'
import { boxLabel, fromPesewas, toPesewas } from '../../lib/pricing'
import { ApiError } from '../../services/api'
import { leases, type Lease } from '../../services/shop'
import { useAuthStore } from '../../store/useAuthStore'

/** One lease: goods taken, payments so far, balance, next payment. */
export default function LeaseDetail() {
  const { id } = useParams()
  const can = useAuthStore((s) => s.can)
  const { data, error, loading, reload, setData } = useApi(() => leases.get(id!), [id])
  const [sheet, setSheet] = useState<'pay' | 'plan' | null>(null)

  if (error) return <><TopBar title="Credit sale" fallback="/credit-sales" /><div className="px-5"><ErrorCard message={error.message} onRetry={() => void reload()} /></div></>
  if (loading || !data) return <><TopBar title="Credit sale" fallback="/credit-sales" /><div className="px-5"><Skeleton className="h-96" /></div></>
  const l = data
  const pct = Math.round((Number(l.paid) / Math.max(0.01, Number(l.total))) * 100)
  const canPay = l.status === 'open' && can('sales.create')

  return (
    <div className="min-h-dvh pb-10">
      <TopBar title={l.number} fallback="/credit-sales" />
      <div className="flex flex-col gap-3 px-5">
        <section className={`rounded-(--radius-card) p-5 ${l.status === 'paid' ? 'bg-leaf text-leaf-ink' : 'bg-sun'}`}>
          <p className="text-[20px] font-semibold">{l.customer_name}</p>
          {l.customer_phone && <a href={`tel:${l.customer_phone}`} className="mt-0.5 inline-flex items-center gap-1 text-[14px] underline"><Phone className="size-4" /> {l.customer_phone}</a>}
          <div className="mt-4 grid grid-cols-3 gap-2 text-center">
            {[['Total', l.total], ['Paid', l.paid], ['Balance', l.balance]].map(([k, v]) => (
              <div key={k} className="rounded-2xl bg-card/70 px-2 py-2.5">
                <p className="text-[11.5px] text-ink-soft">{k}</p>
                <p className="text-[15px] font-semibold tabular-nums">{money(v)}</p>
              </div>
            ))}
          </div>
          <div className="mt-3 h-2.5 overflow-hidden rounded-full bg-card/70"><div className="h-full rounded-full bg-ink" style={{ width: `${pct}%` }} /></div>
          <p className="mt-1 text-[12.5px]">{l.status === 'paid' ? `Paid in full ${l.paid_at ? shortDate(l.paid_at) : ''}` : `${pct}% paid`}</p>
        </section>

        {l.status === 'open' && (
          <section className="rounded-(--radius-card) bg-card p-4 shadow-soft">
            <p className="flex items-center gap-2 font-semibold"><CalendarClock className="size-5" /> Next payment</p>
            <p className={`mt-1 text-[14.5px] ${l.due === 'overdue' ? 'font-semibold text-danger' : ''}`}>
              {l.next_due_date ? `${l.due === 'overdue' ? 'Overdue: ' : l.due === 'today' ? 'Today: ' : ''}${shortDate(l.next_due_date)} · ${money(l.next_due_amount)}` : 'Not planned yet'}
            </p>
            {canPay && (
              <div className="mt-3 grid grid-cols-2 gap-2">
                <button type="button" onClick={() => setSheet('pay')} className="flex h-12 items-center justify-center gap-1.5 rounded-full bg-inverse font-medium text-white"><HandCoins className="size-4" /> Collect payment</button>
                <button type="button" onClick={() => setSheet('plan')} className="h-12 rounded-full bg-cream-deep font-medium">{l.next_due_date ? 'Change date' : 'Plan payment'}</button>
              </div>
            )}
          </section>
        )}

        <section className="rounded-(--radius-card) bg-card p-4 shadow-soft">
          <p className="font-semibold">Goods taken · {shortDate(l.leased_at)}</p>
          <ul className="mt-1 divide-y divide-line">
            {l.items.map((i) => (
              <li key={i.id} className="flex justify-between gap-3 py-2 text-[14.5px]">
                <span className="min-w-0 truncate">{boxLabel(i.qty, i.units_per_box)} · {i.name}</span>
                <span className="shrink-0 tabular-nums">{money(i.line_total)}</span>
              </li>
            ))}
          </ul>
          {l.note && <p className="mt-2 rounded-2xl bg-cream px-3 py-2 text-[13.5px]">{l.note}</p>}
        </section>

        <section className="rounded-(--radius-card) bg-card p-4 shadow-soft">
          <p className="font-semibold">Payments</p>
          {l.payments.length === 0 && <p className="mt-1 text-[14px] text-muted">Nothing paid yet.</p>}
          <ol className="mt-2 flex flex-col gap-2">
            {l.payments.map((p) => (
              <li key={p.id} className="flex items-start gap-3">
                <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-leaf-ink" />
                <span className="flex-1 text-[14px]">
                  <span className="flex justify-between font-medium"><span>{money(p.amount)}</span><span className="text-muted">{shortDate(p.paid_at)} {time(p.paid_at)}</span></span>
                  <span className="block text-[12.5px] text-muted">Balance after: {money(p.balance_after)}{p.received_by ? ` · ${p.received_by}` : ''}{p.note ? ` · ${p.note}` : ''}</span>
                </span>
              </li>
            ))}
          </ol>
        </section>
      </div>

      <PaySheet open={sheet === 'pay'} lease={l} onClose={() => setSheet(null)} onSaved={(n) => { setData(n); setSheet(null) }} />
      <PlanSheet open={sheet === 'plan'} lease={l} onClose={() => setSheet(null)} onSaved={(n) => { setData(n); setSheet(null) }} />
    </div>
  )
}

function PaySheet({ open, lease, onClose, onSaved }: { open: boolean; lease: Lease; onClose: () => void; onSaved: (l: Lease) => void }) {
  const [amount, setAmount] = useState('')
  const [note, setNote] = useState('')
  const [date, setDate] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)
  const after = fromPesewas(Math.max(0, toPesewas(lease.balance) - toPesewas(amount || '0')))

  async function save() {
    setBusy(true); setError(null)
    try {
      onSaved(await leases.pay(lease.id, { amount, note: note.trim() || undefined, next_due_date: date || undefined }))
      setAmount(''); setNote(''); setDate('')
    } catch (e) { setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Not saved. Check your connection.')) } finally { setBusy(false) }
  }

  return (
    <BottomSheet open={open} onClose={onClose} title="Collect payment">
      <div className="flex flex-col gap-3">
        <MoneyInput label={`Amount received (balance ${money(lease.balance)})`} value={amount} onChange={setAmount} max={lease.balance}
          error={error?.errors.amount?.[0]} />
        <p className="flex justify-between rounded-2xl bg-sun px-4 py-3 text-[15px]">
          <span>Paid so far → after this</span>
          <b className="tabular-nums">{money(lease.paid)} → {money(fromPesewas(toPesewas(lease.paid) + toPesewas(amount || '0')))}</b>
        </p>
        <p className="flex justify-between px-1 text-[15px]"><span>Balance left</span><b className="tabular-nums">{money(after)}</b></p>
        {toPesewas(after) > 0 && toPesewas(amount || '0') > 0 && (
          <label className="block">
            <span className="mb-1 ml-1 block text-[13px] font-medium text-muted">When will they pay the rest? (optional)</span>
            <input type="date" min={todayIso()} value={date} onChange={(e) => setDate(e.target.value)} className="h-12 w-full rounded-full bg-cream-deep px-4 outline-none" />
          </label>
        )}
        <input value={note} onChange={(e) => setNote(e.target.value)} maxLength={255} placeholder="Note (optional)" aria-label="Note" className="h-12 rounded-full bg-cream-deep px-4 outline-none" />
        {error && Object.keys(error.errors).length === 0 && <p className="text-[14px] text-danger">{error.message}</p>}
        <button type="button" onClick={() => void save()} disabled={busy || toPesewas(amount || '0') <= 0}
          className="h-14 rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-50">
          {busy ? 'Saving…' : toPesewas(after) === 0 && toPesewas(amount || '0') > 0 ? 'Save — paid in full' : 'Save payment'}
        </button>
      </div>
    </BottomSheet>
  )
}

function PlanSheet({ open, lease, onClose, onSaved }: { open: boolean; lease: Lease; onClose: () => void; onSaved: (l: Lease) => void }) {
  const [date, setDate] = useState(lease.next_due_date ?? '')
  const [amount, setAmount] = useState(lease.next_due_amount ?? '')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)

  async function save(clear = false) {
    setBusy(true); setError(null)
    try { onSaved(await leases.schedule(lease.id, clear ? { next_due_date: null } : { next_due_date: date, next_due_amount: amount || null })) } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Not saved. Check your connection.'))
    } finally { setBusy(false) }
  }

  return (
    <BottomSheet open={open} onClose={onClose} title="Plan the next payment">
      <div className="flex flex-col gap-3">
        <p className="text-[14px] text-ink-soft">The day the customer asked to pay, for example next week.</p>
        <input type="date" min={todayIso()} value={date} onChange={(e) => setDate(e.target.value)} aria-label="Payment date" className="h-12 rounded-full bg-cream-deep px-4 outline-none" />
        {error?.errors.next_due_date && <p className="text-[13px] text-danger">{error.errors.next_due_date[0]}</p>}
        <MoneyInput label="Amount expected" value={amount} onChange={setAmount} max={lease.balance} hint="Empty = the whole balance." error={error?.errors.next_due_amount?.[0]} />
        {error && Object.keys(error.errors).length === 0 && <p className="text-[14px] text-danger">{error.message}</p>}
        <button type="button" onClick={() => void save()} disabled={busy || !date} className="h-14 rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-50">Save plan</button>
        {lease.next_due_date && <button type="button" onClick={() => void save(true)} disabled={busy} className="h-11 text-[14px] font-medium text-ink-soft underline">Remove the planned date</button>}
      </div>
    </BottomSheet>
  )
}
