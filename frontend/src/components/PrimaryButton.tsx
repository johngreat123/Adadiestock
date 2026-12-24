import { ArrowRight, Loader2 } from 'lucide-react'
import type { ButtonHTMLAttributes } from 'react'

interface PrimaryButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  loading?: boolean
  arrow?: boolean
}

/** Wide black pill with a trailing arrow (reference: "Create Sale →"). */
export function PrimaryButton({ loading = false, arrow = true, children, disabled, className = '', ...rest }: PrimaryButtonProps) {
  return (
    <button
      type="submit"
      disabled={disabled || loading}
      className={`tap flex h-14 w-full items-center justify-between rounded-full bg-inverse px-7 text-[17px] font-medium text-white transition active:scale-[0.99] disabled:opacity-60 ${className}`}
      {...rest}
    >
      <span className="flex-1 text-center">{children}</span>
      {loading ? <Loader2 className="size-5 animate-spin" aria-label="Loading" /> : arrow && <ArrowRight className="size-5" aria-hidden />}
    </button>
  )
}
