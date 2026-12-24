import { toPesewas, fromPesewas } from '../lib/pricing'

/**
 * Cedi amount: digits and at most 2 decimals, never above `max` (the
 * balance). The server checks again; this only stops mistakes early.
 */
export function MoneyInput({ label, value, onChange, max, hint, error }: {
  label: string
  value: string
  onChange: (v: string) => void
  max?: string
  hint?: string
  error?: string
}) {
  function set(raw: string) {
    let v = raw.replace(/[^\d.]/g, '')
    const [w = '', ...rest] = v.split('.')
    v = rest.length ? `${w}.${rest.join('').slice(0, 2)}` : w
    if (max !== undefined && v !== '' && toPesewas(v) > toPesewas(max)) v = fromPesewas(toPesewas(max))
    onChange(v)
  }
  return (
    <label className="block">
      <span className="mb-2 ml-4 block text-[13px] font-medium text-muted">{label}</span>
      <span className={`flex h-14 items-center gap-2 rounded-full px-5 ring-1 focus-within:bg-card focus-within:ring-2 focus-within:ring-ink ${error ? 'bg-danger-soft/60 ring-danger' : 'bg-cream-deep ring-transparent'}`}>
        <span className="font-medium text-muted">GHS</span>
        <input inputMode="decimal" value={value} onChange={(e) => set(e.target.value)} placeholder="0.00"
          className="min-w-0 flex-1 bg-transparent text-[18px] font-semibold tabular-nums outline-none" aria-label={label} />
        {max !== undefined && (
          <button type="button" onClick={() => onChange(max)} className="h-9 shrink-0 rounded-full bg-card px-3 text-[12.5px] font-medium">All {max}</button>
        )}
      </span>
      {error ? <span className="mt-1 ml-4 block text-[13px] text-danger">{error}</span> : hint && <span className="mt-1 ml-4 block text-[12.5px] text-muted">{hint}</span>}
    </label>
  )
}
