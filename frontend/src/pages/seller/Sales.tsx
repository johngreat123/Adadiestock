import { ChevronLeft, ChevronRight } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { FixedHead } from '../../components/FixedHead'
import { TopBar } from '../../components/TopBar'
import { EmptyState, ErrorCard, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { longDate, money, time, todayIso } from '../../lib/format'
import { shop } from '../../services/shop'

function shiftDay(iso: string, days: number): string {
  const d = new Date(`${iso}T12:00:00`)
  d.setDate(d.getDate() + days)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

/** Daily sales list with the day's totals → sale detail. */
export default function Sales() {
  const [day, setDay] = useState(todayIso())
  const { data, error, loading, reload } = useApi(() => shop.sales(day), [day])
  const isToday = day === todayIso()

  return (
    <>
      <FixedHead>
      <TopBar title="Sales" refresh back={false} />
      <div className="px-5">
        <div className="flex items-center justify-between rounded-full bg-card p-1.5 shadow-soft">
          <button type="button" aria-label="Previous day" onClick={() => setDay(shiftDay(day, -1))} className="grid size-11 place-items-center rounded-full bg-cream-deep">
            <ChevronLeft className="size-5" />
          </button>
          <span className="font-medium">{isToday ? 'Today' : longDate(day)}</span>
          <button type="button" aria-label="Next day" disabled={isToday} onClick={() => setDay(shiftDay(day, 1))} className="grid size-11 place-items-center rounded-full bg-cream-deep disabled:opacity-40">
            <ChevronRight className="size-5" />
          </button>
        </div>

        <section className="mt-3 rounded-(--radius-card) bg-sun p-4" aria-label="Day totals">
          <p className="text-[13px] text-ink-soft">Total sales</p>
          <p className="mt-1 text-[36px] font-semibold leading-none tracking-tight tabular-nums">{money(data?.meta.total ?? '0')}</p>
          <p className="mt-2 text-[14px] text-ink-soft">{data?.meta.count ?? 0} {data?.meta.count === 1 ? 'sale' : 'sales'} · all paid</p>
        </section>
      </div>
      </FixedHead>

      <div className="px-5">
        <div className="mt-1">
          {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
          {loading && !data && <Skeleton className="h-48" />}
          {data && data.items.length === 0 && <EmptyState emoji="🧾" title="No sales on this day" />}
          {data && data.items.length > 0 && (
            <ul className="divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
              {data.items.map((s) => (
                <li key={s.id}>
                  <Link to={`/sales/${s.id}`} className="flex items-center gap-3 px-5 py-3.5">
                    <span className="w-12 text-[13px] text-muted tabular-nums">{time(s.sold_at)}</span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-medium">
                        {s.items?.map((i) => i.name).slice(0, 2).join(', ')}{(s.items?.length ?? 0) > 2 ? ` +${(s.items?.length ?? 0) - 2}` : ''}
                      </span>
                      <span className="text-[12.5px] text-muted">{s.number}{s.customer_name || s.customer_phone ? ` · ${s.customer_name ?? s.customer_phone}` : ''} · Paid </span>
                    </span>
                    <span className="font-semibold tabular-nums">{money(s.total)}</span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </div>
        <div className="h-6" />
      </div>
    </>
  )
}
