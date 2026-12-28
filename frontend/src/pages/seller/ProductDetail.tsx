import { Archive, ArchiveRestore, Pencil, Plus, Trash2 } from 'lucide-react'
import { ask } from '../../components/AskDialog'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { ProductThumb } from '../../components/ProductThumb'
import { TopBar } from '../../components/TopBar'
import { ErrorCard, Skeleton, StockPill } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { money, shortDate } from '../../lib/format'
import { ApiError } from '../../services/api'
import { shop } from '../../services/shop'
import { useAuthStore } from '../../store/useAuthStore'

/** Product detail: photo, prices, stock, price history, archive / delete. */
export default function ProductDetail() {
  const id = Number(useParams().id)
  const navigate = useNavigate()
  const canManage = useAuthStore((s) => s.can('products.manage'))
  const canSeeCost = useAuthStore((s) => s.can('cost.view'))
  const { data: p, error, reload } = useApi(() => shop.product(id), [id])
  const history = useApi(() => (canSeeCost ? shop.priceHistory(id) : Promise.resolve([])), [id, canSeeCost])
  const [actionError, setActionError] = useState<string | null>(null)

  async function act(fn: () => Promise<unknown>, after?: () => void) {
    setActionError(null)
    try {
      await fn()
      after ? after() : await reload()
    } catch (e) {
      setActionError(e instanceof ApiError ? e.message : 'Something went wrong.')
    }
  }

  return (
    <>
      <TopBar title="Product" refresh menu={canManage && p ? (
        <Link to={`/products/${id}/edit`} aria-label="Edit product" className="grid size-11 place-items-center rounded-full bg-card shadow-soft"><Pencil className="size-5" /></Link>
      ) : undefined} />
      <div className="px-5 pb-10">
        {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
        {!p && !error && <Skeleton className="h-96" />}
        {p && (
          <>
            <div className="rounded-(--radius-card) bg-card p-4 shadow-soft"><ProductThumb product={p} size="lg" /></div>
            <p className="mt-4 text-[13px] text-muted">{p.category?.icon} {p.category?.name}</p>
            <h1 className="mt-1 text-[28px] font-semibold leading-tight tracking-tight">{p.name}</h1>
            <p className="text-muted">{[p.brand, p.size].filter(Boolean).join(' · ')}</p>
            {p.is_archived && <p className="mt-2 inline-flex rounded-full bg-inverse px-3 py-1 text-[12px] font-medium text-white">Archived</p>}

            <div className="mt-4 grid grid-cols-2 gap-3">
              <div className="rounded-(--radius-card) bg-sun p-4">
                <p className="text-[12px] text-ink-soft">Selling price</p>
                <p className="text-[24px] font-semibold tabular-nums">{money(p.selling_price)}</p>
              </div>
              <div className="rounded-(--radius-card) bg-card p-4 shadow-soft">
                <p className="text-[12px] text-muted">In stock</p>
                <p className="text-[24px] font-semibold tabular-nums">{p.stock_on_hand}</p>
                <StockPill status={p.stock_status} qty={p.stock_on_hand} />
              </div>
            </div>
            {canSeeCost && p.cost_price && (
              <div className="mt-3 flex justify-between rounded-(--radius-card) bg-inverse p-4 text-white">
                <span><span className="block text-[12px] text-white/60">Cost (only you)</span>{money(p.cost_price)}</span>
                <span className="text-right"><span className="block text-[12px] text-white/60">Margin per unit</span>{money(p.margin ?? '0')}</span>
              </div>
            )}

            <dl className="mt-4 divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card text-[15px] shadow-soft">
              {[['SKU', p.sku], ['Barcode', p.barcode ?? '—'], ['Unit', p.unit], ['Reorder at', String(p.reorder_level)]].map(([k, v]) => (
                <div key={k} className="flex justify-between px-5 py-3"><dt className="text-muted">{k}</dt><dd className="font-medium">{v}</dd></div>
              ))}
            </dl>

            {canSeeCost && (history.data?.length ?? 0) > 0 && (
              <>
                <h2 className="mb-2 mt-6 text-[20px] font-semibold">Price history</h2>
                <ul className="divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
                  {history.data!.map((h) => (
                    <li key={h.id} className="flex items-center justify-between px-5 py-3 text-[14px]">
                      <span>
                        <span className="block font-medium">{h.field === 'selling_price' ? 'Piece price' : h.field === 'box_price' ? 'Box price' : 'Buying price'}: {money(h.old_price)} → {money(h.new_price)}</span>
                        <span className="text-[12.5px] text-muted">{h.changed_by}</span>
                      </span>
                      <span className="text-muted">{shortDate(h.created_at)}</span>
                    </li>
                  ))}
                </ul>
              </>
            )}

            {actionError && <p role="alert" className="mt-4 rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{actionError}</p>}

            {canManage && (
              <div className="mt-6 flex flex-col gap-2">
                {!p.is_archived && (
                  <Link to={`/products/new?size_of=${id}`} className="flex h-14 items-center justify-center gap-2 rounded-full bg-sun font-medium">
                    <Plus className="size-5" /> Add another size{p.size ? ` (now ${p.size})` : ''}
                  </Link>
                )}
                {p.is_archived ? (
                  <button type="button" onClick={() => void act(() => shop.restoreProduct(id))} className="flex h-14 items-center justify-center gap-2 rounded-full bg-card font-medium shadow-soft">
                    <ArchiveRestore className="size-5" /> Restore product
                  </button>
                ) : (
                  <button type="button" onClick={() => void ask.confirm({ title: 'Archive this product?', body: 'It is hidden from sale, but its history is kept. You can bring it back later.', confirmLabel: 'Yes, archive' }).then((yes) => { if (yes) void act(() => shop.archiveProduct(id)) })}
                    className="flex h-14 items-center justify-center gap-2 rounded-full bg-card font-medium shadow-soft">
                    <Archive className="size-5" /> Archive product
                  </button>
                )}
                <button type="button" onClick={() => void ask.confirm({ title: 'Delete this product?', body: 'It is deleted for ever. This only works if it has never been sold or received.', confirmLabel: 'Yes, delete', tone: 'danger' }).then((yes) => { if (yes) void act(() => shop.deleteProduct(id), () => navigate('/products', { replace: true })) })}
                  className="flex h-12 items-center justify-center gap-2 rounded-full text-[14px] font-medium text-danger">
                  <Trash2 className="size-4" /> Delete
                </button>
              </div>
            )}
          </>
        )}
      </div>
    </>
  )
}
