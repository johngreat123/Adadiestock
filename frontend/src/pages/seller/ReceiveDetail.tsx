import { useParams } from 'react-router-dom'
import { TopBar } from '../../components/TopBar'
import { ErrorCard, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { longDate } from '../../lib/format'
import { shop } from '../../services/shop'

/** One goods receipt: who sent it, when, and received / damaged / in stock per product. */
export default function ReceiveDetail() {
  const id = Number(useParams().id)
  const { data: r, error, reload } = useApi(() => shop.receipt(id), [id])

  return (
    <>
      <TopBar title={r?.reference ?? 'Stock added'} refresh />
      <div className="px-5 pb-8">
        {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
        {!r && !error && <Skeleton className="h-64" />}
        {r && (
          <>
            <div className="rounded-(--radius-card) bg-sun p-5">
              <p className="text-[13px] text-ink-soft">{longDate(r.received_on)}</p>
              <p className="mt-1 text-[22px] font-semibold leading-tight">Stock added</p>
              {r.notes && <p className="text-[13px] text-ink-soft">{r.notes}</p>}
              <div className="mt-4 grid grid-cols-3 gap-2 text-center">
                <Figure value={r.totals?.quantity ?? 0} label="Received" />
                <Figure value={r.totals?.damaged ?? 0} label="Damaged" danger={(r.totals?.damaged ?? 0) > 0} />
                <Figure value={r.totals?.good ?? 0} label="Into stock" />
              </div>
            </div>

            <ul className="mt-4 divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
              {r.items?.map((i) => (
                <li key={i.id} className="flex items-center gap-3 px-5 py-3.5">
                  <div className="min-w-0 flex-1">
                    <p className="truncate font-medium">{i.product_name}</p>
                    <p className="text-[13px] text-muted">
                      {i.product_size ? `${i.product_size} · ` : ''}{i.quantity} received{i.damaged > 0 ? ` · ` : ''}
                      {i.damaged > 0 && <span className="text-danger">{i.damaged} damaged</span>}
                    </p>
                  </div>
                  <span className="rounded-full bg-leaf px-3 py-1 text-[13px] font-semibold text-leaf-ink tabular-nums">+{i.good}</span>
                </li>
              ))}
            </ul>

            <p className="mt-4 text-center text-[13px] text-muted">Recorded by {r.received_by}. To correct a mistake, use a stock adjustment.</p>
          </>
        )}
      </div>
    </>
  )
}

function Figure({ value, label, danger = false }: { value: number; label: string; danger?: boolean }) {
  return (
    <div className="rounded-[18px] bg-card/60 py-3">
      <p className={`text-[24px] font-semibold leading-none tabular-nums ${danger ? 'text-danger' : ''}`}>{value}</p>
      <p className="mt-1 text-[12px] text-ink-soft">{label}</p>
    </div>
  )
}
