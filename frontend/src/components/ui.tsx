import { Check, Minus, Plus } from 'lucide-react'
import type { ReactNode } from 'react'
import type { StockStatus } from '../services/shop'

/* Small shared building blocks in the reference style. */

/** Category colour keys (from the API) → token classes. */
export const TONE: Record<string, { bg: string; text: string }> = {
  sun: { bg: 'bg-sun', text: 'text-ink' },
  tangerine: { bg: 'bg-tangerine', text: 'text-white' },
  leaf: { bg: 'bg-leaf', text: 'text-leaf-ink' },
  sky: { bg: 'bg-[#DCEBFA]', text: 'text-[#1F4E79]' },
  rose: { bg: 'bg-[#FBDDE3]', text: 'text-[#8A2340]' },
  lilac: { bg: 'bg-[#E7DFF7]', text: 'text-[#4B2E83]' },
  ink: { bg: 'bg-inverse', text: 'text-white' },
  sand: { bg: 'bg-cream-deep', text: 'text-ink' },
}

export function tone(colour: string | null | undefined) {
  return TONE[colour ?? 'sand'] ?? { bg: 'bg-cream-deep', text: 'text-ink' }
}

/** "In stock: 24" style pill (reference: green pill on product cards). */
export function StockPill({ status, qty }: { status: StockStatus; qty: number }) {
  const styles: Record<StockStatus, string> = {
    in_stock: 'bg-leaf text-leaf-ink',
    low_stock: 'bg-sky-500 text-white',
    out_of_stock: 'bg-danger text-white',
  }
  return (
    <span className={`inline-flex rounded-full px-2.5 py-1 text-[11.5px] font-medium ${styles[status]}`}>
      {status === 'out_of_stock' ? 'Out of stock' : `In stock: ${qty}`}
    </span>
  )
}

export function Pill({ children, className = '' }: { children: ReactNode; className?: string }) {
  return <span className={`inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-[12.5px] font-medium ${className}`}>{children}</span>
}

/** Round selection marker (reference: check circle on product cards). */
export function CheckCircle({ checked }: { checked: boolean }) {
  return (
    <span
      className={`grid size-6 place-items-center rounded-full border-[1.5px] transition ${
        checked ? 'border-ink bg-inverse text-white' : 'border-ink/30 bg-card/60'
      }`}
      aria-hidden
    >
      {checked && <Check className="size-3.5" strokeWidth={3} />}
    </span>
  )
}

export function QtyStepper({ value, onChange, min = 0, max, label }: {
  value: number; onChange: (v: number) => void; min?: number; max?: number; label: string
}) {
  const atMax = max !== undefined && value >= max
  return (
    <div className="flex items-center gap-1 rounded-full bg-cream-deep p-1" role="group" aria-label={label}>
      <button type="button" aria-label={`Less ${label}`} onClick={() => onChange(Math.max(min, value - 1))}
        disabled={value <= min} className="grid size-9 place-items-center rounded-full bg-card shadow-soft transition active:scale-95 disabled:opacity-40">
        <Minus className="size-4" strokeWidth={2.25} />
      </button>
      <input
        inputMode="numeric"
        aria-label={label}
        value={value}
        onChange={(e) => {
          const n = Number(e.target.value.replace(/\D/g, '') || 0)
          onChange(Math.max(min, max !== undefined ? Math.min(max, n) : n))
        }}
        className="w-10 bg-transparent text-center text-[16px] font-semibold tabular-nums outline-none"
      />
      <button type="button" aria-label={`More ${label}`} onClick={() => onChange(value + 1)}
        disabled={atMax} className="grid size-9 place-items-center rounded-full bg-card shadow-soft transition active:scale-95 disabled:opacity-40">
        <Plus className="size-4" strokeWidth={2.25} />
      </button>
    </div>
  )
}

export function EmptyState({ emoji, title, children, action }: { emoji: string; title: string; children?: ReactNode; action?: ReactNode }) {
  return (
    <div className="flex flex-col items-center rounded-(--radius-card) bg-card px-6 py-10 text-center shadow-soft">
      <span className="grid size-16 place-items-center rounded-full bg-cream-deep text-3xl" aria-hidden>{emoji}</span>
      <p className="mt-4 text-[17px] font-semibold">{title}</p>
      {children && <p className="mt-1 max-w-[260px] text-[14px] text-muted">{children}</p>}
      {action && <div className="mt-5">{action}</div>}
    </div>
  )
}

export function Skeleton({ className = '' }: { className?: string }) {
  return <div className={`animate-pulse rounded-(--radius-card) bg-cream-deep ${className}`} aria-hidden />
}

export function ErrorCard({ message, onRetry }: { message: string; onRetry?: () => void }) {
  return (
    <div role="alert" className="rounded-(--radius-card) bg-danger-soft p-5 text-danger">
      <p className="font-medium">{message}</p>
      {onRetry && (
        <button type="button" onClick={onRetry} className="tap mt-2 font-semibold underline underline-offset-2">Try again</button>
      )}
    </div>
  )
}

/** Section heading with an optional "View all" pill (reference: "Reorders  View all"). */
export function SectionHeader({ title, action }: { title: string; action?: ReactNode }) {
  return (
    <div className="mb-3 mt-7 flex items-center justify-between">
      <h2 className="text-[22px] font-semibold tracking-tight">{title}</h2>
      {action}
    </div>
  )
}

export function ChipButton({ active, onClick, children }: { active: boolean; onClick: () => void; children: ReactNode }) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={active}
      className={`tap shrink-0 rounded-full px-4 text-[14px] font-medium transition ${
        active ? 'bg-sun text-ink' : 'bg-card text-ink-soft shadow-soft'
      }`}
    >
      {children}
    </button>
  )
}

/** Big black pill used for primary actions (reference: "Create Sale →"). */
export function BlackButton({ children, onClick, disabled, type = 'button', className = '' }: {
  children: ReactNode; onClick?: () => void; disabled?: boolean; type?: 'button' | 'submit'; className?: string
}) {
  return (
    <button
      type={type}
      onClick={onClick}
      disabled={disabled}
      className={`flex h-14 items-center justify-center gap-3 rounded-full bg-inverse px-7 text-[17px] font-medium text-white transition active:scale-[0.99] disabled:opacity-50 ${className}`}
    >
      {children}
    </button>
  )
}
