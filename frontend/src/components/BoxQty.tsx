import { Minus, Plus } from 'lucide-react'

/**
 * Quantity entry by box or by piece. The value is always held in PIECES;
 * the Boxes/Pieces switch only changes what the owner types.
 * Shown as a plain number field when the product has 1 piece per box.
 */
export function BoxQty({ pieces, onChange, perBox, mode, onMode, label, min = 0, max }: {
  pieces: number
  onChange: (pieces: number) => void
  perBox: number
  mode: 'box' | 'piece'
  onMode: (m: 'box' | 'piece') => void
  label: string
  min?: number
  max?: number
}) {
  const boxes = perBox > 1 && mode === 'box'
  const step = boxes ? perBox : 1
  const shown = boxes ? Math.floor(pieces / perBox) : pieces
  const clamp = (n: number) => Math.max(min, max !== undefined ? Math.min(max, n) : n)

  return (
    <div>
      {perBox > 1 && (
        <div className="mb-2 flex rounded-full bg-cream-deep p-1 text-[13px] font-medium" role="radiogroup" aria-label={`${label} unit`}>
          {(['box', 'piece'] as const).map((m) => (
            <button key={m} type="button" role="radio" aria-checked={mode === m} onClick={() => onMode(m)}
              className={`h-9 flex-1 rounded-full transition ${mode === m ? 'bg-card shadow-soft' : 'text-ink-soft'}`}>
              {m === 'box' ? `Boxes (×${perBox})` : 'Pieces'}
            </button>
          ))}
        </div>
      )}
      <div className="flex items-center gap-1 rounded-full bg-cream-deep p-1" role="group" aria-label={label}>
        <button type="button" aria-label={`Less ${label}`} onClick={() => onChange(clamp(pieces - step))} disabled={pieces <= min}
          className="grid size-11 place-items-center rounded-full bg-card shadow-soft disabled:opacity-40"><Minus className="size-4" /></button>
        <input inputMode="numeric" aria-label={`${label} in ${boxes ? 'boxes' : 'pieces'}`} value={shown}
          onChange={(e) => { const n = Number(e.target.value.replace(/\D/g, '') || 0); onChange(clamp(boxes ? n * perBox : n)) }}
          className="w-full min-w-0 bg-transparent text-center text-[20px] font-semibold tabular-nums outline-none" />
        <button type="button" aria-label={`More ${label}`} onClick={() => onChange(clamp(pieces + step))} disabled={max !== undefined && pieces + step > max}
          className="grid size-11 place-items-center rounded-full bg-card shadow-soft disabled:opacity-40"><Plus className="size-4" /></button>
      </div>
      {boxes && <p className="mt-1.5 text-center text-[12.5px] text-muted">= {pieces} pieces</p>}
    </div>
  )
}
