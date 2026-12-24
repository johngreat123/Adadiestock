import { CategorySheet } from './Categories'
import { ArrowRight, FileSpreadsheet, FileText, Loader2, Mail, MessageCircle, Plus, Search, Send } from 'lucide-react'
import { openEmailSheet } from '../../components/EmailSheet'
import { BottomSheet } from '../../components/BottomSheet'
import { PdfSheet } from '../../components/PdfSheet'
import { useShopName } from '../../hooks/useShopName'
import { shareFile, shareText } from '../../lib/share'
import { useMemo, useState, type ReactNode } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { FixedHead } from '../../components/FixedHead'
import { TopBar } from '../../components/TopBar'
import { ChipButton, EmptyState, ErrorCard, SectionHeader, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { longDate, money, todayIso } from '../../lib/format'
import { boxLabel } from '../../lib/pricing'
import { reports, shop } from '../../services/shop'
import { useAuthStore } from '../../store/useAuthStore'
import { buildCsv, type CsvColumn } from '../../lib/csv'

/** Sum decimal strings exactly (via pesewas). */
function sumMoney(values: string[]): string {
  const p = values.reduce((t, v) => {
    const [w = '0', f = ''] = v.split('.')
    return t + Number(w) * 100 + Number((f + '00').slice(0, 2))
  }, 0)
  return `${Math.floor(p / 100)}.${String(p % 100).padStart(2, '0')}`
}

/**
 * Stock: everything in the shop/warehouse. Each product shows
 * quantity × price = subtotal, and the grand total is at the top and bottom.
 * Stock comes in with "Add stock"; every sale is deducted automatically.
 */
export default function Receive() {
  const navigate = useNavigate()
  const canAdd = useAuthStore((s) => s.can('goods.receive'))
  const stock = useApi(() => reports.stock(), [])
  const categories = useApi(() => shop.categories(true), [])
  const canCategories = useAuthStore((st) => st.can('categories.manage'))
  const [newCategory, setNewCategory] = useState(false)
  const history = useApi(() => shop.receipts({ per_page: 10 }), [])
  const [q, setQ] = useState('')
  const [category, setCategory] = useState<string | null>(null)
  const [sharing, setSharing] = useState(false)
  const [pdfOpen, setPdfOpen] = useState(false)
  const [busy, setBusy] = useState<string | null>(null)
  const [shareNote, setShareNote] = useState<string | null>(null)
  const shopName = useShopName()

  const rows = useMemo(() => (stock.data?.products ?? []).filter((p) =>
    (!q || p.name.toLowerCase().includes(q.toLowerCase()) || p.sku.toLowerCase().includes(q.toLowerCase()))
    && (!category || p.category === category)), [stock.data, q, category])
  const filtered = q !== '' || category !== null
  const shownUnits = rows.reduce((n, p) => n + p.stock_on_hand, 0)
  const shownValue = sumMoney(rows.map((p) => p.retail_value))
  const shownSoldUnits = rows.reduce((n, p) => n + p.sold_qty, 0)
  const shownSoldValue = sumMoney(rows.map((p) => p.sold_value))

  /** Short message: what is left and what was sold, product by product. */
  function summaryText(): string {
    const qty = (n: number, per: number) => (per > 1 ? `${boxLabel(n, per)} (${n} pcs)` : `${n} pcs`)
    const lines = rows.map((p) => `• ${p.name}${p.size ? ` ${p.size}` : ''}\n   Left: ${qty(p.stock_on_hand, p.units_per_box)} · Sold: ${qty(p.sold_qty, p.units_per_box)} (${money(p.sold_value)})`)
    return [
      `${shopName} — stock report`,
      longDate(todayIso()),
      '',
      ...lines,
      '',
      `TOTAL left: ${shownUnits} pcs · ${money(shownValue)}`,
      `TOTAL sold: ${shownSoldUnits} pcs · ${money(shownSoldValue)}`,
    ].join('\n')
  }

  async function send(kind: 'pdf' | 'csv' | 'text') {
    if (kind === 'pdf') {
      setSharing(false)
      setPdfOpen(true)
      return
    }
    setBusy(kind)
    setShareNote(null)
    try {
      const caption = `${shopName} stock report, ${longDate(todayIso())}`
      const result = kind === 'text' ? await shareText(summaryText(), caption) : await shareFile(csvFile(), caption)
      if (result === 'saved') setShareNote('This phone cannot share files from the browser, so the file was saved. Attach it from Downloads.')
      if (result === 'copied') setShareNote('Copied. Open WhatsApp and paste it in the chat.')
      if (result === 'shared') setSharing(false)
    } catch (e) {
      setShareNote(e instanceof Error ? e.message : 'Could not make the file.')
    } finally {
      setBusy(null)
    }
  }

  function csvFile(): File {
    type R = (typeof rows)[number]
    const columns: CsvColumn<R>[] = [
      { header: 'product', kind: 'text', value: (p) => p.name },
      { header: 'size', kind: 'text', value: (p) => p.size },
      { header: 'pieces_per_box', kind: 'count', value: (p) => p.units_per_box },
      { header: 'in_stock_pieces', kind: 'count', value: (p) => p.stock_on_hand },
      { header: 'in_stock_boxes', kind: 'count', value: (p) => (p.units_per_box > 1 ? p.boxes : 0) },
      { header: 'in_stock_loose', kind: 'count', value: (p) => (p.units_per_box > 1 ? p.loose : p.stock_on_hand) },
      { header: 'piece_price', kind: 'money', value: (p) => p.selling_price },
      { header: 'box_price', kind: 'money', value: (p) => p.box_price ?? '' },
      { header: 'stock_value', kind: 'money', value: (p) => p.retail_value },
      { header: 'sold_pieces', kind: 'count', value: (p) => p.sold_qty },
      { header: 'sold_boxes', kind: 'count', value: (p) => (p.units_per_box > 1 ? p.sold_boxes : 0) },
      { header: 'sold_loose', kind: 'count', value: (p) => (p.units_per_box > 1 ? p.sold_loose : p.sold_qty) },
      { header: 'sold_value', kind: 'money', value: (p) => p.sold_value },
    ]
    return new File([buildCsv(columns, rows)], `stock-${todayIso()}.csv`, { type: 'text/csv' })
  }

  return (
    <>
      {/* Fixed: title, totals, Add stock, search and categories; the list scrolls under them. */}
      <FixedHead>
      <TopBar title="Stock" refresh back={false} />
      <div className="px-5">
        {/* Grand total */}
        <section className="rounded-(--radius-card) bg-sun p-4" aria-label="Stock total">
          <p className="text-[13px] text-ink-soft">{filtered ? 'Shown products' : 'All stock'}</p>
          <p className="mt-1 text-[30px] font-semibold leading-none tracking-tight tabular-nums">{money(stock.data ? shownValue : '0')}</p>
          <p className="mt-2 text-[14px]">{shownUnits} pieces in stock · {rows.length} products</p>
          <p className="mt-0.5 text-[14px]">Sold so far: <b className="tabular-nums">{shownSoldUnits}</b> pieces · <b className="tabular-nums">{money(shownSoldValue)}</b></p>
          {stock.data?.totals.cost_value !== undefined && !filtered && (
            <p className="mt-1 text-[12.5px] text-ink-soft">Bought for {money(stock.data.totals.cost_value)} (only you see this)</p>
          )}
        </section>

        {canAdd && (
          <button type="button" onClick={() => navigate('/receive/new')}
            className="mt-3 flex h-12 w-full items-center justify-between rounded-full bg-inverse pl-2 pr-6 text-[16px] font-medium text-white">
            <span className="grid size-10 place-items-center rounded-full bg-sun text-ink"><Plus className="size-5" strokeWidth={2.25} /></span>
            Add stock
            <ArrowRight className="size-5" />
          </button>
        )}

        {/* Search + categories */}
        <div className="mt-3 flex gap-2">
          <label className="flex h-12 flex-1 items-center gap-3 rounded-full bg-cream-deep px-4 focus-within:bg-white focus-within:ring-2 focus-within:ring-ink">
            <Search className="size-5 text-muted" strokeWidth={1.75} aria-hidden />
            <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search stock…" aria-label="Search stock" className="h-full min-w-0 flex-1 bg-transparent text-base outline-none" />
          </label>
          <button type="button" onClick={() => { setShareNote(null); setSharing(true) }} disabled={!stock.data} aria-label="Send stock report"
            className="flex h-12 items-center gap-2 rounded-full bg-inverse px-4 text-[14px] font-medium text-white disabled:opacity-50">
            <Send className="size-4" /> Send
          </button>
        </div>
        <div className="-mx-5 mt-3 flex gap-2 overflow-x-auto px-5 pb-1 [scrollbar-width:none]">
          <ChipButton active={category === null} onClick={() => setCategory(null)}>All</ChipButton>
          {(categories.data ?? []).map((c) => (
            <ChipButton key={c.id} active={category === c.name} onClick={() => setCategory(c.name)}>{c.icon} {c.name.split(' & ')[0]}</ChipButton>
          ))}
          {canCategories && <ChipButton active={false} onClick={() => setNewCategory(true)}>+ Category</ChipButton>}
        </div>
      </div>
      </FixedHead>
      {newCategory && <CategorySheet category={null} onClose={() => setNewCategory(false)} onSaved={() => { setNewCategory(false); void categories.reload() }} />}

      <div className="px-5 pb-6">

        {/* Stock list: qty × price = subtotal */}
        <div className="mt-3">
          {stock.error && <ErrorCard message={stock.error.message} onRetry={() => void stock.reload()} />}
          {stock.loading && !stock.data && <Skeleton className="h-96" />}
          {stock.data && rows.length === 0 && <EmptyState emoji="📦" title="No products match" />}
          {rows.length > 0 && (
            <div className="grid gap-2.5 sm:grid-cols-2">
              {rows.map((p) => {
                const boxes = p.units_per_box > 1
                return (
                  <Link key={p.id} to={`/products/${p.id}`} className="block rounded-[22px] bg-card p-4 shadow-soft">
                    <div className="flex items-start justify-between gap-3">
                      <span className="min-w-0">
                        <span className="block truncate font-semibold">{p.name}</span>
                        <span className="text-[12.5px] text-muted">
                          {money(p.selling_price)}/piece{boxes ? ` · ${money(p.box_price ?? '0')}/box of ${p.units_per_box}` : ''}
                        </span>
                      </span>
                      <span className={`shrink-0 rounded-full px-2.5 py-1 text-[12px] font-semibold ${p.stock_on_hand === 0 ? 'bg-danger-soft text-danger' : p.stock_status === 'low_stock' ? 'bg-[#FDE9C8] text-[#8A5300]' : 'bg-leaf text-leaf-ink'}`}>
                        {p.stock_on_hand === 0 ? 'Out' : p.stock_status === 'low_stock' ? 'Low' : 'In stock'}
                      </span>
                    </div>
                    {(() => {
                      const q = (n: number) => (boxes ? boxLabel(n, p.units_per_box) : `${n} pcs`)
                      const received = p.received_qty ?? p.stock_on_hand + p.sold_qty + (p.leased_qty ?? 0)
                      const soldShare = received > 0 ? Math.min(100, Math.round(((p.sold_qty + (p.leased_qty ?? 0)) / received) * 100)) : 0
                      return (
                        <>
                          <div className="mt-3 grid grid-cols-3 gap-1.5 text-center">
                            <div className="rounded-[14px] bg-cream px-1.5 py-2.5">
                              <p className="text-[10.5px] font-medium uppercase tracking-[0.06em] text-muted">Received</p>
                              <p className="mt-0.5 text-[13.5px] font-semibold leading-tight tabular-nums">{q(received)}</p>
                            </div>
                            <div className="rounded-[14px] bg-cream px-1.5 py-2.5">
                              <p className="text-[10.5px] font-medium uppercase tracking-[0.06em] text-muted">Sold</p>
                              <p className="mt-0.5 text-[13.5px] font-semibold leading-tight tabular-nums">{q(p.sold_qty)}</p>
                              <p className="text-[11.5px] text-muted tabular-nums">{money(p.sold_value)}</p>
                            </div>
                            <div className={`rounded-[14px] px-1.5 py-2.5 ${p.stock_on_hand === 0 ? 'bg-danger-soft' : 'bg-sun'}`}>
                              <p className="text-[10.5px] font-medium uppercase tracking-[0.06em] text-ink-soft">Remaining</p>
                              <p className="mt-0.5 text-[13.5px] font-semibold leading-tight tabular-nums">{q(p.stock_on_hand)}</p>
                              <p className="text-[11.5px] text-ink-soft tabular-nums">{money(p.retail_value)}</p>
                            </div>
                          </div>
                          <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-cream-deep" aria-label={`${soldShare}% of what was received is sold`}>
                            <div className="h-full rounded-full bg-ink" style={{ width: `${soldShare}%` }} />
                          </div>
                          <p className="mt-1 text-[11.5px] text-muted">{soldShare}% gone{boxes ? ` · ${p.stock_on_hand} pcs left` : ''}</p>
                          {/* The sum, so the numbers always agree with the shelf */}
                          <p className={`mt-1.5 rounded-xl px-2.5 py-1.5 text-[11.5px] tabular-nums ${p.tally_ok === false ? 'bg-danger-soft text-danger' : 'bg-cream text-ink-soft'}`}>
                            {received} in − {p.sold_qty} sold
                            {(p.leased_qty ?? 0) > 0 && ` − ${p.leased_qty} on lease`}
                            {(p.other_qty ?? 0) < 0 && ` − ${-(p.other_qty ?? 0)} damaged/lost`}
                            {(p.other_qty ?? 0) > 0 && ` + ${p.other_qty} found/counted`}
                            {` = ${p.stock_on_hand} left `}{p.tally_ok === false ? '⚠ check with support' : '✓'}
                          </p>
                        </>
                      )
                    })()}
                  </Link>
                )
              })}
              <div className="grid grid-cols-2 gap-2 rounded-[22px] bg-inverse p-4 text-white">
                <div>
                  <p className="text-[12px] text-white/60">Total in stock · {shownUnits} pcs</p>
                  <p className="text-[20px] font-semibold tabular-nums">{money(shownValue)}</p>
                </div>
                <div>
                  <p className="text-[12px] text-white/60">Total sold · {shownSoldUnits} pcs</p>
                  <p className="text-[20px] font-semibold tabular-nums">{money(shownSoldValue)}</p>
                </div>
              </div>
            </div>
          )}
        </div>

        {/* Stock-in history */}
        <SectionHeader title="Stock added" />
        {history.data && history.data.items.length === 0 && <EmptyState emoji="📦" title="No stock added yet" />}
        {history.data && history.data.items.length > 0 && (
          <ul className="divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
            {history.data.items.map((r) => (
              <li key={r.id}>
                <Link to={`/receive/${r.id}`} className="flex items-center gap-3 px-5 py-3.5">
                  <span className="min-w-0 flex-1">
                    <span className="block font-medium">{longDate(r.received_on)}</span>
                    <span className="block truncate text-[13px] text-muted">{r.totals?.lines} products{r.notes ? ` · ${r.notes}` : ''}</span>
                  </span>
                  <span className="text-right">
                    <span className="block font-semibold tabular-nums">+{r.totals?.good}</span>
                    {(r.totals?.damaged ?? 0) > 0 && <span className="text-[12px] text-danger">{r.totals?.damaged} damaged</span>}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </div>
      {pdfOpen && <PdfSheet title={`Stock report · ${longDate(todayIso())}`} load={() => reports.stockPdfFile()} onClose={() => setPdfOpen(false)} />}

      <BottomSheet open={sharing} onClose={() => setSharing(false)} title="Send stock report">
        <p className="text-[14px] text-ink-soft">
          Send what is left and what was sold to the person who supplied the goods. Pick WhatsApp, email or any app in the next step.
          {filtered ? ' Only the products shown now are included (the PDF always has everything).' : ''}
        </p>
        <div className="mt-4 flex flex-col gap-2.5">
          <ShareOption icon={<FileText className="size-5" />} title="PDF file" hint="Neat report, easy to read on any phone" busy={busy === 'pdf'} onClick={() => void send('pdf')} />
          <ShareOption icon={<FileSpreadsheet className="size-5" />} title="Excel file" hint="Opens in Excel or Google Sheets, with totals" busy={busy === 'csv'} onClick={() => void send('csv')} />
          <ShareOption icon={<Mail className="size-5" />} title="Email (PDF + Excel)" hint="Sent from the shop's email, inside the app" busy={false}
            onClick={() => { setSharing(false); openEmailSheet({ title: 'Stock report', files: ['stock_pdf', 'stock_csv'], choices: ['stock_pdf', 'stock_csv'] }) }} />
          <ShareOption icon={<MessageCircle className="size-5" />} title="Text message" hint="Left and sold for each product, in the chat" busy={busy === 'text'} onClick={() => void send('text')} />
        </div>
        {shareNote && <p role="status" className="mt-3 rounded-[16px] bg-cream-deep px-4 py-3 text-[13.5px]">{shareNote}</p>}
      </BottomSheet>
    </>
  )
}

function ShareOption({ icon, title, hint, busy, onClick }: { icon: ReactNode; title: string; hint: string; busy: boolean; onClick: () => void }) {
  return (
    <button type="button" onClick={onClick} disabled={busy}
      className="flex items-center gap-4 rounded-[22px] bg-card p-4 text-left shadow-soft transition active:scale-[0.99] disabled:opacity-70">
      <span className="grid size-12 shrink-0 place-items-center rounded-full bg-sun">{busy ? <Loader2 className="size-5 animate-spin" /> : icon}</span>
      <span className="min-w-0 flex-1">
        <span className="block font-semibold">{title}</span>
        <span className="block text-[13px] text-muted">{hint}</span>
      </span>
      <Send className="size-5 text-ink-soft" />
    </button>
  )
}
