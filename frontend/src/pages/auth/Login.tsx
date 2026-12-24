import { ArrowRight, Eye, EyeOff, LifeBuoy, Loader2, Lock, Mail, Phone, ShieldAlert } from 'lucide-react'
import { useEffect, useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { CloseToTour } from '../../components/CloseToTour'
import { BottomSheet } from '../../components/BottomSheet'
import { Field } from '../../components/Field'
import { ForgotPasswordSheet } from '../../components/ForgotPasswordSheet'
import { Logo } from '../../components/Logo'
import { ShopHero } from '../../components/ShopHero'
import { ApiError } from '../../services/api'
import { authService } from '../../services/auth'
import { useAuthStore } from '../../store/useAuthStore'

/**
 * Mobile sign-in. Layout follows the reference screens: logo top-left, big
 * bold two-line title, a miniature of the Sales and Stock cards, pill inputs
 * like the Items search bar, and the yellow-circle + black-pill action bar
 * from "Create Sale →".
 */
export default function Login() {
  const login = useAuthStore((s) => s.login)
  const navigate = useNavigate()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)
  const [busy, setBusy] = useState(false)
  const [helpOpen, setHelpOpen] = useState(false)
  const [forgotOpen, setForgotOpen] = useState(false)
  const [shakeKey, setShakeKey] = useState(0)

  // A new shop has no owner yet: she creates her account instead.
  useEffect(() => {
    authService.signupStatus().then((s) => { if (s.first) navigate('/register', { replace: true }) }, () => {})
  }, [navigate])

  async function submit(event: FormEvent) {
    event.preventDefault()
    if (busy) return
    setBusy(true)
    setError(null)
    try {
      const user = await login(email, password)
      navigate(user.must_change_password ? '/change-password' : '/', { replace: true })
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong. Please try again.'))
      setShakeKey((k) => k + 1)
    } finally {
      setBusy(false)
    }
  }

  // Field errors go under the field; account-level errors in the banner.
  const banner = error && Object.keys(error.errors).length === 0 ? error.message : null
  const locked = error?.code === 'ACCOUNT_LOCKED' || error?.code === 'ACCOUNT_DISABLED'

  return (
    <main className="safe-top flex min-h-dvh flex-col overflow-x-hidden px-6">
      {/* Top bar: logo + help */}
      <div className="flex h-12 items-center justify-between">
        <div className="flex items-center gap-3">
          <CloseToTour />
          <Logo className="size-9" />
        </div>
        <button
          type="button"
          onClick={() => setHelpOpen(true)}
          className="tap flex items-center gap-1.5 rounded-full bg-card px-4 text-[13px] font-medium shadow-soft"
        >
          <LifeBuoy className="size-4" strokeWidth={2} /> Help
        </button>
      </div>

      {/* Greeting + title */}
      <div className="animate-rise mt-2 [@media(min-height:760px)]:mt-4">
        <p className="text-[15px] text-ink-soft">Welcome back 👋</p>
        <h1 className="mt-1 text-[30px] font-semibold leading-[1.04] tracking-[-0.03em] [@media(min-height:760px)]:text-[38px]">
          Sign in to <span className="whitespace-nowrap">ShopStock</span>
        </h1>
        <p className="mt-1.5 text-[14px] text-muted">Receive goods, sell them, see what is left.</p>
      </div>

      {/* Hero: always shown, scaled to the room the phone has */}
      <ShopHero className="animate-rise mt-3 h-[clamp(104px,calc(100dvh-540px),236px)] [animation-delay:80ms]" />

      {/* Form sheet rising from the bottom */}
      <form
        onSubmit={submit}
        noValidate
        className="animate-rise safe-bottom -mx-6 mt-4 flex flex-1 flex-col rounded-t-[36px] bg-card px-6 pt-5 shadow-[0_-12px_40px_rgb(28_28_28/0.06)] [animation-delay:140ms]"
      >
        <p className="mb-3 ml-1 text-[13px] font-medium uppercase tracking-[0.08em] text-muted">Your account</p>

        {banner && (
          <div
            key={shakeKey}
            role="alert"
            className={`animate-shake mb-4 flex items-start gap-3 rounded-[20px] px-4 py-3.5 text-[14px] ${
              locked ? 'bg-inverse text-white' : 'bg-danger-soft text-danger'
            }`}
          >
            <ShieldAlert className="mt-0.5 size-5 shrink-0" strokeWidth={1.75} />
            <span className="flex-1">
              {banner}
              {locked && (
                <button type="button" onClick={() => setHelpOpen(true)} className="mt-1 block font-semibold text-sun">
                  Get help
                </button>
              )}
            </span>
          </div>
        )}

        <div className="flex flex-col gap-3">
          <Field
            label="Email or phone number"
            hideLabel
            icon={/^[\d\s+()-]+$/.test(email) ? Phone : Mail}
            type="text"
            inputMode="email"
            autoComplete="username"
            autoCapitalize="none"
            autoCorrect="off"
            spellCheck={false}
            placeholder="Email or phone number"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            error={error?.field('login') ?? error?.field('email')}
            required
          />
          <Field
            label="Password"
            hideLabel
            icon={Lock}
            type={showPassword ? 'text' : 'password'}
            autoComplete="current-password"
            placeholder="Password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            error={error?.field('password')}
            required
            trailing={
              <button
                type="button"
                onClick={() => setShowPassword((v) => !v)}
                aria-label={showPassword ? 'Hide password' : 'Show password'}
                className="tap -mr-3 grid place-items-center rounded-full text-muted"
              >
                {showPassword ? <EyeOff className="size-5" strokeWidth={1.75} /> : <Eye className="size-5" strokeWidth={1.75} />}
              </button>
            }
          />
        </div>

        <button
          type="button"
          onClick={() => setForgotOpen(true)}
          className="tap -mr-2 mt-1 self-end px-2 text-[14px] font-medium text-ink-soft"
        >
          Forgot password?
        </button>
        <Link to="/register" className="tap -mt-1 flex items-center justify-center text-[14px] font-medium text-ink-soft">
          New here?&nbsp;<span className="font-semibold text-ink underline underline-offset-4">Create an account</span>
        </Link>

        {/* Action bar: yellow circle + black pill (reference: "+ / Create Sale →") */}
        <div className="mt-auto flex items-center gap-3 pt-3">
          <button
            type="button"
            onClick={() => setHelpOpen(true)}
            aria-label="Help signing in"
            className="grid size-14 shrink-0 place-items-center rounded-full bg-sun transition active:scale-95"
          >
            <LifeBuoy className="size-6" strokeWidth={1.75} />
          </button>
          <button
            type="submit"
            disabled={busy}
            className="flex h-14 flex-1 items-center justify-between rounded-full bg-inverse pl-8 pr-6 text-[17px] font-medium text-white transition active:scale-[0.99] disabled:opacity-70"
          >
            <span className="flex-1 text-center">{busy ? 'Signing in…' : 'Sign in'}</span>
            {busy ? <Loader2 className="size-5 animate-spin" aria-hidden /> : <ArrowRight className="size-5" aria-hidden />}
          </button>
        </div>
      </form>

      <ForgotPasswordSheet open={forgotOpen} onClose={() => setForgotOpen(false)} initial={email}
        onDone={(who) => { setEmail(who); setPassword(''); setError(null) }} />

      <BottomSheet open={helpOpen} onClose={() => setHelpOpen(false)} title="Trouble signing in?">
        <ul className="flex flex-col gap-3 pb-2">
          <HelpRow emoji="🔑" title="Forgot your password">
            Tap Forgot password? — we email you a 6-digit code to choose a new one. No email on your account? Support can reset it for you.
          </HelpRow>
          <HelpRow emoji="⏳" title="Account locked">
            After 5 wrong passwords the account locks for 15 minutes. Wait, or ask support to unlock it.
          </HelpRow>
        </ul>
        <Link to="/help" className="tap mt-3 flex h-12 w-full items-center justify-center gap-2 rounded-full bg-sun font-medium">
          How to use ShopStock (guide)
        </Link>
        <button
          type="button"
          onClick={() => setHelpOpen(false)}
          className="mt-4 flex h-14 w-full items-center justify-center rounded-full bg-inverse text-[17px] font-medium text-white"
        >
          Got it
        </button>
      </BottomSheet>
    </main>
  )
}

function HelpRow({ emoji, title, children }: { emoji: string; title: string; children: string }) {
  return (
    <li className="flex gap-4 rounded-[24px] bg-card p-4 shadow-soft">
      <span className="grid size-11 shrink-0 place-items-center rounded-full bg-cream-deep text-xl" aria-hidden>
        {emoji}
      </span>
      <div>
        <p className="font-semibold">{title}</p>
        <p className="mt-0.5 text-[14px] leading-snug text-muted">{children}</p>
      </div>
    </li>
  )
}
