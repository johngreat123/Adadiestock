import { describe, expect, it } from 'vitest'
import { buildCsv, type CsvColumn } from './csv'

type Row = { name: string; perBox: number; pieces: number; price: string; value: string }
const columns: CsvColumn<Row>[] = [
  { header: 'product', kind: 'text', value: (r) => r.name },
  { header: 'pieces_per_box', kind: 'count', value: (r) => r.perBox },
  { header: 'pieces', kind: 'count', value: (r) => r.pieces },
  { header: 'price', kind: 'money', value: (r) => r.price },
  { header: 'value', kind: 'money', value: (r) => r.value },
]
const rows: Row[] = [
  { name: 'Nivea, "big"', perBox: 24, pieces: 37, price: '85.00', value: '2941.00' },
  { name: 'Colgate', perBox: 48, pieces: 31, price: '28.10', value: '868.20' },
]

describe('CSV export', () => {
  const lines = buildCsv(columns, rows).replace('\uFEFF', '').split('\r\n')

  it('puts a total under every number column', () => {
    expect(lines.at(-1)).toBe('"TOTAL",72,68,113.10,3809.20')
  })

  it('keeps numbers unquoted for Excel and escapes quotes in text', () => {
    expect(lines[1]).toBe('"Nivea, ""big""",24,37,85.00,2941.00')
  })

  it('starts with a UTF-8 marker so Excel reads names correctly', () => {
    expect(buildCsv(columns, rows).startsWith('\uFEFF')).toBe(true)
  })

  it('still writes a zero total for an empty list', () => {
    expect(buildCsv(columns, []).split('\r\n').at(-1)).toBe('"TOTAL",0,0,0.00,0.00')
  })
})

describe('CSV injection', () => {
  it('keeps formula-like text as plain text', () => {
    const csv = buildCsv([{ header: 'Name', kind: 'text', value: (r: { n: string }) => r.n }], [{ n: '=HYPERLINK("http://x")' }, { n: '@SUM(1)' }, { n: '-5' }])
    expect(csv).toContain(`"'=HYPERLINK(""http://x"")"`)
    expect(csv).toContain(`"'@SUM(1)"`)
    expect(csv).toContain('\r\n-5\r\n') // real numbers stay numbers
  })
})
