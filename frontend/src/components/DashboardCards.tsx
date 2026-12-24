import { ArrowRight, ArrowUpRight, CircleCheck, Flame, PackageCheck, PackageX, ShoppingCart, TrendingDown, TrendingUp, TriangleAlert } from 'lucide-react'
import { useAuthStore } from '../store/useAuthStore'
import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { compact, money, relativeDays, shortDate } from '../lib/format'
import type { Dashboard } from '../services/shop'

/**
 * Cards from the reference Dashboard, filled with real shop figures.
 */

/** Counts a number up from 0 when it first shows (skipped for reduced motion). */
function useCountUp(target: number, ms = 900): number {
  const [v, setV] = useState(target)
  const from = useRef(0)
  useEffect(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { setV(target); return }
    const start = performance.now()
    const a = from.current
    let raf = 0
    const tick = (t: number) => {
      const k = Math.min(1, (t - start) / ms)
      const e = 1 - Math.pow(1 - k, 3)
      setV(a + (target - a) * e)
      if (k < 1) raf = requestAnimationFrame(tick)
      else from.current = target
    }
    raf = requestAnimationFrame(tick)
    return () => cancelAnimationFrame(raf)
  }, [target, ms])
  return v
}

const whole = (n: number) => Math.round(n).toLocaleString('en-GB')

/**
 * Sales, kept short: today's takings counting up and the change against
 * yesterday on the left; the last 7 days as bars on the right (they grow in
 * one after another; tap a bar to read that day); one line of month figures.
 */
export function SalesCard({ sales, periodLabel }: { sales: Dashboard['sales']; periodLabel: string }) {
  const days = sales.last_7_days
  const values = days.map((d) => Number(d.total))
  const [picked, setPicked] = useState<number | null>(null)
  const today = Number(sales.today_total)
  const yesterday = values.length > 1 ? values[values.length - 2]! : 0
  const change = yesterday > 0 ? Math.round(((today - yesterday) / yesterday) * 100) : null
  const shown = picked === null ? today : values[picked] ?? 0
  const counted = useCountUp(shown)
  const max = Math.max(1, ...values)
  const active = picked ?? values.length - 1
  const best = values.indexOf(Math.max(...values))
  const weekTotal = values.reduce((a, b) => a + b, 0)

  return (
    <section className="relative overflow-hidden rounded-(--radius-card) bg-sun bg-[radial-gradient(120%_90%_at_0%_0%,rgb(255_255_255/0.6),transparent_55%)] p-4" aria-label="Sales">
      <span aria-hidden className="animate-blob-slow pointer-events-none absolute -right-8 -top-10 size-36 rounded-full bg-sun-deep/70 blur-2xl" />

      <div className="relative flex items-center justify-between">
        <div className="flex items-center gap-2">
          <span className="relative flex size-2.5" aria-hidden>
            <span className="absolute inline-flex size-full animate-ping rounded-full bg-ink/40" />
            <span className="relative inline-flex size-2.5 rounded-full bg-ink" />
          </span>
          <h2 className="text-[15px] font-semibold">Sales</h2>
          <span className="text-[12px] text-ink/55">· last 7 days GHS {compact(String(weekTotal))}</span>
        </div>
        <Link to="/sales" aria-label="Open sales" className="tap grid size-9 place-items-center rounded-full bg-card/60 backdrop-blur transition active:scale-95">
          <ArrowUpRight className="size-[17px]" />
        </Link>
      </div>

      <div className="relative mt-3 grid grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] items-end gap-3">
        {/* Today (or the tapped day) */}
        <div className="min-w-0 pb-5">
          <p className="truncate text-[12px] font-medium text-ink-soft">{picked === null ? 'Today' : `${days[picked]!.label} · ${shortDate(days[picked]!.date)}`}</p>
          <p className="truncate text-[30px] font-semibold leading-[1.05] tracking-tight tabular-nums" aria-live="polite">
            <span className="mr-0.5 align-top text-[13px] font-medium leading-[2]">GHS</span>{whole(counted)}
          </p>
          {picked === null && change !== null && today > 0 ? (
            <span className={`animate-pop mt-1.5 inline-flex items-center gap-0.5 rounded-full px-2 py-0.5 text-[11.5px] font-semibold ${change >= 0 ? 'bg-ink text-sun' : 'bg-card/75 text-danger'}`} title="Compared with yesterday">
              {change >= 0 ? <TrendingUp className="size-3.5" /> : <TrendingDown className="size-3.5" />}{change >= 0 ? '+' : ''}{change}% <span className="font-medium opacity-70">vs yesterday</span>
            </span>
          ) : (
            <span className="mt-1.5 inline-block text-[11.5px] text-ink/55">{picked === null ? 'No sales yesterday' : 'Tap again for today'}</span>
          )}
        </div>

        {/* 7 days as bars */}
        <div data-tour-look role="img" aria-label={`Last 7 days: ${days.map((d) => `${d.label} ${money(d.total)}`).join(', ')}`}>
          <div className="flex h-[80px] items-end gap-[5px]">
            {days.map((d, k) => {
              const v = values[k]!
              const h = v > 0 ? Math.max(8, (v / max) * 100) : 4
              const on = active === k
              return (
                <button key={d.date} type="button" onClick={() => setPicked(picked === k ? null : k)} aria-pressed={on}
                  aria-label={`${d.label}: ${money(d.total)}`}
                  className="group relative flex h-full min-w-0 flex-1 items-end">
                  {on && v > 0 && (
                    <span className="animate-pop absolute inset-x-[-8px] z-10 text-center text-[9.5px] font-semibold tabular-nums"
                      style={{ bottom: `calc(${h}% + 3px)` }}>{compact(d.total)}</span>
                  )}
                  <span
                    className={`bar-grow block w-full rounded-t-[6px] rounded-b-[3px] transition-colors duration-300 ${on ? 'bg-ink' : k === best ? 'bg-ink/40' : 'bg-ink/20'}`}
                    style={{ height: `${h}%`, animationDelay: `${k * 70}ms` }}
                  />
                </button>
              )
            })}
          </div>
          <div className="mt-1 flex gap-[5px]">
            {days.map((d, k) => (
              <span key={d.date} className={`flex-1 text-center text-[10.5px] font-medium ${active === k ? 'text-ink' : 'text-ink/45'}`}>{d.label.charAt(0)}</span>
            ))}
          </div>
        </div>
      </div>

      {/* One line of month figures */}
      <dl className="relative mt-3 flex items-stretch divide-x divide-ink/10 rounded-[16px] bg-card/50 py-2 ring-1 ring-white/60 backdrop-blur-sm">
        <Figure label="Sales today" value={String(sales.today_count)} />
        <Figure label={periodLabel} value={`GHS ${compact(sales.period_total)}`} />
        <Figure label={sales.period_returned > 0 ? `${sales.period_returned} returned` : 'Items sold'} value={whole(sales.period_units)} />
      </dl>
    </section>
  )
}

function Figure({ label, value }: { label: string; value: string }) {
  return (
    <div className="min-w-0 flex-1 px-3 text-center">
      <dd className="truncate text-[15px] font-semibold leading-tight tabular-nums">{value}</dd>
      <dt className="truncate text-[11px] text-ink-soft">{label}</dt>
    </div>
  )
}

/**
 * Stock: total pieces counting up, a health ring (share of products that
 * are in stock), one stacked bar of in / low / out, and tappable rows.
 */
export function StockStatusCard({ stock }: { stock: Dashboard['stock'] }) {
  const products = Math.max(0, stock.in_stock + stock.low_stock + stock.out_of_stock)
  const parts = [
    { key: 'in', label: 'In stock', value: stock.in_stock, bar: 'bg-ink', icon: <CircleCheck className="size-4" /> },
    { key: 'low', label: 'Running low', value: stock.low_stock, bar: 'bg-sun', icon: <TriangleAlert className="size-4" /> },
    { key: 'out', label: 'Out of stock', value: stock.out_of_stock, bar: 'bg-card', icon: <PackageX className="size-4" /> },
  ]
  const health = products ? Math.round((stock.in_stock / products) * 100) : 0
  const units = useCountUp(stock.total_units)
  const R = 26
  const C = 2 * Math.PI * R
  const [grown, setGrown] = useState(false)
  useEffect(() => { const t = requestAnimationFrame(() => setGrown(true)); return () => cancelAnimationFrame(t) }, [])

  return (
    <section className="relative overflow-hidden rounded-(--radius-card) bg-tangerine bg-[radial-gradient(120%_90%_at_0%_0%,rgb(255_255_255/0.35),transparent_55%)] p-5" aria-label="Stock status">
      <span aria-hidden className="pointer-events-none absolute -bottom-16 -right-10 size-44 rounded-full bg-tangerine-deep/70 blur-2xl" />

      <div className="relative flex items-center justify-between">
        <h2 className="text-[15px] font-semibold">Stock status</h2>
        <Link to="/receive" aria-label="Open stock" className="tap grid size-10 place-items-center rounded-full bg-card/35 backdrop-blur transition active:scale-95">
          <ArrowUpRight className="size-[18px]" />
        </Link>
      </div>

      <div className="relative mt-2 flex items-center justify-between gap-3">
        <div className="min-w-0">
          <p className="text-[12.5px] font-medium text-ink-soft">Pieces in stock</p>
          <p className="text-[34px] font-semibold leading-none tracking-tight tabular-nums">{whole(units)}</p>
          <p className="mt-1 text-[12.5px] text-ink-soft">{products} products{stock.damaged_units > 0 ? ` · ${stock.damaged_units} damaged` : ''}</p>
        </div>
        <div className="relative size-[72px] shrink-0" role="img" aria-label={`Stock health ${health}%: share of products in stock`}>
          <svg viewBox="0 0 64 64" className="size-full -rotate-90" aria-hidden>
            <circle cx="32" cy="32" r={R} fill="none" stroke="rgb(255 255 255 / 0.4)" strokeWidth="7" />
            <circle cx="32" cy="32" r={R} fill="none" stroke="#1C1C1C" strokeWidth="7" strokeLinecap="round"
              strokeDasharray={`${grown ? (health / 100) * C : 0} ${C}`} className="transition-[stroke-dasharray] duration-1000 ease-out" />
          </svg>
          <span className="absolute inset-0 flex flex-col items-center justify-center leading-none">
            <span className="text-[17px] font-semibold tabular-nums">{health}%</span>
            <span className="mt-0.5 text-[9.5px] font-medium uppercase tracking-wide text-ink-soft">health</span>
          </span>
        </div>
      </div>

      {/* One bar, three parts */}
      <div className="relative mt-4 flex h-3 gap-[3px] overflow-hidden rounded-full bg-card/30" aria-hidden>
        {parts.map((p) => p.value > 0 && (
          <span key={p.key} className={`${p.bar} h-full rounded-full transition-[flex-grow] duration-1000 ease-out`} style={{ flexGrow: grown ? p.value : 0.0001, flexBasis: 0 }} />
        ))}
      </div>

      <ul className="relative mt-3 grid grid-cols-3 gap-2">
        {parts.map((p) => (
          <li key={p.key}>
            <Link to="/items" className="block rounded-[18px] bg-card/35 px-3 py-2.5 ring-1 ring-white/50 backdrop-blur-sm transition active:scale-[0.97]">
              <span className="flex items-center gap-1.5 text-[11.5px] font-medium text-ink-soft">
                <span className={`size-2 rounded-full ${p.bar} ring-1 ring-ink/15`} aria-hidden />{p.label}
              </span>
              <span className="mt-0.5 flex items-baseline gap-1">
                <span className="text-[19px] font-semibold tabular-nums">{p.value}</span>
                <span className="text-[11px] text-ink-soft">{products ? Math.round((p.value / products) * 100) : 0}%</span>
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  )
}

/** Last stock added, in place of the reference's "Parcel Arriving". */
export function LastReceivedCard({ receipt }: { receipt: NonNullable<Dashboard['last_receipt']> }) {
  return (
    <Link to={`/receive/${receipt.id}`} className="flex items-center gap-4 rounded-(--radius-card) bg-card p-4 shadow-soft">
      <span className="grid size-12 shrink-0 place-items-center rounded-full bg-leaf text-leaf-ink">
        <PackageCheck className="size-6" strokeWidth={1.75} />
      </span>
      <div className="min-w-0 flex-1">
        <p className="text-[13px] text-muted">Last stock added · {relativeDays(receipt.days_ago)}</p>
        <p className="truncate font-semibold">{receipt.units} items added to stock</p>
        <p className="text-[12.5px] text-muted">
          {shortDate(receipt.received_on)} · {receipt.lines} products{receipt.damaged > 0 ? ` · ${receipt.damaged} damaged` : ''}
        </p>
      </div>
      <ArrowRight className="size-5 shrink-0 text-muted" />
    </Link>
  )
}

/** Dark card (reference: CeraVe "High demand"). */
export function HighDemandCard({ item }: { item: Dashboard['high_demand'][number] }) {
  const canReceive = useAuthStore((st) => st.can('goods.receive'))
  return (
    <section className="relative overflow-hidden rounded-[28px] bg-inverse p-5 text-white" aria-label={`High demand: ${item.name}`}>
      <div className="pointer-events-none absolute -right-8 -top-10 size-44 rounded-full bg-tangerine/20 blur-2xl" aria-hidden />
      <span className="inline-flex items-center gap-1.5 rounded-full bg-tangerine px-3 py-1.5 text-[12px] font-medium">
        <Flame className="size-3.5" strokeWidth={2.25} /> High demand
      </span>
      <h3 className="mt-3 text-[24px] font-semibold leading-tight tracking-tight">
        {item.brand && !item.name.startsWith(item.brand) ? `${item.brand} ` : ''}{item.name}
      </h3>
      <p className="mt-1 text-[14px] text-white/70">
        Sold {item.sold_30_days} in 30 days <span className="mx-1.5 text-white/30">|</span> In stock: {item.stock_on_hand}
      </p>
      <div className="mt-5 flex items-center justify-between">
        <Link to={`/products/${item.id}`} className="flex h-12 items-center gap-3 rounded-full border border-white/25 px-5 text-[15px] font-medium">
          View details <ArrowRight className="size-4" />
        </Link>
        {canReceive && <Link to="/receive/new" aria-label={`Receive more ${item.name}`} className="grid size-12 place-items-center rounded-[16px] bg-sun text-ink">
          <ShoppingCart className="size-5" strokeWidth={2} />
        </Link>}
      </div>
    </section>
  )
}

export { compact }
