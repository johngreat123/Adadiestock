import { CircleCheck, MessageCircle, Send, Share2 } from 'lucide-react'
import type { ReactNode } from 'react'
import { Link, useParams } from 'react-router-dom'
import { Logo } from '../../components/Logo'
import { ErrorCard, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { useShopName } from '../../hooks/useShopName'
import { longDate, money, time } from '../../lib/format'
import { boxLabel } from '../../lib/pricing'
import { shareText } from '../../lib/share'
import { shop, type Sale } from '../../services/shop'

/** Receipt after a sale: print (browser / thermal via print dialog) or share on WhatsApp / SMS. */
export default function Receipt() {
  const id = Number(useParams().id)
  const { data: sale, error, reload } = useApi(() => shop.sale(id), [id])
  const shopName = useShopName()

  return (
    <div className="safe-top px-5 pb-10">
      <div className="flex flex-col items-center pt-6 text-center print:hidden">
        <span className="grid size-16 place-items-center rounded-full bg-leaf text-leaf-ink">
          <CircleCheck className="size-8" strokeWidth={1.75} />
        </span>
        <h1 className="mt-4 text-[28px] font-semibold tracking-tight">Sale complete</h1>
        {sale && <p className="text-muted">{sale.number}</p>}
      </div>

      {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
      {!sale && !error && <Skeleton className="mt-6 h-72" />}

      {sale && (
        <>
          <article id="receipt" className="mt-6 rounded-(--radius-card) bg-card p-5 shadow-soft print:shadow-none">
            <div className="flex items-center gap-2">
              <Logo className="size-6" />
              <span className="font-semibold">{shopName}</span>
            </div>
            <p className="mt-2 text-[13px] text-muted">{sale.number} · {longDate(sale.sold_at)} {time(sale.sold_at)}</p>
            <ul className="mt-4 divide-y divide-dashed divide-line">
              {sale.items?.map((i) => (
                <li key={i.id} className="flex justify-between gap-3 py-2.5 text-[15px]">
                  <span>{(i.units_per_box ?? 1) > 1 ? boxLabel(i.qty, i.units_per_box ?? 1) : `${i.qty} ×`} {i.name}{i.size ? ` (${i.size})` : ''}</span>
                  <span className="tabular-nums">{money(i.line_total)}</span>
                </li>
              ))}
            </ul>
            <div className="mt-3 flex items-baseline justify-between border-t border-ink pt-3">
              <span className="font-semibold">Total</span>
              <span className="text-[24px] font-semibold tabular-nums">{money(sale.total)}</span>
            </div>
            <p className="mt-1 text-[13px] text-muted">Paid · thank you</p>
            <p className="mt-4 text-center text-[13px] text-muted">Thank you for shopping with us!</p>
          </article>

          <div className="mt-5 grid grid-cols-3 gap-2 print:hidden">
            <ActionButton onClick={() => void shareText(receiptText(sale, shopName), `Receipt ${sale.number}`)} icon={<Send className="size-5" strokeWidth={1.75} />} label="Send" />
            <ActionLink href={`https://wa.me/?text=${encodeURIComponent(receiptText(sale, shopName))}`} icon={<MessageCircle className="size-5" strokeWidth={1.75} />} label="WhatsApp" />
            <ActionLink href={`sms:?&body=${encodeURIComponent(receiptText(sale, shopName))}`} icon={<Share2 className="size-5" strokeWidth={1.75} />} label="SMS" />
          </div>
          <Link to="/items" className="mt-4 flex h-14 items-center justify-center rounded-full bg-inverse text-[17px] font-medium text-white print:hidden">
            New sale
          </Link>
        </>
      )}
    </div>
  )
}

function receiptText(sale: Sale, shopName: string): string {
  const lines = sale.items?.map((i) => `${(i.units_per_box ?? 1) > 1 ? boxLabel(i.qty, i.units_per_box ?? 1) : `${i.qty} x`} ${i.name} — ${money(i.line_total)}`).join('\n') ?? ''
  return `${shopName} receipt ${sale.number}\n${longDate(sale.sold_at)} ${time(sale.sold_at)}\n\n${lines}\n\nTotal: ${money(sale.total)} (paid)\nThank you!`
}

function ActionButton({ onClick, icon, label }: { onClick: () => void; icon: ReactNode; label: string }) {
  return (
    <button type="button" onClick={onClick} className="flex h-16 flex-col items-center justify-center gap-1 rounded-[20px] bg-card text-[13px] font-medium shadow-soft">
      {icon}{label}
    </button>
  )
}

function ActionLink({ href, icon, label }: { href: string; icon: ReactNode; label: string }) {
  return (
    <a href={href} target="_blank" rel="noreferrer" className="flex h-16 flex-col items-center justify-center gap-1 rounded-[20px] bg-card text-[13px] font-medium shadow-soft">
      {icon}{label}
    </a>
  )
}
