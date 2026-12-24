import { Download, FileText, Mail, Search } from 'lucide-react'
import { useMemo, useState } from 'react'
import { ChartCard, DailyColumns, DataTable, RankedBars, StatTile } from '../../components/charts'
import { TopBar } from '../../components/TopBar'
import { ChipButton, EmptyState, ErrorCard, Skeleton, StockPill } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { money, shortDate, todayIso } from '../../lib/format'
import { reports, type StockReport } from '../../services/shop'
import { useAuthStore } from '../../store/useAuthStore'
import { buildCsv, type CsvColumn } from '../../lib/csv'
import { shareFile } from '../../lib/share'
import { PdfSheet } from '../../components/PdfSheet'
import { openEmailSheet } from '../../components/EmailSheet'

type Range = '7d' | '30d' | 'month' | 'last_month'

function rangeDates(r: Range): [string, string] {
  const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
  const today = new Date()
  const back = (n: number) => { const d = new Date(today); d.setDate(d.getDate() - n); return iso(d) }
  if (r === '7d') return [back(6), todayIso()]
  if (r === '30d') return [back(29), todayIso()]
  if (r === 'month') return [iso(new Date(today.getFullYear(), today.getMonth(), 1)), todayIso()]
  return [iso(new Date(today.getFullYear(), today.getMonth() - 1, 1)), iso(new Date(today.getFullYear(), today.getMonth(), 0))]
}


/** Reports: totals + charts for sales, and the full stock list with value. */
export default function Reports() {
  const [tab, setTab] = useState<'sales' | 'stock'>('sales')
  return (
    <>
      <TopBar title="Reports" refresh />
      <div className="px-5 pb-10">
        <div className="mb-4 flex rounded-full bg-card p-1 shadow-soft" role="tablist">
          {(['sales', 'stock'] as const).map((t) => (
            <button key={t} type="button" role="tab" aria-selected={tab === t} onClick={() => setTab(t)}
              className={`h-11 flex-1 rounded-full text-[15px] font-medium ${tab === t ? 'bg-sun' : 'text-ink-soft'}`}>
              {t === 'sales' ? 'Sales' : 'Stock'}
            </button>
          ))}
        </div>
        {tab === 'sales' ? <SalesTab /> : <StockTab />}
      </div>
    </>
  )
}

function SalesTab() {
  const [range, setRange] = useState<Range>('30d')
  const [from, to] = rangeDates(range)
  const { data, error, loading, reload } = useApi(() => reports.sales(from, to), [from, to])
  const canSeeCost = useAuthStore((s) => s.can('cost.view'))

  return (
    <>
      {/* Filters: one row, above the charts */}
      <div className="-mx-5 flex gap-2 overflow-x-auto px-5 pb-1 [scrollbar-width:none]">
        {([['7d', '7 days'], ['30d', '30 days'], ['month', 'This month'], ['last_month', 'Last month']] as const).map(([v, l]) => (
          <ChipButton key={v} active={range === v} onClick={() => setRange(v)}>{l}</ChipButton>
        ))}
      </div>
      <div className="mt-2 flex items-center justify-between">
        <p className="text-[13px] text-muted">{shortDate(from)} – {shortDate(to)}</p>
        <div className="flex gap-2">
          <EmailButton onClick={() => openEmailSheet({ title: `Sales report ${shortDate(from)} – ${shortDate(to)}`, files: ['sales_pdf'], choices: ['sales_pdf', 'sales_csv', 'stock_pdf', 'stock_csv'], from, until: to })} />
          <PdfButton title={`Sales ${from} to ${to}`} load={() => reports.salesPdfFile(from, to)} />
        </div>
      </div>

      {error && <div className="mt-3"><ErrorCard message={error.message} onRetry={() => void reload()} /></div>}
      {loading && !data && <Skeleton className="mt-3 h-96" />}
      {data && (
        <div className="mt-3 flex flex-col gap-3">
          {/* Headline numbers are stat tiles, not charts */}
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <StatTile tone="bg-sun" label="Net sales" value={money(data.totals.net_sales)} note={`${data.totals.sales_count} sales`} />
            {canSeeCost && data.totals.profit !== undefined
              ? <StatTile tone="bg-inverse text-white" label="Profit" value={money(data.totals.profit)} note="after buying price" />
              : <StatTile label="Average sale" value={money(data.totals.average_sale)} />}
            <StatTile label="Items sold" value={String(data.totals.units)} note={canSeeCost ? `avg sale ${money(data.totals.average_sale)}` : undefined} />
            <StatTile label="Returns" value={money(data.totals.returns_value)} note={`${data.totals.returned_units} items`} />
          </div>

          <ChartCard title="Sales per day" subtitle="Net of returns"
            table={<DataTable head={['Day', 'Sales', 'Total', ...(canSeeCost ? ['Profit'] : [])]}
              rows={[...data.daily].reverse().map((d) => [shortDate(d.date), d.count, money(d.total), ...(canSeeCost ? [money(d.profit ?? '0')] : [])])} />}>
            <DailyColumns days={data.daily} />
          </ChartCard>

          <ChartCard title="Sales by category"
            table={<DataTable head={['Category', 'Items', 'Total']} rows={data.by_category.map((c) => [`${c.icon ?? ''} ${c.name}`, c.units, money(c.total)])} />}>
            {data.by_category.length === 0 ? <p className="text-muted">No sales in this period.</p> : (
              <RankedBars rows={data.by_category.map((c) => ({ key: c.id, label: `${c.icon ?? ''} ${c.name}`, value: Number(c.total), display: money(c.total), note: `${c.units} items` }))} />
            )}
          </ChartCard>

          <ChartCard title="Best sellers" subtitle="By items sold"
            table={<DataTable head={['Product', 'Items', 'Total']} rows={data.top_products.map((p) => [p.name, p.units, money(p.total)])} />}>
            {data.top_products.length === 0 ? <p className="text-muted">No sales in this period.</p> : (
              <RankedBars rows={data.top_products.map((p) => ({ key: p.id, label: p.name, value: p.units, display: `${p.units}`, note: money(p.total) }))} />
            )}
          </ChartCard>

        </div>
      )}
    </>
  )
}

function StockTab() {
  const { data, error, loading, reload } = useApi(() => reports.stock(), [])
  const canSeeCost = useAuthStore((s) => s.can('cost.view'))
  const [q, setQ] = useState('')
  const [status, setStatus] = useState<'' | 'low_stock' | 'out_of_stock'>('')

  const rows = useMemo(() => (data?.products ?? []).filter((p) =>
    (!q || p.name.toLowerCase().includes(q.toLowerCase()) || p.sku.toLowerCase().includes(q.toLowerCase()))
    && (!status || p.stock_status === status)), [data, q, status])

  function exportCsv(report: StockReport) {
    type R = StockReport['products'][number]
    const columns: CsvColumn<R>[] = [
      { header: 'product', kind: 'text', value: (p) => p.name },
      { header: 'size', kind: 'text', value: (p) => p.size },
      { header: 'sku', kind: 'text', value: (p) => p.sku },
      { header: 'category', kind: 'text', value: (p) => p.category },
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
    void shareFile(new File([buildCsv(columns, report.products)], `stock-${todayIso()}.csv`, { type: 'text/csv' }), 'Stock report')
  }

  if (error) return <ErrorCard message={error.message} onRetry={() => void reload()} />
  if (loading && !data) return <Skeleton className="h-96" />
  if (!data) return null

  return (
    <div className="flex flex-col gap-3">
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <StatTile tone="bg-tangerine" label="Items in stock" value={String(data.totals.units)} note={`${data.totals.products} products`} />
        <StatTile tone="bg-sun" label="Stock value (selling)" value={money(data.totals.retail_value)} />
        {canSeeCost && data.totals.cost_value !== undefined && <StatTile tone="bg-inverse text-white" label="Stock value (buying)" value={money(data.totals.cost_value)} />}
        <StatTile label="Need restocking" value={String(data.totals.low_stock + data.totals.out_of_stock)} note={`${data.totals.out_of_stock} out of stock`} />
      </div>

      <ChartCard title="Stock value by category" subtitle="At selling price"
        table={<DataTable head={['Category', 'Items', 'Value']} rows={data.by_category.map((c) => [`${c.icon ?? ''} ${c.name}`, c.units, money(c.retail_value)])} />}>
        <RankedBars rows={data.by_category.map((c) => ({ key: c.name, label: `${c.icon ?? ''} ${c.name}`, value: Number(c.retail_value), display: money(c.retail_value), note: `${c.units} items` }))} />
      </ChartCard>

      <section className="rounded-(--radius-card) bg-card p-4 shadow-soft" aria-label="Stock list">
        <div className="mb-3 flex items-center justify-between">
          <h2 className="text-[17px] font-semibold">Stock list</h2>
          <div className="flex gap-2">
            <EmailButton onClick={() => openEmailSheet({ title: 'Stock list', files: ['stock_pdf', 'stock_csv'], choices: ['stock_pdf', 'stock_csv'] })} />
            <PdfButton title="Stock report" load={() => reports.stockPdfFile()} />
            <button type="button" onClick={() => exportCsv(data)} className="flex h-9 items-center gap-1.5 rounded-full bg-cream-deep px-3.5 text-[13px] font-medium"><Download className="size-4" /> CSV</button>
          </div>
        </div>
        <label className="flex h-11 items-center gap-2 rounded-full bg-cream-deep px-4">
          <Search className="size-4 text-muted" aria-hidden />
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search" aria-label="Search stock" className="h-full flex-1 bg-transparent text-base outline-none" />
        </label>
        <div className="mt-2 flex gap-2">
          <ChipButton active={status === ''} onClick={() => setStatus('')}>All</ChipButton>
          <ChipButton active={status === 'low_stock'} onClick={() => setStatus('low_stock')}>Low</ChipButton>
          <ChipButton active={status === 'out_of_stock'} onClick={() => setStatus('out_of_stock')}>Out</ChipButton>
        </div>
        {rows.length === 0 ? <div className="mt-3"><EmptyState emoji="📦" title="No products match" /></div> : (
          <ul className="mt-3 divide-y divide-line">
            {rows.map((p) => (
              <li key={p.id} className="py-3">
                <div className="flex items-start justify-between gap-3">
                  <span className="min-w-0">
                    <span className="block truncate font-medium">{p.category_icon} {p.name}</span>
                    <span className="text-[12.5px] text-muted">
                      {p.units_per_box > 1 ? `${p.boxes} box${p.boxes === 1 ? '' : 'es'}${p.loose ? ` + ${p.loose}` : ''} (×${p.units_per_box}) · ` : ''}{money(p.retail_value)}
                    </span>
                  </span>
                  <span className="shrink-0 text-right">
                    <span className="block text-[17px] font-semibold tabular-nums">{p.stock_on_hand}</span>
                    <StockPill status={p.stock_status} qty={p.stock_on_hand} />
                  </span>
                </div>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  )
}

function EmailButton({ onClick }: { onClick: () => void }) {
  return (
    <button type="button" onClick={onClick} aria-label="Send by email"
      className="flex h-9 items-center gap-1.5 rounded-full bg-sun px-3.5 text-[13px] font-medium">
      <Mail className="size-4" /> Email
    </button>
  )
}

/** Opens the PDF in the in-app viewer (Download / Send), never a new page. */
function PdfButton({ title, load }: { title: string; load: () => Promise<File> }) {
  const [open, setOpen] = useState(false)
  return (
    <>
      <button type="button" onClick={() => setOpen(true)}
        className="flex h-9 items-center gap-1.5 rounded-full bg-inverse px-3.5 text-[13px] font-medium text-white">
        <FileText className="size-4" /> PDF
      </button>
      {open && <PdfSheet title={title} load={load} onClose={() => setOpen(false)} />}
    </>
  )
}
