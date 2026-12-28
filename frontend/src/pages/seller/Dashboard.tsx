import { UserRound } from 'lucide-react'
import { Link } from 'react-router-dom'
import { HighDemandCard, LastReceivedCard, SalesCard, StockStatusCard } from '../../components/DashboardCards'
import { InstallCard } from '../../components/InstallCard'
import { GetStartedCard } from '../../components/GetStartedCard'
import { LocationAsk } from '../../components/LocationAsk'
import { Logo } from '../../components/Logo'
import { RefreshButton } from '../../components/RefreshButton'
import { NotificationBell } from '../../components/Notifications'
import { EmptyState, ErrorCard, SectionHeader, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { shop } from '../../services/shop'
import { useAuthStore } from '../../store/useAuthStore'

/** Home always shows this month (today's figures are on the Sales card). */
const PERIOD = 'month'
const PERIOD_LABEL = 'This Month'

/** Home: greeting, filter chips, Sales card, Stock Status donut, last goods received, low stock, high demand. */
export default function Dashboard() {
  const user = useAuthStore((s) => s.user)
  const firstName = user?.name.split(' ')[0] ?? 'there'
  const { data, error, loading, reload } = useApi(() => shop.dashboard({ period: PERIOD }), [])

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
            {user ? firstName.charAt(0) : <UserRound className="size-5" aria-hidden />}
          </Link>
        </div>
      </div>

      <p className="mt-2 text-[16px]">Hello, {firstName} 👋</p>
      <h1 className="mt-0.5 text-[32px] font-semibold leading-[1.04] tracking-[-0.03em]">
        ShopStock
        <br />
        Dashboard
      </h1>

      </header>

      <InstallCard />
      {data && <GetStartedCard products={data.stock.products} />}
      {data && data.stock.products > 0 && <LocationAsk />}
      <div className="grid gap-3 sm:grid-cols-2 wide:grid-cols-3">
        {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
        {loading && !data && (
          <>
            <Skeleton className="h-[190px]" />
            <Skeleton className="h-[190px]" />
          </>
        )}
        {data && (
          <>
            <SalesCard sales={data.sales} periodLabel={PERIOD_LABEL} />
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
