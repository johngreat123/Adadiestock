import { createPortal } from 'react-dom'
import { X } from 'lucide-react'
import { useEffect, type ReactNode } from 'react'

interface BottomSheetProps {
  open: boolean
  onClose: () => void
  title: string
  children: ReactNode
}

/** Slide-up sheet with a grab handle, closed by the backdrop, the X or Escape. */
export function BottomSheet({ open, onClose, title, children }: BottomSheetProps) {
  useEffect(() => {
    if (!open) return
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose()
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [open, onClose])

  if (!open) return null

  return createPortal((
    <div className="fixed inset-0 z-50 mx-auto flex max-w-[600px] flex-col justify-end" role="dialog" aria-modal="true" aria-label={title}>
      <button type="button" aria-label="Close" onClick={onClose} className="animate-fade absolute inset-0 bg-black/40" />
      <div className="animate-sheet safe-bottom relative rounded-t-[32px] bg-cream px-6 pt-3">
        <div className="mx-auto mb-4 h-1.5 w-10 rounded-full bg-ink/15" aria-hidden />
        <div className="mb-4 flex items-center justify-between">
          <h2 className="text-[22px] font-semibold tracking-tight">{title}</h2>
          <button type="button" onClick={onClose} aria-label="Close" className="tap -mr-2 grid place-items-center rounded-full">
            <X className="size-5" />
          </button>
        </div>
        {children}
      </div>
    </div>
  ), document.body)
}
