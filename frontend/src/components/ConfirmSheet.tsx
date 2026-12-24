import { Loader2 } from 'lucide-react'
import type { ReactNode } from 'react'
import { BottomSheet } from './BottomSheet'

/**
 * "Are you sure?" pop-up before anything that changes stock or money
 * (creating a sale, adding goods to stock). Shows a short summary so the
 * owner can check before saying yes.
 */
export function ConfirmSheet({ open, title, children, confirmLabel, busy = false, onConfirm, onCancel, tone = 'ink' }: {
  open: boolean
  title: string
  children: ReactNode
  confirmLabel: string
  busy?: boolean
  onConfirm: () => void
  onCancel: () => void
  tone?: 'ink' | 'danger'
}) {
  return (
    <BottomSheet open={open} onClose={busy ? () => undefined : onCancel} title={title}>
      <div className="rounded-(--radius-card) bg-card p-4 shadow-soft">{children}</div>
      <div className="mt-4 grid grid-cols-2 gap-2">
        <button type="button" disabled={busy} onClick={onCancel} className="h-14 rounded-full bg-cream-deep text-[16px] font-medium">No, go back</button>
        <button type="button" disabled={busy} onClick={onConfirm}
          className={`flex h-14 items-center justify-center gap-2 rounded-full text-[16px] font-medium text-white disabled:opacity-60 ${tone === 'danger' ? 'bg-danger' : 'bg-ink'}`}>
          {busy && <Loader2 className="size-5 animate-spin" />} {confirmLabel}
        </button>
      </div>
    </BottomSheet>
  )
}
