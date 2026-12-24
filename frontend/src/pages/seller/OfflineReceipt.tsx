import { useLiveQuery } from 'dexie-react-hooks'
import { CloudOff, MessageCircle } from 'lucide-react'
import { Link, useParams } from 'react-router-dom'
import { useShopName } from '../../hooks/useShopName'
import { longDate, money, time } from '../../lib/format'
import { db } from '../../store/dexieDB'

/** Receipt for a sale saved offline. Its receipt number is issued when it syncs. */
export default function OfflineReceipt() {
  const key = useParams().key ?? ''
  const pending = useLiveQuery(() => db.pendingSales.get(key), [key])
  const conflict = useLiveQuery(() => db.conflicts.get(key), [key])
  const sale = pending ?? conflict
  const synced = pending === undefined && conflict === undefined
  const shopName = useShopName()

  const text = sale ? `${shopName} receipt\n${longDate(sale.created_at)} ${time(sale.created_at)}\n\n${sale.summary.map((i) => `${i.qty} x ${i.name} — ${money(i.line_total)}`).join('\n')}\n\nTotal: ${money(sale.total)}\nThank you!` : ''

  return (
    <div className="safe-top px-5 pb-10">
      <div className="flex flex-col items-center pt-6 text-center">
        <span className={`grid size-16 place-items-center rounded-full ${synced ? 'bg-leaf text-leaf-ink' : 'bg-inverse text-white'}`}><CloudOff className="size-8" strokeWidth={1.75} /></span>
        <h1 className="mt-4 text-[26px] font-semibold tracking-tight">{synced ? 'Sale sent' : 'Saved on this phone'}</h1>
        <p className="max-w-[280px] text-[14px] text-muted">
          {synced ? 'This sale has synced. Find it under Sales.' : conflict ? 'The shop could not record this sale. Check it under Sync & conflicts.' : 'No connection. It will be sent automatically when you are back online.'}
        </p>
      </div>

      {sale && (
        <article className="mt-6 rounded-(--radius-card) bg-card p-5 shadow-soft">
          <p className="text-[13px] text-muted">{longDate(sale.created_at)} {time(sale.created_at)} · receipt number after sync</p>
          <ul className="mt-3 divide-y divide-dashed divide-line">
            {sale.summary.map((i) => (
              <li key={i.name} className="flex justify-between py-2.5"><span>{i.qty} × {i.name}</span><span className="tabular-nums">{money(i.line_total)}</span></li>
            ))}
          </ul>
          <div className="mt-3 flex items-baseline justify-between border-t border-ink pt-3">
            <span className="font-semibold">Total</span><span className="text-[24px] font-semibold tabular-nums">{money(sale.total)}</span>
          </div>
        </article>
      )}

      {sale && (
        <a href={`https://wa.me/?text=${encodeURIComponent(text)}`} target="_blank" rel="noreferrer"
          className="mt-4 flex h-14 items-center justify-center gap-2 rounded-full bg-card font-medium shadow-soft"><MessageCircle className="size-5" /> Share on WhatsApp</a>
      )}
      <Link to="/items" className="mt-3 flex h-14 items-center justify-center rounded-full bg-inverse text-[17px] font-medium text-white">New sale</Link>
      {conflict && <Link to="/sync" className="mt-2 flex h-12 items-center justify-center font-medium text-danger">Open Sync & conflicts</Link>}
    </div>
  )
}
