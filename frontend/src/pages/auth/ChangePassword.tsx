import { useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { Field } from '../../components/Field'
import { PrimaryButton } from '../../components/PrimaryButton'
import { TopBar } from '../../components/TopBar'
import { ApiError } from '../../services/api'
import { authService } from '../../services/auth'
import { useAuthStore } from '../../store/useAuthStore'

/**
 * Used after a password reset (forced) and from Settings (voluntary).
 */
export default function ChangePassword() {
  const user = useAuthStore((s) => s.user)
  const setUser = useAuthStore((s) => s.setUser)
  const logout = useAuthStore((s) => s.logout)
  const navigate = useNavigate()
  const forced = user?.must_change_password ?? false

  const [current, setCurrent] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [error, setError] = useState<ApiError | null>(null)
  const [busy, setBusy] = useState(false)

  async function submit(event: FormEvent) {
    event.preventDefault()
    setBusy(true)
    setError(null)
    try {
      setUser(await authService.changePassword(current, password, confirmation))
      navigate('/', { replace: true })
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong.'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="mx-auto min-h-dvh max-w-[560px]">
      <TopBar title="New password" back={!forced} />
      <form onSubmit={submit} noValidate className="flex flex-col gap-5 px-6 pb-8">
        {forced && (
          <div className="rounded-(--radius-card) bg-sun p-5">
            <p className="font-semibold">Choose your own password</p>
            <p className="mt-1 text-sm text-ink-soft">
              You signed in with a temporary password. Set a new one to continue.
            </p>
          </div>
        )}
        {error && Object.keys(error.errors).length === 0 && (
          <div role="alert" className="rounded-(--radius-field) bg-danger-soft px-4 py-3 text-sm text-danger">
            {error.message}
          </div>
        )}
        <Field label={forced ? 'Temporary password' : 'Current password'} type="password" autoComplete="current-password"
          value={current} onChange={(e) => setCurrent(e.target.value)} error={error?.field('current_password')} />
        <Field label="New password" type="password" autoComplete="new-password"
          value={password} onChange={(e) => setPassword(e.target.value)} error={error?.field('password')} />
        <Field label="Repeat new password" type="password" autoComplete="new-password"
          value={confirmation} onChange={(e) => setConfirmation(e.target.value)} />
        <p className="text-sm text-muted">At least 8 characters, with upper- and lower-case letters and a number.</p>

        <PrimaryButton loading={busy} className="mt-4">Save password</PrimaryButton>
        {forced && (
          <button type="button" onClick={() => void logout()} className="tap text-sm font-medium text-muted">
            Sign out
          </button>
        )}
      </form>
    </div>
  )
}
