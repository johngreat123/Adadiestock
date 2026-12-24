import { Minus, Package, Plus } from 'lucide-react'
import { useState } from 'react'

/** How a delivery was counted: full boxes × pieces in each box, plus loose pieces. */
export interface Count {
  boxes: number
  perBox: number
  loose: number
}

export const countPieces = (c: Count) => c.boxes * c.perBox + c.loose

/** A sensible start for a product: one box if it comes in boxes, else one piece. */
export function startCount(unitsPerBox: number): Count {
  const perBox = Math.max(1, unitsPerBox)
  return perBox > 1 ? { boxes: 1, perBox, loose: 0 } : { boxes: 0, perBox: 12, loose: 1 }
}

/**
 * Stock-in calculator. Example: 5 boxes with 12 pieces in each box = 60 pieces.
 * The pieces in each box can be changed for this delivery (a box of 24 today,
 * of 12 next time); loose pieces are added on top.
 */
export function StockCalc({ value, onChange, label, productBox }: {
  value: Count
  onChange: (c: Count) => void
  label: string
  /** Pieces per box set on the product (1 = sold by the piece). */
  productBox: number
}) {
  const total = countPieces(value)
  const set = (patch: Partial<Count>) => onChange({ ...value, ...patch })
  const differs = productBox > 1 && value.boxes > 0 && value.perBox !== productBox
  const byBox = productBox > 1
  // Simple first: only what this product usually needs; the rest one tap away.
  const [showBoxes, setShowBoxes] = useState(byBox || value.boxes > 0)
  const [showSize, setShowSize] = useState(!byBox || differs)
  const [showLoose, setShowLoose] = useState(!byBox || value.loose > 0)

  return (
    <div className="rounded-[20px] bg-cream p-3">
      {showBoxes && (
        <div className="grid grid-cols-[1fr_auto_1fr] items-end gap-1.5">
          <Num label="Boxes" value={value.boxes} min={0} onChange={(n) => set({ boxes: n })} aria={`${label}: boxes`} />
          <span className="pb-3 text-[20px] font-semibold text-muted" aria-hidden>×</span>
          {showSize ? (
            <Num label="Pieces in each box" value={value.perBox} min={1} onChange={(n) => set({ perBox: Math.max(1, n) })} aria={`${label}: pieces in each box`} />
          ) : (
            <div className="min-w-0">
              <span className="mb-1 block px-1 text-[12px] font-medium text-muted">Pieces in each box</span>
              <span className="flex h-11 items-center justify-center rounded-full bg-card text-[19px] font-semibold tabular-nums shadow-soft">{value.perBox}</span>
            </div>
          )}
        </div>
      )}
      {showLoose && (
        <div className={`${showBoxes ? 'mt-2 grid grid-cols-[auto_1fr] items-end gap-1.5' : ''}`}>
          {showBoxes && <span className="pb-3 pl-1 text-[20px] font-semibold text-muted" aria-hidden>+</span>}
          <Num label={showBoxes ? 'Loose pieces (not in a full box)' : 'Pieces'} value={value.loose} min={0} onChange={(n) => set({ loose: n })} aria={`${label}: ${showBoxes ? 'loose pieces' : 'pieces'}`} />
        </div>
      )}
      {(!showBoxes || !showSize || !showLoose) && (
        <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 px-1 text-[13px] font-medium text-ink-soft">
          {!showBoxes && <button type="button" className="underline underline-offset-4" onClick={() => { setShowBoxes(true); setShowSize(true) }}>Came in boxes?</button>}
          {showBoxes && !showSize && <button type="button" className="underline underline-offset-4" onClick={() => setShowSize(true)}>Box size different this time?</button>}
          {!showLoose && <button type="button" className="underline underline-offset-4" onClick={() => setShowLoose(true)}>+ Loose pieces</button>}
        </div>
      )}

      {/* The sum, written out */}
      <div className="mt-3 flex items-center gap-3 rounded-[16px] bg-card px-4 py-3 shadow-soft" aria-live="polite">
        <Package className="size-5 shrink-0 text-tangerine-deep" />
        <p className="min-w-0 flex-1 text-[14px] leading-snug">
          {value.boxes > 0 && <span className="tabular-nums">{value.boxes} {value.boxes === 1 ? 'box' : 'boxes'} × {value.perBox}</span>}
          {value.boxes > 0 && value.loose > 0 && <span> + </span>}
          {value.loose > 0 && <span className="tabular-nums">{value.loose} loose</span>}
          {total === 0 && <span className="text-muted">Nothing yet</span>}
        </p>
        <p className="shrink-0 text-right">
          <span className="block text-[22px] font-semibold leading-none tabular-nums">{total}</span>
          <span className="text-[11.5px] text-muted">pieces</span>
        </p>
      </div>
      {differs && (
        <p className="mt-2 px-1 text-[12.5px] text-warn-ink">
          These boxes hold {value.perBox}; the product is sold in boxes of {productBox}. Only the pieces count — {total} pieces go into stock.
        </p>
      )}
    </div>
  )
}

function Num({ label, value, onChange, min, aria }: { label: string; value: number; onChange: (n: number) => void; min: number; aria: string }) {
  return (
    <label className="block min-w-0">
      <span className="mb-1 block truncate px-1 text-[12px] font-medium text-muted">{label}</span>
      <span className="flex items-center gap-1 rounded-full bg-card p-1 shadow-soft">
        <button type="button" aria-label={`Less ${aria}`} onClick={() => onChange(Math.max(min, value - 1))} disabled={value <= min}
          className="grid size-9 shrink-0 place-items-center rounded-full bg-cream-deep disabled:opacity-40"><Minus className="size-4" /></button>
        <input inputMode="numeric" aria-label={aria} value={value} onFocus={(e) => e.target.select()}
          onChange={(e) => onChange(Math.max(min, Number(e.target.value.replace(/\D/g, '').slice(0, 6) || 0)))}
          className="w-full min-w-0 bg-transparent text-center text-[19px] font-semibold tabular-nums outline-none" />
        <button type="button" aria-label={`More ${aria}`} onClick={() => onChange(value + 1)}
          className="grid size-9 shrink-0 place-items-center rounded-full bg-cream-deep"><Plus className="size-4" /></button>
      </span>
    </label>
  )
}
