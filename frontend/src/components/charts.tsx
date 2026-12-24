import { useId, useState, type ReactNode } from 'react'
import { compact, money, shortDate } from '../lib/format'

/*
 * Small, dependency-free charts in the app style.
 * Single series → one hue (ink), so no legend; values reachable by tap/hover
 * tooltip AND by the table view. Bars ≤ 24px with 4px rounded data-ends,
 * square at the baseline, 2px gaps; recessive grid; dashed average line.
 */

export function StatTile({ label, value, note, tone = 'bg-card shadow-soft' }: { label: string; value: string; note?: string; tone?: string }) {
  return (
    <div className={`rounded-(--radius-card) p-4 ${tone}`}>
      <p className="text-[12.5px] opacity-75">{label}</p>
      <p className="mt-1 text-[22px] font-semibold leading-tight tracking-tight tabular-nums">{value}</p>
      {note && <p className="mt-0.5 text-[12px] opacity-65">{note}</p>}
    </div>
  )
}

export function ChartCard({ title, subtitle, children, table }: { title: string; subtitle?: string; children: ReactNode; table?: ReactNode }) {
  const [showTable, setShowTable] = useState(false)
  return (
    <section className="rounded-(--radius-card) bg-card p-5 shadow-soft" aria-label={title}>
      <div className="mb-4 flex items-start justify-between gap-3">
        <div>
          <h2 className="text-[17px] font-semibold">{title}</h2>
          {subtitle && <p className="text-[13px] text-muted">{subtitle}</p>}
        </div>
        {table && (
          <button type="button" onClick={() => setShowTable((t) => !t)} aria-pressed={showTable}
            className="h-9 shrink-0 rounded-full bg-cream-deep px-3.5 text-[13px] font-medium">{showTable ? 'Chart' : 'Table'}</button>
        )}
      </div>
      {showTable ? table : children}
    </section>
  )
}

/** Column chart over days. Tap or hover a column for its value; dashed line = daily average. */
export function DailyColumns({ days }: { days: { date: string; total: string; count: number }[] }) {
  const [active, setActive] = useState<number | null>(null)
  const id = useId()
  const values = days.map((d) => Number(d.total))
  const max = Math.max(1, ...values)
  const top = niceMax(max)
  const avg = values.reduce((a, b) => a + b, 0) / Math.max(1, values.length)
  const H = 160
  const shown = active !== null ? days[active] : null

  return (
    <div>
      {/* Tooltip readout: value leads, label follows */}
      <div className="mb-2 h-11" aria-live="polite">
        {shown ? (
          <p><span className="text-[20px] font-semibold tabular-nums">{money(shown.total)}</span>
            <span className="ml-2 text-[13px] text-muted">{shortDate(shown.date)} · {shown.count} sale{shown.count === 1 ? '' : 's'}</span></p>
        ) : (
          <p className="text-[13px] text-muted">Tap a day to see its sales</p>
        )}
      </div>
      <div className="relative" style={{ height: H }}>
        {/* Recessive grid: 0, half, top */}
        {[0, 0.5, 1].map((f) => (
          <div key={f} className="absolute inset-x-0 border-t border-line" style={{ bottom: f * H }}>
            <span className="absolute -top-2.5 right-0 bg-card pl-1 text-[10.5px] text-muted tabular-nums">{compact(top * f)}</span>
          </div>
        ))}
        {/* Average reference line */}
        <div className="pointer-events-none absolute left-0 right-8 z-10 border-t-[1.5px] border-dashed border-ink-soft" style={{ bottom: (avg / top) * H }}>
          <span className="absolute -top-5 left-0 rounded bg-card/90 px-1 text-[10.5px] font-medium text-ink-soft">avg {money(String(Math.round(avg)))}</span>
        </div>
        {/* Columns */}
        <div className="absolute inset-y-0 left-0 right-8 flex items-end gap-[2px]" role="list" aria-describedby={id}>
          {days.map((d, i) => {
            const h = Math.max(values[i]! > 0 ? 3 : 0, (values[i]! / top) * H)
            return (
              <button key={d.date} type="button" role="listitem"
                aria-label={`${shortDate(d.date)}: ${money(d.total)}, ${d.count} sales`}
                onPointerEnter={() => setActive(i)} onFocus={() => setActive(i)} onClick={() => setActive(i)}
                className="group flex h-full flex-1 items-end justify-center outline-none">
                <span className={`block w-full max-w-[24px] rounded-t-[4px] transition-colors ${active === i ? 'bg-tangerine-deep' : 'bg-ink group-hover:bg-ink-soft'}`}
                  style={{ height: h }} />
              </button>
            )
          })}
        </div>
      </div>
      <div className="mt-1.5 flex justify-between pr-8 text-[10.5px] text-muted" id={id}>
        <span>{days[0] && shortDate(days[0].date)}</span>
        <span>{days[Math.floor(days.length / 2)] && shortDate(days[Math.floor(days.length / 2)]!.date)}</span>
        <span>{days.at(-1) && shortDate(days.at(-1)!.date)}</span>
      </div>
    </div>
  )
}

/** Ranked horizontal bars, largest first, one hue; name and value in text ink. */
export function RankedBars({ rows }: { rows: { key: string | number; label: string; value: number; display: string; note?: string }[] }) {
  const max = Math.max(1, ...rows.map((r) => r.value))
  return (
    <ul className="flex flex-col gap-3">
      {rows.map((r) => (
        <li key={r.key} title={`${r.label}: ${r.display}`}>
          <div className="mb-1 flex items-baseline justify-between gap-3 text-[14px]">
            <span className="min-w-0 truncate">{r.label}{r.note && <span className="ml-1.5 text-[12px] text-muted">{r.note}</span>}</span>
            <span className="shrink-0 font-semibold tabular-nums">{r.display}</span>
          </div>
          <div className="h-2.5 rounded-full bg-cream-deep">
            <div className="h-full rounded-r-[4px] rounded-l-full bg-ink" style={{ width: `${Math.max(2, (r.value / max) * 100)}%` }} />
          </div>
        </li>
      ))}
    </ul>
  )
}

export function DataTable({ head, rows }: { head: string[]; rows: (string | number)[][] }) {
  return (
    <div className="-mx-1 max-h-72 overflow-auto">
      <table className="w-full text-[13.5px]">
        <thead className="sticky top-0 bg-card text-left text-muted">
          <tr>{head.map((h, i) => <th key={h} className={`px-1 py-1.5 font-medium ${i > 0 ? 'text-right' : ''}`}>{h}</th>)}</tr>
        </thead>
        <tbody className="divide-y divide-line">
          {rows.map((r, i) => (
            <tr key={i}>{r.map((c, j) => <td key={j} className={`px-1 py-1.5 ${j > 0 ? 'text-right tabular-nums' : ''}`}>{c}</td>)}</tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

/** Round an axis top up to 1, 2 or 5 × 10^n. */
function niceMax(v: number): number {
  const p = 10 ** Math.floor(Math.log10(v))
  const n = v / p
  return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p
}
