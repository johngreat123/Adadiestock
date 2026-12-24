import { CalendarDays, ChevronDown } from 'lucide-react'
import { useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { HighDemandCard, LastReceivedCard, SalesCard, StockStatusCard } from '../../components/DashboardCards'
import { InstallCard } from '../../components/InstallCard'
import { Logo } from '../../components/Logo'
import { RefreshButton } from '../../components/RefreshButton'
import { NotificationBell } from '../../components/Notifications'
import { EmptyState, ErrorCard, SectionHeader, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { shop } from '../../services/shop'
import { useAuthStore } from '../../store/useAuthStore'

const PERIODS = [
  { value: 'today', label: 'Today' },
  { value: 'week', label: 'This Week' },
  { value: 'month', label: 'This Month' },
] as const

type Period = (typeof PERIODS)[number]['value']

/** Home: greeting, filter chips, Sales card, Stock Status donut, last goods received, low stock, high demand. */
export default function Dashboard() {
  const user = useAuthStore((s) => s.user)
  const firstName = user?.name.split(' ')[0] ?? ''
  const [period, setPeriod] = useState<Period>('month')

  const { data, error, loading, reload } = useApi(() => shop.dashboard({ period }), [period])
  const periodLabel = PERIODS.find((p) => p.value === period)?.label ?? ''

  return (
    <div className="px-5">
      {/* Fixed header: stays put while the cards below scroll. */}
      <header className="safe-top sticky top-0 z-20 -mx-5 bg-cream/95 px-5 pb-4 backdrop-blur">
      <div className="flex h-12 items-center justify-between">
        <Logo className="size-9" />
        <div className="flex items-center gap-2">
          <NotificationBell />
          <RefreshButton />
          <Link to="/more" aria-label="Account" className="grid size-11 place-items-center rounded-full bg-tangerine text-base font-semibold text-white ring-2 ring-white">
            {firstName.charAt(0)}
          </Link>
        </div>
      </div>

      <p className="mt-2 text-[16px]">Hello, {firstName} 👋</p>
      <h1 className="mt-0.5 text-[32px] font-semibold leading-[1.04] tracking-[-0.03em]">
        ShopStock
        <br />
        Dashboard
      </h1>

      {/* Period filter (reference: "This Month ▾") */}
      <div className="mt-3 flex gap-2.5">
        <SelectChip icon={<CalendarDays className="size-[18px]" strokeWidth={1.75} />} label="Period"
          value={period} onChange={(v) => setPeriod(v as Period)}
          options={PERIODS.map((p) => ({ value: p.value, label: p.label }))} />
      </div>
      </header>

      <InstallCard />
      <div className="grid gap-3 sm:grid-cols-2">
        {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
        {loading && !data && (
          <>
            <Skeleton className="h-[190px]" />
            <Skeleton className="h-[190px]" />
          </>
        )}
        {data && (
          <>
            <SalesCard sales={data.sales} periodLabel={periodLabel} />
            <StockStatusCard stock={data.stock} />
            {data.last_receipt && <LastReceivedCard receipt={data.last_receipt} />}
            <Link to="/reports" className="flex h-14 items-center sm:col-span-2 justify-between rounded-full bg-inverse pl-6 pr-5 text-[16px] font-medium text-white">
              Reports & charts <span aria-hidden>→</span>
            </Link>
          </>
        )}
      </div>

      {data && data.high_demand.length > 0 && (
        <>
          <SectionHeader title="High demand" action={<Link to="/receive" className="rounded-full bg-card px-4 py-2 text-[13px] font-medium shadow-soft">Reorders</Link>} />
          <HighDemandCard item={data.high_demand[0]!} />
        </>
      )}

      {data && (
        <>
          <SectionHeader title="Low stock" action={<Link to="/items" className="rounded-full bg-card px-4 py-2 text-[13px] font-medium shadow-soft">View all</Link>} />
          {data.low_stock.length === 0 ? (
            <EmptyState emoji="✅" title="Nothing running low">Every product is above its reorder level.</EmptyState>
          ) : (
            <ul className="divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
              {data.low_stock.map((p) => (
                <li key={p.id}>
                  <Link to={`/products/${p.id}`} className="flex items-center gap-3 px-5 py-3.5">
                    <span className={`size-2.5 rounded-full ${p.stock_on_hand === 0 ? 'bg-danger' : 'bg-sun-deep'}`} aria-hidden />
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-medium">{p.name}</span>
                      <span className="text-[12.5px] text-muted">{p.size} · reorder at {p.reorder_level}</span>
                    </span>
                    <span className={`text-[15px] font-semibold tabular-nums ${p.stock_on_hand === 0 ? 'text-danger' : ''}`}>
                      {p.stock_on_hand === 0 ? 'Out' : p.stock_on_hand}
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </>
      )}
      <div className="h-6" />
    </div>
  )
}

/** Pill-shaped native select (reliable, accessible, great on phones). */
function SelectChip({ icon, label, value, onChange, options }: {
  icon: ReactNode; label: string; value: string; onChange: (v: string) => void; options: { value: string; label: string }[]
}) {
  const current = options.find((o) => o.value === value)?.label ?? ''
  return (
    <label className="relative flex h-12 min-w-0 flex-1 items-center gap-2 rounded-full bg-card px-4 shadow-soft">
      {icon}
      <span className="min-w-0 flex-1 truncate text-[14px] font-medium">{current}</span>
      <ChevronDown className="size-4 shrink-0" />
      <select aria-label={label} value={value} onChange={(e) => onChange(e.target.value)} className="absolute inset-0 cursor-pointer opacity-0">
        {options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
      </select>
    </label>
  )
}
