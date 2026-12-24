import { fromPesewas, toPesewas } from './pricing'

/**
 * Column of a CSV export. `money` columns are summed exactly in pesewas;
 * `count` columns are summed as whole numbers; `text` columns are not
 * totalled. The TOTAL row therefore has a value under every number column.
 */
export type CsvColumn<T> = { header: string; kind: 'text' | 'count' | 'money'; value: (row: T) => string | number | null | undefined }

export function buildCsv<T>(columns: CsvColumn<T>[], rows: T[]): string {
  const cell = (v: unknown) => {
    const s = v === null || v === undefined ? '' : String(v)
    // Numbers stay unquoted so Excel treats them as numbers (SUM works).
    if (/^-?\d+(\.\d+)?$/.test(s)) return s
    // Text that starts like a formula (=, +, -, @, tab) would run in Excel:
    // a leading apostrophe keeps it plain text (CSV injection).
    const safe = /^[=+\-@\t\r]/.test(s) ? `'${s}` : s
    return `"${safe.replace(/"/g, '""')}"`
  }
  const totals = columns.map((c, i) => {
    if (i === 0) return 'TOTAL'
    if (c.kind === 'count') return rows.reduce((n, r) => n + Number(c.value(r) ?? 0), 0)
    if (c.kind === 'money') return fromPesewas(rows.reduce((n, r) => n + toPesewas(String(c.value(r) ?? '')), 0))
    return ''
  })
  const lines = [
    columns.map((c) => cell(c.header)),
    ...rows.map((r) => columns.map((c) => cell(c.value(r)))),
    totals.map(cell),
  ]
  // BOM so Excel opens it as UTF-8 (names with accents, GHS ₵ …).
  return '\uFEFF' + lines.map((l) => l.join(',')).join('\r\n')
}

export function downloadCsv(csv: string, filename: string): void {
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }))
  const a = document.createElement('a')
  a.href = url
  a.download = filename
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 10_000)
}
