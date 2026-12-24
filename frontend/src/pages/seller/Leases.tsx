import { CalendarClock, HandCoins, Plus, Search } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { FixedHead } from '../../components/FixedHead'
import { TopBar } from '../../components/TopBar'
import { ChipButton, EmptyState, ErrorCard, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { money, shortDate } from '../../lib/format'
import { leases, type LeaseSummary } from '../../services/shop'
import { useAuthStore } from '../../store/useAuthStore'

/** Leases: who took goods and still owes, who is due, who has paid in full. */
export default function Leases() {
  const [status, setStatus] = useState<'open' | 'paid'>('open')
  const canSell = useAuthStore((s) => s.can('sales.create'))
  const [q, setQ] = useState('')
  const { data, error, loading, reload } = useApi(() => leases.list(status, q.trim()), [status, q])

  return (
    <>
      <FixedHead>
        <TopBar title="Credit sales" fallback="/more" refresh />
        <div className="px-5">
          {data && (
            <div className="grid grid-cols-3 gap-2 rounded-(--radius-card) bg-inverse p-4 text-white">
              <div><p className="text-[11.5px] text-white/60">Still owed</p><p className="text-[18px] font-semibold tabular-nums">{money(data.totals.owed)}</p></div>
              <div><p className="text-[11.5px] text-white/60">Open credit</p><p className="text-[18px] font-semibold">{data.totals.open}</p></div>
              <div><p className="text-[11.5px] text-white/60">Due now</p><p className={`text-[18px] font-semibold ${data.totals.due_now ? 'text-sun' : ''}`}>{data.totals.due_now}</p></div>
            </div>
          )}
          <label className="mt-3 flex h-12 items-center gap-2 rounded-full bg-card px-4 shadow-soft">
            <Search className="size-4 text-muted" />
            <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Customer, phone or number" aria-label="Search credit sales" className="min-w-0 flex-1 bg-transparent outline-none" />
          </label>
          <div className="mt-2 flex gap-2">
            <ChipButton active={status === 'open'} onClick={() => setStatus('open')}>Still paying</ChipButton>
            <ChipButton active={status === 'paid'} onClick={() => setStatus('paid')}>Paid in full</ChipButton>
          </div>
        </div>
      </FixedHead>
      <div className="px-5 pb-28">
        {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
        {loading && !data && <Skeleton className="h-60" />}
        {data && data.leases.length === 0 && (
          <EmptyState emoji="🤝" title={status === 'open' ? 'No open credit sales' : 'None paid yet'}>
            A credit sale is for a customer or company that takes goods now and pays in parts. Tick items on Items, tap Create Sale, then “Sell on credit”.
          </EmptyState>
        )}
        <ul className="flex flex-col gap-2.5">
          {data?.leases.map((l) => <LeaseRow key={l.id} lease={l} />)}
        </ul>
      </div>
      {canSell && <Link to="/credit-sales/new" aria-label="New credit sale"
        className="float-above-nav fixed bottom-28 right-5 z-30 flex h-14 items-center gap-2 rounded-full bg-sun px-5 font-semibold shadow-soft">
        <Plus className="size-5" /> New credit sale
      </Link>}
    </>
  )
}

function LeaseRow({ lease: l }: { lease: LeaseSummary }) {
  const pct = Math.round((Number(l.paid) / Math.max(0.01, Number(l.total))) * 100)
  return (
    <li>
      <Link to={`/credit-sales/${l.id}`} className="tap block rounded-(--radius-card) bg-card p-4 shadow-soft">
        <div className="flex items-start justify-between gap-3">
          <span className="min-w-0">
            <span className="block truncate font-semibold">{l.customer_name}</span>
            <span className="text-[12.5px] text-muted">{l.number} · {shortDate(l.leased_at)} · {l.items_count} product{l.items_count === 1 ? '' : 's'}</span>
          </span>
          {l.status === 'paid'
            ? <span className="shrink-0 rounded-full bg-leaf px-2.5 py-1 text-[12px] font-semibold text-leaf-ink">Paid</span>
            : <span className="shrink-0 text-right"><span className="block text-[11px] text-muted">Balance</span><span className="font-semibold tabular-nums">{money(l.balance)}</span></span>}
        </div>
        <div className="mt-3 h-2 overflow-hidden rounded-full bg-cream-deep"><div className="h-full rounded-full bg-leaf-ink" style={{ width: `${pct}%` }} /></div>
        <p className="mt-1.5 flex justify-between text-[12.5px] text-muted">
          <span><HandCoins className="mr-1 inline size-3.5" />Paid {money(l.paid)} of {money(l.total)}</span><span>{pct}%</span>
        </p>
        {l.next_due_date && l.status === 'open' && (
          <p className={`mt-2 flex items-center gap-1.5 rounded-2xl px-3 py-2 text-[13px] font-medium ${l.due === 'overdue' ? 'bg-danger-soft text-danger' : l.due === 'today' ? 'bg-sun' : 'bg-cream'}`}>
            <CalendarClock className="size-4" />
            {l.due === 'overdue' ? 'Overdue since' : l.due === 'today' ? 'Due today' : 'Next payment'} {l.due !== 'today' && shortDate(l.next_due_date)} · {money(l.next_due_amount)}
          </p>
        )}
      </Link>
    </li>
  )
}
