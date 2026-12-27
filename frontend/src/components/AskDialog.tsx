import { AlertTriangle, Check, Copy } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { create } from 'zustand'
import { BottomSheet } from './BottomSheet'

/*
 * The app's own pop-ups, used instead of the browser's alert(), confirm() and
 * prompt() (which look like a web page error on a phone). Call from anywhere:
 *
 *   if (await ask.confirm({ title: 'Archive this product?', body: '…', confirmLabel: 'Yes, archive' })) …
 *   const reason = await ask.text({ title: 'Close this shop?', label: 'Reason (optional)' })   // null = cancelled
 *   await ask.copy({ title: 'Temporary password', value: 'Abc12345' })
 *   await ask.notice({ title: 'Done', body: '…' })
 */

type Tone = 'ink' | 'danger'

type Request =
  | { kind: 'confirm'; title: string; body?: string; confirmLabel?: string; cancelLabel?: string; tone?: Tone; resolve: (v: boolean) => void }
  | { kind: 'text'; title: string; body?: string; label: string; placeholder?: string; mustMatch?: string; optional?: boolean; confirmLabel?: string; tone?: Tone; maxLength?: number; resolve: (v: string | null) => void }
  | { kind: 'copy'; title: string; body?: string; value: string; resolve: () => void }
  | { kind: 'notice'; title: string; body?: string; tone?: Tone; resolve: () => void }

type Opts<K extends Request['kind']> = Omit<Extract<Request, { kind: K }>, 'kind' | 'resolve'>

const useAsk = create<{ current: Request | null }>(() => ({ current: null }))

function open<T>(make: (resolve: (v: T) => void) => Request): Promise<T> {
  // A second question while one is open: the first one counts as "No".
  const prev = useAsk.getState().current
  if (prev) settle(prev)
  return new Promise<T>((resolve) => useAsk.setState({ current: make(resolve) }))
}

/** Close with the "cancel" answer. */
function settle(r: Request) {
  if (r.kind === 'confirm') r.resolve(false)
  else if (r.kind === 'text') r.resolve(null)
  else r.resolve()
}

export const ask = {
  confirm: (o: Opts<'confirm'>) => open<boolean>((resolve) => ({ kind: 'confirm', ...o, resolve })),
  text: (o: Opts<'text'>) => open<string | null>((resolve) => ({ kind: 'text', ...o, resolve })),
  copy: (o: Opts<'copy'>) => open<void>((resolve) => ({ kind: 'copy', ...o, resolve })),
  notice: (o: Opts<'notice'>) => open<void>((resolve) => ({ kind: 'notice', ...o, resolve })),
}

/** Mounted once in App. */
export function AskDialog() {
  const current = useAsk((s) => s.current)
  const [text, setText] = useState('')
  const [copied, setCopied] = useState(false)
  const input = useRef<HTMLInputElement>(null)
  useEffect(() => {
    setText(''); setCopied(false)
    if (current?.kind === 'text') setTimeout(() => input.current?.focus(), 250)
  }, [current])

  const close = () => { if (current) { useAsk.setState({ current: null }); settle(current) } }
  const done = <T,>(fn: () => T) => { useAsk.setState({ current: null }); fn() }

  if (!current) return null
  const tone = 'tone' in current ? current.tone : undefined
  const solid = tone === 'danger' ? 'bg-danger' : 'bg-inverse'
  const body = current.body && (
    <div className={`whitespace-pre-line rounded-(--radius-card) p-4 text-[15px] leading-relaxed ${tone === 'danger' ? 'bg-danger-soft text-danger' : 'bg-card shadow-soft text-ink-soft'}`}>
      {tone === 'danger' && <AlertTriangle className="mb-1.5 size-5" />}
      {current.body}
    </div>
  )

  return (
    <BottomSheet open onClose={close} title={current.title}>
      <div className="flex flex-col gap-3 pb-2">
        {body}

        {current.kind === 'confirm' && (
          <div className="mt-1 grid grid-cols-2 gap-2">
            <button type="button" onClick={close} className="h-14 rounded-full bg-cream-deep text-[16px] font-medium">{current.cancelLabel ?? 'No, go back'}</button>
            <button type="button" onClick={() => done(() => current.resolve(true))}
              className={`h-14 rounded-full text-[16px] font-medium text-white ${solid}`}>{current.confirmLabel ?? 'Yes'}</button>
          </div>
        )}

        {current.kind === 'text' && (() => {
          const ok = current.mustMatch !== undefined ? text.trim() === current.mustMatch.trim() : current.optional || text.trim() !== ''
          return (
            <form className="flex flex-col gap-3" onSubmit={(e) => { e.preventDefault(); if (ok) done(() => current.resolve(text.trim())) }}>
              <label className="flex flex-col gap-1.5">
                <span className="ml-4 text-[13px] font-medium text-ink-soft">{current.label}</span>
                <input ref={input} value={text} onChange={(e) => setText(e.target.value)} placeholder={current.placeholder} maxLength={current.maxLength ?? 200}
                  autoComplete="off" className="h-14 rounded-full bg-card px-5 text-[16px] outline-none focus:ring-2 focus:ring-ink" />
              </label>
              <div className="grid grid-cols-2 gap-2">
                <button type="button" onClick={close} className="h-14 rounded-full bg-cream-deep text-[16px] font-medium">Cancel</button>
                <button type="submit" disabled={!ok} className={`h-14 rounded-full text-[16px] font-medium text-white disabled:opacity-50 ${solid}`}>{current.confirmLabel ?? 'OK'}</button>
              </div>
            </form>
          )
        })()}

        {current.kind === 'copy' && (
          <>
            <p className="select-all break-all rounded-full bg-card px-5 py-4 text-center font-mono text-[19px] font-semibold tracking-wide shadow-soft">{current.value}</p>
            <div className="grid grid-cols-2 gap-2">
              <button type="button" onClick={() => void navigator.clipboard?.writeText(current.value).then(() => setCopied(true), () => undefined)}
                className="flex h-14 items-center justify-center gap-2 rounded-full bg-sun text-[16px] font-medium">
                {copied ? <><Check className="size-5" /> Copied</> : <><Copy className="size-5" /> Copy</>}
              </button>
              <button type="button" onClick={close} className="h-14 rounded-full bg-inverse text-[16px] font-medium text-white">Done</button>
            </div>
          </>
        )}

        {current.kind === 'notice' && (
          <button type="button" onClick={close} className={`mt-1 h-14 rounded-full text-[16px] font-medium text-white ${solid}`}>OK</button>
        )}
      </div>
    </BottomSheet>
  )
}
