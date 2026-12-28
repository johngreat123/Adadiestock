import { clearInvite, savedInvite } from './Join'
import { ghanaPhone, PHONE_MESSAGE, phoneHint, typePhone } from '../../lib/phone'
import { ArrowLeft, ArrowRight, CircleCheck, CircleX, Eye, EyeOff, Loader2, Lock, Mail, Phone, ShieldAlert, Store, User } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { Field } from '../../components/Field'
import { CloseToTour } from '../../components/CloseToTour'
import { Logo } from '../../components/Logo'
import { Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { rememberShopName } from '../../hooks/useShopName'
import { ApiError } from '../../services/api'
import { authService, type RegisterInput } from '../../services/auth'
import { useAuthStore } from '../../store/useAuthStore'

const EMPTY: RegisterInput = { shop: '', name: '', email: '', phone: '', password: '', password_confirmation: '' }

type StepKey = 'shop' | 'you' | 'login' | 'password'
const STEP_INFO: Record<StepKey, { title: string; hint: string; fields: (keyof RegisterInput)[] }> = {
  shop: { title: 'Your shop', hint: 'The name on receipts and reports.', fields: ['shop'] },
  you: { title: 'About you', hint: 'You can sign in with this phone number too.', fields: ['name', 'phone'] },
  login: { title: 'Your login', hint: 'You sign in with this email or your phone number.', fields: ['email'] },
  password: { title: 'Your password', hint: 'At least 8 characters, with a capital letter, a small letter and a number.', fields: ['password', 'password_confirmation'] },
}

/**
 * Sign-up in short steps. The first person creates the shop and is signed
 * in at once; anyone after that waits until support approves them.
 */
export default function Register() {
  const register = useAuthStore((s) => s.register)
  const navigate = useNavigate()
  const status = useApi(() => authService.signupStatus(), [])
  const [form, setForm] = useState(EMPTY)
  const [step, setStep] = useState(0)
  const [show, setShow] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)
  const [local, setLocal] = useState<Partial<Record<keyof RegisterInput, string>>>({})
  const [busy, setBusy] = useState(false)
  const [pendingName, setPendingName] = useState<string | null>(null)

  const s = status.data
  // Everyone names their own shop: each person has one and sees only it.
  const steps: StepKey[] = ['shop', 'you', 'login', 'password']
  const key = steps[Math.min(step, steps.length - 1)]!
  const last = step >= steps.length - 1
  const set = (k: keyof RegisterInput, v: string) => {
    setForm((f) => ({ ...f, [k]: v }))
    setLocal((l) => ({ ...l, [k]: undefined }))
  }
  const err = (k: keyof RegisterInput) => local[k] ?? error?.field(k)

  /** Quick checks before moving on; the server checks everything again. */
  function check(k: StepKey): boolean {
    const e: Partial<Record<keyof RegisterInput, string>> = {}
    if (k === 'shop' && form.shop.trim().length < 2) e.shop = 'Enter the shop name.'
    if (k === 'you' && form.name.trim().length < 2) e.name = 'Enter your name.'
    if (k === 'you' && !ghanaPhone(form.phone)) e.phone = PHONE_MESSAGE
    if (k === 'login' && !/^\S+@\S+\.\S+$/.test(form.email.trim())) e.email = 'Enter a valid email address.'
    if (k === 'password') {
      if (!/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/.test(form.password)) e.password = 'At least 8 characters, with a capital letter, a small letter and a number.'
      else if (form.password !== form.password_confirmation) e.password_confirmation = 'The two passwords are not the same.'
    }
    setLocal(e)
    return Object.keys(e).length === 0
  }

  async function submit(e: FormEvent) {
    e.preventDefault()
    if (busy || !check(key)) return
    if (!last) {
      setStep((n) => n + 1)
      return
    }
    setBusy(true)
    setError(null)
    try {
      const user = await register({ ...form, invite: savedInvite() })
      clearInvite()
      if (user) {
        if (form.shop.trim()) rememberShopName(form.shop.trim())
        navigate('/', { replace: true })
      } else {
        setPendingName(form.name.trim().split(' ')[0] ?? '')
      }
    } catch (x) {
      const apiErr = x instanceof ApiError ? x : new ApiError(0, 'UNKNOWN', 'Something went wrong. Please try again.')
      setError(apiErr)
      // Go back to the step with the problem.
      const bad = steps.findIndex((k) => STEP_INFO[k].fields.some((f) => apiErr.field(f)))
      if (bad >= 0) setStep(bad)
    } finally {
      setBusy(false)
    }
  }

  if (pendingName !== null) {
    return (
      <main className="safe-top safe-bottom mx-auto flex min-h-dvh max-w-[560px] flex-col items-center justify-center px-6 text-center">
        <span className="grid size-20 place-items-center rounded-full bg-leaf"><CircleCheck className="size-10 text-leaf-ink" strokeWidth={1.75} /></span>
        <h1 className="mt-6 text-[28px] font-semibold tracking-tight">Account created</h1>
        <p className="mt-2 max-w-[320px] text-[15px] text-ink-soft">
          Thank you{pendingName ? `, ${pendingName}` : ''}. Check your email, then sign in with your email and password.
        </p>
        <Link to="/login" replace className="mt-8 flex h-14 w-full max-w-[360px] items-center justify-center rounded-full bg-inverse text-[17px] font-medium text-white">Back to sign in</Link>
      </main>
    )
  }

  const banner = error && Object.keys(error.errors).length === 0 ? error.message : null
  const eye = (
    <button type="button" onClick={() => setShow((v) => !v)} aria-label={show ? 'Hide password' : 'Show password'}
      className="tap -mr-3 grid place-items-center rounded-full text-muted">
      {show ? <EyeOff className="size-5" strokeWidth={1.75} /> : <Eye className="size-5" strokeWidth={1.75} />}
    </button>
  )
  const info = STEP_INFO[key]

  return (
    <main className="safe-top mx-auto flex min-h-dvh max-w-[560px] flex-col px-6">
      <div className="flex h-12 items-center justify-between">
        <div className="flex items-center gap-3">
          <CloseToTour />
          <Logo className="size-9" />
        </div>
        <Link to="/login" className="tap flex items-center rounded-full bg-card px-4 text-[13px] font-medium shadow-soft">Sign in</Link>
      </div>

      <div className="mt-4">
        <p className="text-[16px] text-ink-soft">Welcome 👋 Set up your shop</p>
        <h1 className="mt-1 text-[34px] font-semibold leading-[1.05] tracking-[-0.03em]">Create your<br />account</h1>
      </div>

      {status.loading && !s && <Skeleton className="mt-6 h-80" />}
      {status.error && (
        <p role="alert" className="mt-6 rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">
          The server did not answer: {status.error.message}
        </p>
      )}

      {s && s.requirements.length > 0 && (
        <div role="alert" className="mt-5 rounded-[22px] bg-danger-soft p-4 text-[14px] text-danger">
          <p className="font-semibold">The server is not ready yet (tell support):</p>
          <ul className="mt-2 flex flex-col gap-1">
            {s.requirements.map((r) => <li key={r.label} className="flex items-center gap-2"><CircleX className="size-4 shrink-0" />{r.label}</li>)}
          </ul>
        </div>
      )}

      {s && (
        <form onSubmit={submit} noValidate className="-mx-6 mt-5 flex flex-1 flex-col rounded-t-[36px] bg-card px-6 pt-6 shadow-[0_-12px_40px_rgb(28_28_28/0.06)]">
          {/* Progress */}
          <div className="flex items-center gap-2" aria-label={`Step ${step + 1} of ${steps.length}`}>
            {steps.map((k, i) => (
              <span key={k} className={`h-1.5 flex-1 rounded-full ${i <= step ? 'bg-ink' : 'bg-cream-deep'}`} aria-hidden />
            ))}
          </div>
          <p className="mt-4 text-[13px] font-medium uppercase tracking-[0.08em] text-muted">Step {step + 1} of {steps.length}</p>
          <h2 className="mt-1 text-[22px] font-semibold tracking-tight">{info.title}</h2>
          <p className="mb-4 text-[14px] text-muted">{info.hint}</p>

          {banner && (
            <div role="alert" className="mb-4 flex items-start gap-3 rounded-[20px] bg-danger-soft px-4 py-3.5 text-[14px] text-danger">
              <ShieldAlert className="mt-0.5 size-5 shrink-0" strokeWidth={1.75} />
              <span>{banner}</span>
            </div>
          )}

          {/* Bot trap: hidden from people and screen readers. */}
          <input type="text" name="website" tabIndex={-1} autoComplete="off" aria-hidden="true" value={form.website ?? ''}
            onChange={(e) => set('website', e.target.value)} className="absolute -left-[9999px] h-px w-px opacity-0" />

          <div key={key} className="animate-rise flex flex-col gap-3">
            {key === 'shop' && (
              <Field label="Shop name" hideLabel icon={Store} placeholder="Shop name" autoFocus value={form.shop} onChange={(e) => set('shop', e.target.value)} error={err('shop')} />
            )}
            {key === 'you' && (
              <>
                <Field label="Your name" hideLabel icon={User} placeholder="Your full name" autoComplete="name" autoFocus value={form.name} onChange={(e) => set('name', e.target.value)} error={err('name')} />
                <Field label="Phone" hideLabel icon={Phone} type="tel" inputMode="tel" autoComplete="tel" placeholder="Phone number, e.g. 024 123 4567" value={form.phone} onChange={(e) => set('phone', typePhone(e.target.value))} error={err('phone') ?? phoneHint(form.phone) ?? undefined} />
              </>
            )}
            {key === 'login' && (
              <Field label="Email" hideLabel icon={Mail} type="email" inputMode="email" autoComplete="username" autoCapitalize="none" spellCheck={false} autoFocus
                placeholder="Email address" value={form.email} onChange={(e) => set('email', e.target.value)} error={err('email')} />
            )}
            {key === 'password' && (
              <>
                <Field label="Password" hideLabel icon={Lock} type={show ? 'text' : 'password'} autoComplete="new-password" placeholder="Choose a password" autoFocus
                  value={form.password} onChange={(e) => set('password', e.target.value)} error={err('password')} trailing={eye} />
                <Field label="Repeat password" hideLabel icon={Lock} type={show ? 'text' : 'password'} autoComplete="new-password" placeholder="Repeat the password"
                  value={form.password_confirmation} onChange={(e) => set('password_confirmation', e.target.value)} error={err('password_confirmation')} />
              </>
            )}
          </div>

          <div className="safe-bottom sticky bottom-0 mt-auto flex items-center gap-3 bg-card pt-5">
            {step > 0 && (
              <button type="button" onClick={() => { setLocal({}); setStep((n) => n - 1) }} aria-label="Previous step"
                className="grid size-14 shrink-0 place-items-center rounded-full bg-cream-deep transition active:scale-95">
                <ArrowLeft className="size-5" />
              </button>
            )}
            <button type="submit" disabled={busy || (s.first && !s.ready)}
              className="flex h-14 flex-1 items-center justify-between rounded-full bg-inverse pl-8 pr-6 text-[17px] font-medium text-white transition active:scale-[0.99] disabled:opacity-60">
              <span className="flex-1 text-center">{busy ? 'Creating…' : last ? 'Create account' : 'Next'}</span>
              {busy ? <Loader2 className="size-5 animate-spin" aria-hidden /> : <ArrowRight className="size-5" aria-hidden />}
            </button>
          </div>
        </form>
      )}
    </main>
  )
}
