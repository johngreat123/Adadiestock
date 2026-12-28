import { useAuthStore } from '../../store/useAuthStore'
import { Plus, Search } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { ProductThumb } from '../../components/ProductThumb'
import { TopBar } from '../../components/TopBar'
import { ChipButton, EmptyState, ErrorCard, Skeleton, StockPill } from '../../components/ui'
import { useApi, useDebounced } from '../../hooks/useApi'
import { money } from '../../lib/format'
import { shop } from '../../services/shop'

/** Products list for managing the catalogue (active / archived). */
export default function Products() {
  const canManage = useAuthStore((st) => st.can('products.manage'))
  const navigate = useNavigate()
  const [q, setQ] = useState('')
  const [status, setStatus] = useState<'active' | 'archived'>('active')
  const search = useDebounced(q)
  const { data, error, loading, reload } = useApi(() => shop.products({ q: search, status, per_page: 100 }), [search, status])

  return (
    <>
      <TopBar title="Products" refresh />
      <div className="px-5 pb-28">
        <label className="flex h-12 items-center gap-3 rounded-full bg-cream-deep px-4 focus-within:bg-white focus-within:ring-2 focus-within:ring-ink">
          <Search className="size-5 text-muted" strokeWidth={1.75} aria-hidden />
          <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search products…" aria-label="Search products"
            className="h-full flex-1 bg-transparent text-base outline-none" />
        </label>
        <div className="mt-3 flex gap-2">
          <ChipButton active={status === 'active'} onClick={() => setStatus('active')}>Active</ChipButton>
          <ChipButton active={status === 'archived'} onClick={() => setStatus('archived')}>Archived</ChipButton>
        </div>

        <div className="mt-4">
          {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
          {loading && !data && <Skeleton className="h-64" />}
          {data && data.items.length === 0 && <EmptyState emoji="🧴" title={status === 'archived' ? 'No archived products' : 'No products found'} />}
          {data && data.items.length > 0 && (
            <ul className="divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
              {data.items.map((p) => (
                <li key={p.id}>
                  <Link to={`/products/${p.id}`} className="flex items-center gap-3 px-4 py-3">
                    <ProductThumb product={p} size="sm" />
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-medium">{p.name}{p.size ? <span className="font-normal text-ink-soft"> · {p.size}</span> : null}</span>
                      <span className="text-[13px] text-muted">{money(p.selling_price)} · {p.sku}</span>
                    </span>
                    <StockPill status={p.stock_status} qty={p.stock_on_hand} />
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>
      {canManage && <button type="button" onClick={() => navigate('/products/new')} aria-label="Add product"
        className="float-above-nav fixed bottom-[100px] right-[max(20px,calc(50vw_-_var(--app-w)/2_+_20px))] z-20 grid size-14 place-items-center rounded-full bg-sun shadow-soft">
        <Plus className="size-6" strokeWidth={2} />
      </button>}
    </>
  )
}
