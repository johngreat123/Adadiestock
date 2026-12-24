import { X } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { useAuthStore } from '../store/useAuthStore'

/**
 * Top-left X on Sign in / Sign up: closes the form and goes back to looking
 * around the app with sample figures. Hidden once someone is signed in.
 */
export function CloseToTour() {
  const navigate = useNavigate()
  const signedIn = useAuthStore((s) => !!s.user)
  if (signedIn) return null
  return (
    <button
      type="button"
      onClick={() => navigate('/', { replace: true })}
      aria-label="Close and look around the app"
      className="tap grid size-11 shrink-0 place-items-center rounded-full bg-card shadow-soft"
    >
      <X className="size-5" strokeWidth={2} />
    </button>
  )
}
