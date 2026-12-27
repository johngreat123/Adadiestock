import { LockKeyhole, RefreshCw, Store } from 'lucide-react'
import { useState, type FormEvent, type ReactNode } from 'react'
import { rememberShopName } from '../hooks/useShopName'
import { ApiError } from '../services/api'
import { authService } from '../services/auth'
import { useAuthStore } from '../store/useAuthStore'
import { Field } from './Field'

/**
 * Each person works in their own shop and sees only its products, stock and
 * sales. Someone without a shop names theirs here first; a shop support has
 * closed shows why, until it is opened again.
 */
export function ShopGate({ children }: { children: ReactNode }) {
  const user = useAuthStore((s) => s.user)
  if (!user || user.role === 'developer') return children
  if (user.needs_shop) return <CreateShop />
  if (user.shop?.hidden) return <ShopClosed reason={user.shop.hidden_reason} />
  return children
}

function Screen({ icon, title, children }: { icon: ReactNode; title: string; children: ReactNode }) {
  const logout = useAuthStore((s) => s.logout)
  return (
    <main className="grid min-h-dvh place-items-center bg-cream px-6">
      <div className="w-full max-w-[420px] text-center">
        <span className="mx-auto grid size-20 place-items-center rounded-[26px] bg-gradient-to-br from-[#FCEB8E] to-[#F39A5B] shadow-soft">{icon}</span>
        <h1 className="mt-6 text-[26px] font-semibold tracking-tight">{title}</h1>
        {children}
        <button type="button" onClick={() => void logout()} className="mt-5 block w-full text-[14px] font-medium text-ink-soft underline">Sign out</button>
      </div>
    </main>
  )
}

function CreateShop() {
  const user = useAuthStore((s) => s.user)
  const [name, setName] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)

  async function create(e: FormEvent) {
    e.preventDefault()
    setBusy(true); setError(null)
    try {
      const r = await authService.createShop(name.trim())
      if (r.user.shop) rememberShopName(r.user.shop.name)
      useAuthStore.setState({ user: r.user })
    } catch (err) {
      setError(err instanceof ApiError ? err : new ApiError(0, 'UNKNOWN', 'Could not create the shop. Try again.'))
      // Someone else's copy of this account already made it: just reload.
      if (err instanceof ApiError && err.code === 'SHOP_EXISTS') void useAuthStore.getState().refreshMe().catch(() => undefined)
    } finally { setBusy(false) }
  }

  return (
    <Screen icon={<Store className="size-10 text-ink" />} title="Create your shop">
      <p className="mt-3 text-[16px] text-ink-soft">Hello {user?.name.split(' ')[0]}! Give your shop a name. Your products, stock and sales are yours alone: nobody else sees them.</p>
      <form onSubmit={create} className="mt-6 flex flex-col gap-4 text-left">
        <Field label="Shop name (on receipts)" value={name} onChange={(e) => setName(e.target.value)} placeholder="e.g. Efua's Beauty Corner" maxLength={80} autoFocus required error={error?.field('name')} />
        {error && !error.field('name') && <p role="alert" className="rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error.message}</p>}
        <button type="submit" disabled={busy || name.trim().length < 2} className="h-14 rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-60">
          {busy ? 'Creating…' : 'Create my shop'}
        </button>
      </form>
    </Screen>
  )
}

function ShopClosed({ reason }: { reason: string | null }) {
  const refreshMe = useAuthStore((s) => s.refreshMe)
  const [busy, setBusy] = useState(false)
  return (
    <Screen icon={<LockKeyhole className="size-10 text-ink" />} title="Shop closed">
      <p className="mt-3 text-[16px] text-ink-soft">Support has closed this shop for now. Nothing in it is lost.</p>
      {reason && <p className="mt-2 rounded-2xl bg-sun px-4 py-3 text-[14.5px]">{reason}</p>}
      <button type="button" disabled={busy} onClick={() => { setBusy(true); void refreshMe().catch(() => undefined).finally(() => setBusy(false)) }}
        className="mt-7 inline-flex h-12 items-center gap-2 rounded-full bg-ink px-6 text-[15px] font-semibold text-white disabled:opacity-60">
        <RefreshCw className={`size-4 ${busy ? 'animate-spin' : ''}`} /> Try again
      </button>
    </Screen>
  )
}
