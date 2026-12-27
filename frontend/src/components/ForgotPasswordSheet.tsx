import { CheckCircle2, KeyRound, Loader2, Lock, Mail } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useCountdown } from '../hooks/useCountdown'
import { BottomSheet } from './BottomSheet'
import { Field } from './Field'
import { ApiError } from '../services/api'
import { authService } from '../services/auth'

type Step = 'ask' | 'code' | 'done'

/**
 * Forgot password, in three steps inside the sign-in screen:
 * 1. the account's email → a 6-digit code goes there (email only: no SMS),
 * 2. the code + a new password,
 * 3. done → sign in with the new password.
 */
export function ForgotPasswordSheet({ open, onClose, initial, onDone }: { open: boolean; onClose: () => void; initial: string; onDone: (login: string) => void }) {
  const [step, setStep] = useState<Step>('ask')
  // Email only: a phone number typed on the sign-in screen is not carried over.
  const [login, setLogin] = useState(initial.includes('@') ? initial : '')
  const [code, setCode] = useState('')
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)
  const [minutes, setMinutes] = useState(15)
  const wait = useCountdown()

  function close() {
    onClose()
    setTimeout(() => { setStep('ask'); setCode(''); setPassword(''); setConfirm(''); setError(null) }, 300)
  }

  async function run(fn: () => Promise<void>) {
    setBusy(true)
    setError(null)
    try { await fn() } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong. Please try again.'))
    } finally { setBusy(false) }
  }

  const sendCode = (e?: FormEvent) => {
    e?.preventDefault()
    if (wait.left > 0) return
    void run(async () => { const r = await authService.forgot(login.trim()); setMinutes(r.minutes); wait.start(r.resend_in ?? 30); setStep('code') })
  }
  const reset = (e: FormEvent) => {
    e.preventDefault()
    void run(async () => { await authService.reset(login.trim(), code.trim(), password, confirm); setStep('done') })
  }
  const err = (k: string) => error?.errors[k]?.[0]
  const banner = error && Object.keys(error.errors).length === 0 ? error.message : null

  return (
    <BottomSheet open={open} onClose={close} title={step === 'done' ? 'Password changed' : 'Reset your password'}>
      <ol className="mb-4 flex gap-1.5" aria-label="Steps">
        {(['ask', 'code', 'done'] as Step[]).map((s, i) => (
          <li key={s} className={`h-1.5 flex-1 rounded-full ${(['ask', 'code', 'done'] as Step[]).indexOf(step) >= i ? 'bg-ink' : 'bg-cream-deep'}`} />
        ))}
      </ol>

      {step === 'ask' && (
        <form onSubmit={sendCode} className="flex flex-col gap-4">
          <p className="text-[15px] text-ink-soft">Type the email on your account. We email you a 6-digit code to choose a new password.</p>
          <Field label="Your email" icon={Mail} type="email" inputMode="email" autoComplete="email" placeholder="you@example.com" value={login}
            onChange={(e) => setLogin(e.target.value)} required error={err('login')} />
          <p className="-mt-2 ml-4 text-[12.5px] text-muted">The code comes by email, not by SMS. No email on your account, or forgot which one? Ask support to reset your password.</p>
          {banner && <p className="text-[14px] text-danger">{banner}</p>}
          <Button busy={busy} disabled={!/^\S+@\S+\.\S+$/.test(login.trim())}>Email me a code</Button>
        </form>
      )}

      {step === 'code' && (
        <form onSubmit={reset} className="flex flex-col gap-4">
          <p className="rounded-2xl bg-sun px-4 py-3 text-[14.5px]">
            If <b>{login.trim()}</b> has an account, a code is on its way there. It works for {minutes} minutes. Check spam too.
          </p>
          <Field label="6-digit code" icon={KeyRound} value={code} inputMode="numeric" autoComplete="one-time-code" maxLength={6}
            onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} required error={err('code')} />
          <Field label="New password" icon={Lock} type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="new-password" required error={err('password')} />
          <Field label="Type it again" icon={Lock} type="password" value={confirm} onChange={(e) => setConfirm(e.target.value)} autoComplete="new-password" required />
          <p className="-mt-2 ml-4 text-[12.5px] text-muted">8+ characters with a capital letter, a small letter and a number.</p>
          {banner && <p className="text-[14px] text-danger">{banner}</p>}
          <Button busy={busy} disabled={code.length !== 6 || password.length < 8}>Save new password</Button>
          <button type="button" onClick={() => sendCode()} disabled={busy || wait.left > 0} aria-live="polite"
            className="tap text-[14px] font-medium text-ink-soft underline underline-offset-4 disabled:no-underline disabled:opacity-70">
            {wait.left > 0 ? `No email? You can ask for a new code in ${wait.left} s` : 'No email? Send a new code'}
          </button>
        </form>
      )}

      {step === 'done' && (
        <div className="flex flex-col items-center gap-3 py-2 text-center">
          <CheckCircle2 className="size-14 text-leaf-ink animate-pop" strokeWidth={1.5} />
          <p className="text-[15px] text-ink-soft">Your password was changed and other phones were signed out. Sign in with the new password.</p>
          <button type="button" onClick={() => { onDone(login.trim()); close() }}
            className="mt-2 flex h-14 w-full items-center justify-center rounded-full bg-inverse text-[17px] font-medium text-white">Sign in</button>
        </div>
      )}
    </BottomSheet>
  )
}

function Button({ busy, disabled, children }: { busy: boolean; disabled?: boolean; children: string }) {
  return (
    <button type="submit" disabled={busy || disabled}
      className="flex h-14 items-center justify-center gap-2 rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-50">
      {busy && <Loader2 className="size-5 animate-spin" />}{children}
    </button>
  )
}
