import type { LucideIcon } from 'lucide-react'
import { useId, type InputHTMLAttributes, type ReactNode } from 'react'

interface FieldProps extends InputHTMLAttributes<HTMLInputElement> {
  label: string
  /** Leading icon inside the pill (reference: search bar on the Items screen). */
  icon?: LucideIcon
  error?: string
  trailing?: ReactNode
  /** Visually hide the label (it stays available to screen readers). */
  hideLabel?: boolean
}

/**
 * Pill input in the style of the reference search bar: soft beige fill,
 * leading icon, turns white with a dark ring on focus. The validation error
 * sits directly underneath.
 */
export function Field({ label, icon: Icon, error, trailing, hideLabel = false, className = '', ...input }: FieldProps) {
  const id = useId()
  const errorId = `${id}-error`

  return (
    <div className={className}>
      <label htmlFor={id} className={hideLabel ? 'sr-only' : 'mb-2 ml-4 block text-[13px] font-medium text-muted'}>
        {label}
      </label>
      <div
        className={`flex h-14 items-center gap-3 rounded-full px-5 ring-1 transition focus-within:bg-white focus-within:ring-2 focus-within:ring-ink ${
          error ? 'bg-danger-soft/60 ring-danger' : 'bg-cream-deep ring-transparent'
        }`}
      >
        {Icon && <Icon className={`size-5 shrink-0 ${error ? 'text-danger' : 'text-muted'}`} strokeWidth={1.75} aria-hidden />}
        <input
          id={id}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? errorId : undefined}
          className="h-full w-full min-w-0 bg-transparent text-base text-ink outline-none"
          {...input}
        />
        {trailing}
      </div>
      {error && (
        <p id={errorId} className="mt-1.5 ml-5 text-[13px] text-danger">
          {error}
        </p>
      )}
    </div>
  )
}
