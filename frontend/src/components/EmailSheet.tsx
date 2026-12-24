import { CheckCircle2, FileSpreadsheet, FileText, Loader2, Mail, Plus, X } from 'lucide-react'
import { useEffect, useState } from 'react'
import { BottomSheet } from './BottomSheet'
import { ApiError } from '../services/api'
import { mail, type EmailFile } from '../services/shop'
import { useAuthStore } from '../store/useAuthStore'

export interface EmailRequest {
  title: string
  files: EmailFile[]
  /** Which files can be ticked here. */
  choices: EmailFile[]
  from?: string
  until?: string
}

const LABEL: Record<EmailFile, { title: string; hint: string; pdf: boolean }> = {
  sales_pdf: { title: 'Sales report (PDF)', hint: 'With a sales-per-day chart', pdf: true },
  sales_csv: { title: 'Sales by day (Excel / CSV)', hint: 'Opens in Excel or Google Sheets', pdf: false },
  stock_pdf: { title: 'Stock list (PDF)', hint: 'Received, sold and remaining', pdf: true },
  stock_csv: { title: 'Stock list (Excel / CSV)', hint: 'Every product with totals', pdf: false },
}

/** Opens the email pop-up from anywhere (Reports, Stock). */
export function openEmailSheet(request: EmailRequest) {
  window.dispatchEvent(new CustomEvent('shopstock:email', { detail: request }))
}

/**
 * Send reports by email, inside the app: who to (your own email first),
 * which files, a short message. The server builds the files and sends them
 * from the shop's info mailbox. Buying prices go only to your own email.
 */
export function EmailSheet() {
  const me = useAuthStore((s) => s.user)
  const [req, setReq] = useState<EmailRequest | null>(null)
  const [to, setTo] = useState<string[]>([])
  const [draft, setDraft] = useState('')
  const [files, setFiles] = useState<EmailFile[]>([])
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [sent, setSent] = useState<string[] | null>(null)

  useEffect(() => {
    const open = (e: Event) => {
      const detail = (e as CustomEvent<EmailRequest>).detail
      setReq(detail)
      setFiles(detail.files)
      setTo(me?.email ? [me.email] : [])
      setDraft('')
      setMessage('')
      setError(null)
      setSent(null)
    }
    window.addEventListener('shopstock:email', open)
    return () => window.removeEventListener('shopstock:email', open)
  }, [me?.email])

  const valid = (v: string) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim())
  function add() {
    const v = draft.trim().toLowerCase()
    if (!valid(v) || to.includes(v) || to.length >= 5) return
    setTo([...to, v])
    setDraft('')
  }

  async function send() {
    if (!req) return
    const list = valid(draft) && !to.includes(draft.trim().toLowerCase()) ? [...to, draft.trim().toLowerCase()] : to
    if (list.length === 0) { setError('Add at least one email address.'); return }
    setBusy(true)
    setError(null)
    try {
      const r = await mail.export({ to: list, files, message: message.trim() || undefined, subject: req.title, from: req.from, until: req.until })
      setSent(r.to)
    } catch (e) {
      setError(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'Could not send. Check your connection and try again.')
    } finally {
      setBusy(false)
    }
  }

  const onlyMe = to.length > 0 && to.every((a) => a === me?.email?.toLowerCase())

  return (
    <BottomSheet open={req !== null} onClose={() => setReq(null)} title={sent ? 'Email sent' : 'Send by email'}>
      {sent ? (
        <div className="flex flex-col items-center gap-3 py-3 text-center">
          <CheckCircle2 className="size-14 animate-pop text-leaf-ink" strokeWidth={1.5} />
          <p className="text-[15px]">Sent to <b>{sent.join(', ')}</b>.</p>
          <p className="text-[13px] text-muted">It can take a minute to arrive. Ask them to check spam too.</p>
          <button type="button" onClick={() => setReq(null)} className="mt-2 h-13 w-full rounded-full bg-inverse py-4 font-medium text-white">Done</button>
        </div>
      ) : req && (
        <div className="flex flex-col gap-4">
          <div>
            <p className="mb-2 ml-1 text-[13px] font-medium text-muted">To (up to 5)</p>
            <div className="flex flex-wrap gap-2">
              {to.map((a) => (
                <span key={a} className="flex h-9 items-center gap-1.5 rounded-full bg-cream-deep pl-3.5 pr-1.5 text-[13.5px]">
                  {a === me?.email?.toLowerCase() ? `Me (${a})` : a}
                  <button type="button" aria-label={`Remove ${a}`} onClick={() => setTo(to.filter((x) => x !== a))} className="grid size-7 place-items-center rounded-full bg-card"><X className="size-3.5" /></button>
                </span>
              ))}
            </div>
            <div className="mt-2 flex h-12 items-center gap-2 rounded-full bg-cream-deep pl-4 pr-1.5">
              <Mail className="size-4 text-muted" />
              <input value={draft} onChange={(e) => setDraft(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); add() } }}
                type="email" inputMode="email" placeholder="supplier@example.com" aria-label="Add an email address" className="min-w-0 flex-1 bg-transparent outline-none" />
              <button type="button" onClick={add} disabled={!valid(draft)} className="flex h-9 items-center gap-1 rounded-full bg-inverse px-3 text-[13px] font-medium text-white disabled:opacity-40"><Plus className="size-4" /> Add</button>
            </div>
          </div>

          <div>
            <p className="mb-2 ml-1 text-[13px] font-medium text-muted">Files</p>
            <ul className="flex flex-col gap-2">
              {req.choices.map((f) => {
                const on = files.includes(f)
                const Icon = LABEL[f].pdf ? FileText : FileSpreadsheet
                return (
                  <li key={f}>
                    <button type="button" aria-pressed={on} onClick={() => setFiles(on ? files.filter((x) => x !== f) : [...files, f])}
                      className={`tap flex w-full items-center gap-3 rounded-[20px] p-3 text-left ring-2 ${on ? 'bg-sun ring-ink' : 'bg-card ring-transparent shadow-soft'}`}>
                      <Icon className="size-5" />
                      <span className="flex-1"><span className="block font-medium">{LABEL[f].title}</span><span className="block text-[12.5px] text-ink-soft">{LABEL[f].hint}</span></span>
                      <span className={`grid size-6 place-items-center rounded-full ${on ? 'bg-ink text-white' : 'bg-cream-deep'}`}>{on ? '✓' : ''}</span>
                    </button>
                  </li>
                )
              })}
            </ul>
          </div>

          <label className="block">
            <span className="mb-2 ml-1 block text-[13px] font-medium text-muted">Message (optional)</span>
            <textarea value={message} onChange={(e) => setMessage(e.target.value)} rows={3} maxLength={2000}
              placeholder="Hello, here is this week's stock." className="w-full rounded-[20px] bg-cream-deep p-4 outline-none focus:bg-card focus:ring-2 focus:ring-ink" />
          </label>

          <p className="text-[12.5px] text-muted">
            {onlyMe ? 'Only to you: buying prices and profit are included.' : 'Buying prices and profit are left out when you send to other people.'}
          </p>
          {error && <p role="alert" className="rounded-2xl bg-danger-soft px-4 py-3 text-[14px] text-danger">{error}</p>}
          <button type="button" onClick={() => void send()} disabled={busy || files.length === 0}
            className="flex h-14 items-center justify-center gap-2 rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-50">
            {busy ? <Loader2 className="size-5 animate-spin" /> : <Mail className="size-5" />} {busy ? 'Sending…' : 'Send email'}
          </button>
        </div>
      )}
    </BottomSheet>
  )
}
