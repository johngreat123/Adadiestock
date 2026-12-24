import { HandCoins, Phone, Search, ShoppingBag } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { FixedHead } from '../../components/FixedHead'
import { TopBar } from '../../components/TopBar'
import { EmptyState, ErrorCard, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { money, shortDate } from '../../lib/format'
import { boxLabel } from '../../lib/pricing'
import { customers, type Customer } from '../../services/shop'

const initial = (c: { name: string | null; phone: string | null }) => (c.name ?? c.phone ?? '?').trim().charAt(0).toUpperCase()

/** Everyone who bought with a name or phone: what they bought, paid and still owe. */
export default function Customers() {
  const [q, setQ] = useState('')
  const [search, setSearch] = useState('')
  useEffect(() => { const t = setTimeout(() => setSearch(q.trim()), 250); return () => clearTimeout(t) }, [q])
  const { data, error, loading, reload } = useApi(() => customers.list(search), [search])
  const list = data?.data ?? []
  const owed = String(data?.meta.owed ?? '0.00')

  return (
    <>
      <FixedHead>
        <TopBar title="Customers" fallback="/more" refresh />
        <div className="px-5">
          {data && (
            <div className="grid grid-cols-2 gap-2 rounded-(--radius-card) bg-inverse p-4 text-white">
              <div><p className="text-[11.5px] text-white/60">Customers</p><p className="text-[18px] font-semibold tabular-nums">{Number(data.meta.count ?? list.length)}</p></div>
              <div><p className="text-[11.5px] text-white/60">Still owed (credit)</p><p className={`text-[18px] font-semibold tabular-nums ${Number(owed) > 0 ? 'text-sun' : ''}`}>{money(owed)}</p></div>
            </div>
          )}
          <label className="mt-3 flex h-12 items-center gap-2 rounded-full bg-card px-4 shadow-soft">
            <Search className="size-4 text-muted" />
            <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Name or phone" aria-label="Search customers" className="min-w-0 flex-1 bg-transparent outline-none" />
          </label>
        </div>
      </FixedHead>
      <div className="px-5 pb-28">
        {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
        {loading && !data && <Skeleton className="h-60" />}
        {data && list.length === 0 && (
          <EmptyState emoji="🧑‍🤝‍🧑" title={search ? 'No customer found' : 'No customers yet'}>
            When you make a sale, tap “Add customer” and type a name or phone. Credit sales add their customer here too.
          </EmptyState>
        )}
        <ul className="flex flex-col gap-2.5">
          {list.map((c) => <CustomerRow key={c.key} c={c} />)}
        </ul>
      </div>
    </>
  )
}

function CustomerRow({ c }: { c: Customer }) {
  return (
    <li>
      <Link to={`/customers/view?key=${encodeURIComponent(c.key)}`} className="tap flex items-center gap-3 rounded-(--radius-card) bg-card p-4 shadow-soft">
        <span className="grid size-11 shrink-0 place-items-center rounded-full bg-tangerine text-[17px] font-semibold text-white">{initial(c)}</span>
        <span className="min-w-0 flex-1">
          <span className="block truncate font-semibold">{c.name ?? 'No name'}</span>
          <span className="block text-[12.5px] text-muted">
            {c.phone ?? 'No phone'} · {c.sales_count + c.credit_count} purchase{c.sales_count + c.credit_count === 1 ? '' : 's'}{c.last_at ? ` · last ${shortDate(c.last_at)}` : ''}
          </span>
        </span>
        <span className="shrink-0 text-right">
          <span className="block font-semibold tabular-nums">{money((Number(c.sales_total) + Number(c.credit_total)).toFixed(2))}</span>
          {Number(c.owed) > 0 && <span className="block text-[12px] font-medium text-danger">owes {money(c.owed)}</span>}
        </span>
      </Link>
    </li>
  )
}

/** One customer: every sale and credit sale, totals and what is still owed. */
export function CustomerView() {
  const [params] = useSearchParams()
  const key = params.get('key') ?? ''
  const { data: c, error, loading, reload } = useApi(() => customers.history(key), [key])

  return (
    <>
      <TopBar title={c?.name ?? 'Customer'} fallback="/customers" refresh />
      <div className="flex flex-col gap-3 px-5 pb-28">
        {error && <ErrorCard message={error.status === 404 ? 'This customer has no sales.' : error.message} onRetry={() => void reload()} />}
        {loading && !c && <Skeleton className="h-60" />}
        {c && (
          <>
            <section className="rounded-(--radius-card) bg-inverse p-4 text-white">
              <div className="flex items-center gap-3">
                <span className="grid size-12 place-items-center rounded-full bg-tangerine text-[19px] font-semibold">{initial(c)}</span>
                <span className="min-w-0">
                  <span className="block truncate text-[18px] font-semibold">{c.name ?? 'No name'}</span>
                  {c.phone ? <a href={`tel:${c.phone}`} className="flex items-center gap-1 text-[14px] text-sun"><Phone className="size-3.5" /> {c.phone}</a>
                    : <span className="text-[13px] text-white/60">No phone</span>}
                </span>
              </div>
              <div className="mt-4 grid grid-cols-3 gap-2">
                <div><p className="text-[11.5px] text-white/60">Bought (paid)</p><p className="font-semibold tabular-nums">{money(c.sales_total)}</p></div>
                <div><p className="text-[11.5px] text-white/60">On credit</p><p className="font-semibold tabular-nums">{money(c.credit_total)}</p></div>
                <div><p className="text-[11.5px] text-white/60">Still owes</p><p className={`font-semibold tabular-nums ${Number(c.owed) > 0 ? 'text-sun' : ''}`}>{money(c.owed)}</p></div>
              </div>
            </section>

            {c.credit.length > 0 && (
              <section>
                <h2 className="mb-2 flex items-center gap-2 text-[15px] font-semibold"><HandCoins className="size-4" /> Credit sales</h2>
                <ul className="flex flex-col gap-2">
                  {c.credit.map((l) => (
                    <li key={l.id}>
                      <Link to={`/credit-sales/${l.id}`} className="tap flex items-center justify-between gap-3 rounded-[20px] bg-card p-3.5 shadow-soft">
                        <span className="min-w-0">
                          <span className="block font-medium">{l.number}</span>
                          <span className="text-[12.5px] text-muted">{shortDate(l.leased_at)} · paid {money(l.paid)} of {money(l.total)}{l.next_due_date && l.status === 'open' ? ` · next ${shortDate(l.next_due_date)}` : ''}</span>
                        </span>
                        {l.status === 'paid'
                          ? <span className="shrink-0 rounded-full bg-leaf px-2.5 py-1 text-[12px] font-semibold text-leaf-ink">Paid</span>
                          : <span className="shrink-0 font-semibold tabular-nums text-danger">{money(l.balance)}</span>}
                      </Link>
                    </li>
                  ))}
                </ul>
              </section>
            )}

            <section>
              <h2 className="mb-2 flex items-center gap-2 text-[15px] font-semibold"><ShoppingBag className="size-4" /> Sales ({c.sales.length})</h2>
              {c.sales.length === 0 && <p className="rounded-[20px] bg-card p-4 text-[14px] text-muted">No paid sales with this customer yet.</p>}
              <ul className="flex flex-col gap-2">
                {c.sales.map((s) => (
                  <li key={s.id}>
                    <Link to={`/sales/${s.id}`} className="tap block rounded-[20px] bg-card p-3.5 shadow-soft">
                      <span className="flex items-center justify-between gap-3">
                        <span className="font-medium">{s.number}</span>
                        <span className="font-semibold tabular-nums">{money(s.total)}</span>
                      </span>
                      <span className="mt-0.5 block text-[12.5px] text-muted">
                        {shortDate(s.sold_at)} · {s.items.map((i) => `${i.units_per_box > 1 ? boxLabel(i.qty, i.units_per_box) : `${i.qty} ×`} ${i.name ?? ''}`).join(', ') || 'All returned'}
                      </span>
                    </Link>
                  </li>
                ))}
              </ul>
            </section>
          </>
        )}
      </div>
    </>
  )
}
