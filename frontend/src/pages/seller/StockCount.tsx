import { ArrowRight, Loader2 } from 'lucide-react'
import { useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { TopBar } from '../../components/TopBar'
import { ChipButton, ErrorCard, QtyStepper, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { ApiError } from '../../services/api'
import { admin, shop } from '../../services/shop'

/**
 * Stock count: walk the shelves, enter what you actually have. Only the
 * products whose count differs become corrections (with the reason logged).
 */
export default function StockCount() {
  const navigate = useNavigate()
  const categories = useApi(() => shop.categories(true), [])
  const [categoryId, setCategoryId] = useState<number | null>(null)
  const products = useApi(() => shop.products({ category_id: categoryId, per_page: 100 }), [categoryId])
  const [counts, setCounts] = useState<Record<number, number>>({})
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const changed = useMemo(() => (products.data?.items ?? []).filter((p) => counts[p.id] !== undefined && counts[p.id] !== p.stock_on_hand), [products.data, counts])

  async function submit() {
    setBusy(true)
    setError(null)
    try {
      await admin.stockCount(changed.map((p) => ({ product_id: p.id, counted: counts[p.id]! })), 'shelf count')
      navigate('/adjustments', { replace: true })
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Something went wrong.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <TopBar title="Stock count" />
      <div className="px-5 pb-36">
        <p className="mb-3 text-[14px] text-muted">Enter what is on the shelf. Leave the rest as they are.</p>
        <div className="-mx-5 flex gap-2 overflow-x-auto px-5 pb-1 [scrollbar-width:none]">
          <ChipButton active={categoryId === null} onClick={() => setCategoryId(null)}>All</ChipButton>
          {categories.data?.map((c) => <ChipButton key={c.id} active={categoryId === c.id} onClick={() => setCategoryId(c.id)}>{c.icon} {c.name.split(' & ')[0]}</ChipButton>)}
        </div>
        <div className="mt-4">
          {products.error && <ErrorCard message={products.error.message} onRetry={() => void products.reload()} />}
          {products.loading && !products.data && <Skeleton className="h-64" />}
          <ul className="flex flex-col gap-2">
            {products.data?.items.map((p) => {
              const value = counts[p.id] ?? p.stock_on_hand
              const diff = value - p.stock_on_hand
              return (
                <li key={p.id} className={`flex items-center gap-3 rounded-[20px] p-3 pl-4 shadow-soft ${diff !== 0 ? 'bg-sun' : 'bg-card'}`}>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-medium">{p.name}{'size' in p && p.size ? <span className="font-normal text-ink-soft"> · {String(p.size)}</span> : null}</span>
                    <span className="text-[12.5px] text-muted">
                      System {p.stock_on_hand}{diff !== 0 && <span className={`ml-1 font-semibold ${diff < 0 ? 'text-danger' : 'text-leaf-ink'}`}>({diff > 0 ? '+' : ''}{diff})</span>}
                    </span>
                  </span>
                  <QtyStepper label={`${p.name} counted`} value={value} min={0} onChange={(v) => setCounts((c) => ({ ...c, [p.id]: v }))} />
                </li>
              )
            })}
          </ul>
        </div>
      </div>
      <div className="safe-bottom fixed inset-x-0 bottom-0 z-30 mx-auto max-w-(--app-w) rounded-t-[28px] bg-card px-5 pt-4 shadow-[0_-10px_30px_rgb(28_28_28/0.08)]">
        {error && <p role="alert" className="mb-3 rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error}</p>}
        <p className="mb-3 text-center text-[14px] text-muted">{changed.length === 0 ? 'No differences yet' : `${changed.length} product${changed.length > 1 ? 's' : ''} will be corrected`}</p>
        <button type="button" disabled={busy || changed.length === 0} onClick={() => void submit()}
          className="flex h-14 w-full items-center justify-between rounded-full bg-inverse pl-8 pr-6 text-[17px] font-medium text-white disabled:opacity-50">
          <span className="flex-1 text-center">{busy ? 'Saving…' : 'Save count'}</span>
          {busy ? <Loader2 className="size-5 animate-spin" /> : <ArrowRight className="size-5" />}
        </button>
      </div>
    </>
  )
}
