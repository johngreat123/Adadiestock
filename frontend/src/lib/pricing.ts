/**
 * Mirror of the server's pricing rule (App\Support\Pricing) for live previews.
 * Quantity is in pieces. Full boxes use the box price when set; loose pieces
 * use the piece price. Integer pesewas only — never float money.
 */

export function toPesewas(v: string | null | undefined): number {
  if (!v) return 0
  const [w = '0', f = ''] = v.split('.')
  return Number(w || 0) * 100 + Number((f + '00').slice(0, 2))
}

export function fromPesewas(p: number): string {
  return `${Math.floor(p / 100)}.${String(p % 100).padStart(2, '0')}`
}

export function splitBoxes(qty: number, perBox: number): { boxes: number; loose: number } {
  const n = Math.max(1, perBox)
  return { boxes: Math.floor(qty / n), loose: qty % n }
}

export function linePesewas(piecePrice: string, boxPrice: string | null | undefined, perBox: number, qty: number): number {
  if (!boxPrice || perBox <= 1) return toPesewas(piecePrice) * qty
  const { boxes, loose } = splitBoxes(qty, perBox)
  return toPesewas(boxPrice) * boxes + toPesewas(piecePrice) * loose
}

/** "1 box + 5 pcs", "3 boxes", "7 pcs" */
export function boxLabel(qty: number, perBox: number): string {
  if (perBox <= 1) return `${qty} pc${qty === 1 ? '' : 's'}`
  const { boxes, loose } = splitBoxes(qty, perBox)
  const parts = []
  if (boxes) parts.push(`${boxes} box${boxes === 1 ? '' : 'es'}`)
  if (loose || !boxes) parts.push(`${loose} pc${loose === 1 ? '' : 's'}`)
  return parts.join(' + ')
}
