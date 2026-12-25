import { useEffect } from 'react'
import { Navigate, useParams } from 'react-router-dom'
import { api } from '../../services/api'
import { useAuthStore } from '../../store/useAuthStore'

const KEY = 'shopstock-invite'

/** The invite code kept for sign-up (from a share link someone opened). */
export function savedInvite(): string | undefined {
  try { return localStorage.getItem(KEY) ?? undefined } catch { return undefined }
}
export function clearInvite(): void {
  try { localStorage.removeItem(KEY) } catch { /* ignore */ }
}

/**
 * /join/<code>: someone opened a share link or scanned its QR code. The code
 * (encrypted, it names no one) is counted, kept for sign-up, and the person
 * goes on to create an account (or into the app if already signed in).
 */
export default function Join() {
  const { code = '' } = useParams()
  const user = useAuthStore((s) => s.user)
  const valid = /^[A-Za-z0-9_-]{48}$/.test(code)
  useEffect(() => {
    if (!valid || user) return
    try { localStorage.setItem(KEY, code) } catch { /* ignore */ }
    void api.post('/invite/open', { code }).catch(() => undefined)
  }, [code, valid, user])

  return <Navigate to={user ? '/' : '/register'} replace />
}
