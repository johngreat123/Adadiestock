import { CheckCircle2, Download, KeyRound, Loader2, MailCheck, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { useCountdown } from '../hooks/useCountdown'
import { api, ApiError } from '../services/api'
import { authService } from '../services/auth'
import { useAuthStore } from '../store/useAuthStore'
import { Field } from './Field'

const msg = (e: unknown) => (e instanceof ApiError ? ((e.code === 'VALIDATION_FAILED' && Object.values(e.errors)[0]?.[0]) || e.message) : 'Something went wrong. Try again.')

/**
 * The person's own account: confirm the email with a 6-digit code (a new
 * code each 30 seconds, counted down), download everything they have, or
 * close the account. The last two, and sending data by email, need the
 * confirmed email.
 */
export function AccountCard() {
  const user = useAuthStore((s) => s.user)
  const [code, setCode] = useState('')
  const [sentTo, setSentTo] = useState<string | null>(null)
  const [busy, setBusy] = useState<string | null>(null)
  const [note, setNote] = useState<{ ok: boolean; text: string } | null>(null)
  const [closing, setClosing] = useState(false)
  const [password, setPassword] = useState('')
  const [typed, setTyped] = useState('')
  const wait = useCountdown()
  if (!user || user.role === 'developer') return null
  const verified = !!user.email_verified

  async function act(key: string, fn: () => Promise<void>) {
    setBusy(key); setNote(null)
    try { await fn() } catch (e: unknown) {
      // Asked too soon: the server says how long to wait.
      if (e instanceof ApiError && e.code === 'CODE_JUST_SENT') wait.start(Number(e.errors.resend_in?.[0] ?? 30))
      setNote({ ok: false, text: msg(e) })
    } finally { setBusy(null) }
  }

  const send = () => act('send', async () => {
    const r = await authService.sendEmailCode()
    if (r.verified) { await useAuthStore.getState().refreshMe(); return }
    setSentTo(r.sent_to ?? user.email)
    wait.start(r.resend_in)
    if (r.local_code) setCode(r.local_code) // the developer's own computer only
    setNote({ ok: true, text: `Code sent to ${r.sent_to ?? user.email}. It works for ${r.minutes ?? 10} minutes. Check spam too.` })
  })
  const verify = () => act('verify', async () => {
    const r = await authService.verifyEmail(code)
    useAuthStore.setState({ user: r.user })
    setCode(''); setSentTo(null)
    setNote({ ok: true, text: 'Email confirmed.' })
  })
  const exportData = () => act('export', async () => {
    await api.download('/me/export', 'shopstock-my-data.json')
    setNote({ ok: true, text: 'Your data was downloaded.' })
  })
  const close = () => act('close', async () => {
    await authService.closeAccount(password)
    useAuthStore.getState().clear()
  })

  return (
    <section className="rounded-[28px] bg-card p-5 shadow-soft">
      <h2 className="flex items-center gap-2 text-[17px] font-semibold"><MailCheck className="size-5" /> My account</h2>

      {verified ? (
        <p className="mt-3 flex items-center gap-2 rounded-2xl bg-leaf px-3 py-2 text-[14px] text-leaf-ink"><CheckCircle2 className="size-4" /> {user.email} is confirmed.</p>
      ) : (
        <div className="mt-3 flex flex-col gap-3">
          <p className="rounded-2xl bg-sun px-3 py-2 text-[14px]">Confirm your email <b>{user.email}</b>. Until then you cannot send reports by email, download your data or close your account.</p>
          {sentTo && (
            <Field label="6-digit code from the email" icon={KeyRound} value={code} inputMode="numeric" autoComplete="one-time-code" maxLength={6}
              onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} />
          )}
          {sentTo && (
            <button type="button" disabled={busy !== null || code.length !== 6} onClick={() => void verify()}
              className="flex h-12 items-center justify-center gap-2 rounded-full bg-inverse text-[15px] font-medium text-white disabled:opacity-60">
              {busy === 'verify' && <Loader2 className="size-4 animate-spin" />} Confirm my email
            </button>
          )}
          <button type="button" disabled={busy !== null || wait.left > 0} onClick={() => void send()} aria-live="polite"
            className="flex h-12 items-center justify-center gap-2 rounded-full border border-line text-[15px] font-medium disabled:opacity-60">
            {busy === 'send' && <Loader2 className="size-4 animate-spin" />}
            {wait.left > 0 ? `Send a new code in ${wait.left} s` : sentTo ? 'Send a new code' : 'Email me a code'}
          </button>
        </div>
      )}

      <div className="mt-4 grid gap-2">
        <button type="button" disabled={busy !== null || !verified} onClick={() => void exportData()}
          className="flex h-12 items-center justify-center gap-2 rounded-full border border-line text-[15px] font-medium disabled:opacity-50">
          {busy === 'export' ? <Loader2 className="size-4 animate-spin" /> : <Download className="size-4" />} Download my data
        </button>
        {!closing ? (
          <button type="button" disabled={busy !== null || !verified} onClick={() => setClosing(true)}
            className="flex h-12 items-center justify-center gap-2 rounded-full text-[15px] font-medium text-danger disabled:opacity-50">
            <Trash2 className="size-4" /> Close my account
          </button>
        ) : (
          <div className="flex flex-col gap-3 rounded-2xl bg-danger-soft p-3">
            <p className="text-[14px] text-danger">This removes your account and your shop for good: products, stock, sales and credit sales. Download your data first if you want a copy.</p>
            <Field label="Your password" type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" />
            <Field label='Type DELETE to confirm' value={typed} onChange={(e) => setTyped(e.target.value)} autoCapitalize="characters" />
            <div className="grid grid-cols-2 gap-2">
              <button type="button" onClick={() => { setClosing(false); setPassword(''); setTyped('') }} className="h-12 rounded-full border border-line bg-card text-[15px] font-medium">Keep it</button>
              <button type="button" disabled={busy !== null || typed !== 'DELETE' || password.length < 1} onClick={() => void close()}
                className="flex h-12 items-center justify-center gap-2 rounded-full bg-danger text-[15px] font-medium text-white disabled:opacity-50">
                {busy === 'close' && <Loader2 className="size-4 animate-spin" />} Close for good
              </button>
            </div>
          </div>
        )}
      </div>

      {note && <p role="status" className={`mt-3 rounded-2xl px-3 py-2 text-[13.5px] ${note.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>{note.text}</p>}
    </section>
  )
}
