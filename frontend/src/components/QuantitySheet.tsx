import { Minus, Plus } from 'lucide-react'
import { useEffect, useState } from 'react'
import { money } from '../lib/format'
import { boxLabel, fromPesewas, linePesewas, toPesewas } from '../lib/pricing'
import type { Product } from '../services/shop'
import { BottomSheet } from './BottomSheet'
import { ProductThumb } from './ProductThumb'

/**
 * "How many sold?" For products sold in boxes: a Boxes field and a Pieces
 * field (e.g. 1 box + 5 pieces). Full boxes are charged the box price, loose
 * pieces the piece price; the breakdown and total update live.
 * The quantity is stored in pieces.
 */
export function QuantitySheet({ product, initial, onClose, onSave }: {
  product: Product | null
  initial: number
  onClose: () => void
  onSave: (pieces: number) => void
}) {
  const perBox = Math.max(1, product?.units_per_box ?? 1)
  const [boxes, setBoxes] = useState(0)
  const [loose, setLoose] = useState(0)

  useEffect(() => {
    setBoxes(perBox > 1 ? Math.floor(initial / perBox) : 0)
    setLoose(perBox > 1 ? initial % perBox : initial)
  }, [product, initial, perBox])

  if (!product) return null
  const pieces = boxes * perBox + loose
  const tooMany = pieces > product.stock_on_hand
  const boxPriceP = product.box_price ? toPesewas(product.box_price) : toPesewas(product.selling_price) * perBox
  const total = fromPesewas(linePesewas(product.selling_price, product.box_price, perBox, pieces))
  // Typing 15 pieces for a box of 10 becomes 1 box + 5 pieces automatically.
  const normalisedBoxes = Math.floor(pieces / perBox)
  const normalisedLoose = pieces % perBox

  return (
    <BottomSheet open onClose={onClose} title="How many sold?">
      <div className="flex items-center gap-3">
        <ProductThumb product={product} size="sm" />
        <div className="min-w-0 flex-1">
          <p className="truncate font-medium">{product.name}</p>
          <p className="text-[13px] text-muted">
            {product.stock_on_hand} in stock{perBox > 1 ? ` (${boxLabel(product.stock_on_hand, perBox)})` : ''}
          </p>
        </div>
      </div>

      <div className={`mt-4 grid gap-3 ${perBox > 1 ? 'grid-cols-2' : 'grid-cols-1'}`}>
        {perBox > 1 && (
          <Counter label={`Boxes (${perBox} pcs)`} price={`${money(fromPesewas(boxPriceP))} each`} value={boxes}
            onChange={(v) => setBoxes(Math.max(0, v))} />
        )}
        <Counter label="Pieces" price={`${money(product.selling_price)} each`} value={loose} onChange={(v) => setLoose(Math.max(0, v))} />
      </div>

      <div className={`mt-4 rounded-(--radius-card) p-4 ${tooMany ? 'bg-danger-soft' : 'bg-sun'}`} aria-live="polite">
        <div className="flex items-baseline justify-between">
          <span className="text-[15px] font-medium">{pieces} piece{pieces === 1 ? '' : 's'}</span>
          <span className="text-[30px] font-semibold tracking-tight tabular-nums">{money(total)}</span>
        </div>
        {perBox > 1 && pieces > 0 && (
          <p className="mt-1 text-[13px] text-ink-soft">
            {normalisedBoxes > 0 && `${normalisedBoxes} box${normalisedBoxes > 1 ? 'es' : ''} × ${money(fromPesewas(boxPriceP))}`}
            {normalisedBoxes > 0 && normalisedLoose > 0 && ' + '}
            {normalisedLoose > 0 && `${normalisedLoose} pc${normalisedLoose > 1 ? 's' : ''} × ${money(product.selling_price)}`}
          </p>
        )}
        {perBox > 1 && pieces > 0 && !tooMany && (
          <p className="mt-1 text-[13px] text-ink-soft">
            Left after this sale: <b className="text-ink">{boxLabel(product.stock_on_hand - pieces, perBox)}</b>
          </p>
        )}
        {tooMany && <p className="mt-1 text-[13px] font-medium text-danger">Only {boxLabel(product.stock_on_hand, perBox)} in stock</p>}
        {!tooMany && pieces > 0 && (
          <p className="mt-1 text-[12.5px] text-ink-soft">Left after sale: {boxLabel(product.stock_on_hand - pieces, perBox)}</p>
        )}
      </div>

      <div className="mt-4 grid grid-cols-2 gap-2">
        <button type="button" onClick={() => onSave(0)} className="h-14 rounded-full bg-cream-deep font-medium">
          {initial > 0 ? 'Remove from sale' : 'Cancel'}
        </button>
        <button type="button" disabled={tooMany || pieces === 0} onClick={() => onSave(pieces)}
          className="h-14 rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-40">Done</button>
      </div>
    </BottomSheet>
  )
}

function Counter({ label, price, value, onChange }: { label: string; price: string; value: number; onChange: (v: number) => void }) {
  return (
    <div className="rounded-[22px] bg-card p-3 shadow-soft">
      <p className="text-[13px] font-medium">{label}</p>
      <p className="text-[12px] text-muted">{price}</p>
      <div className="mt-2 flex items-center gap-1 rounded-full bg-cream-deep p-1">
        <button type="button" aria-label={`Less ${label}`} onClick={() => onChange(value - 1)} disabled={value <= 0}
          className="grid size-10 shrink-0 place-items-center rounded-full bg-card shadow-soft disabled:opacity-40"><Minus className="size-4" /></button>
        <input inputMode="numeric" aria-label={label} value={value}
          onChange={(e) => onChange(Number(e.target.value.replace(/\D/g, '').slice(0, 5) || 0))}
          onFocus={(e) => e.target.select()}
          className="w-full min-w-0 bg-transparent text-center text-[22px] font-semibold tabular-nums outline-none" />
        <button type="button" aria-label={`More ${label}`} onClick={() => onChange(value + 1)}
          className="grid size-10 shrink-0 place-items-center rounded-full bg-card shadow-soft"><Plus className="size-4" /></button>
      </div>
    </div>
  )
}
