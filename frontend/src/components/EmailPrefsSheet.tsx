import { Loader2 } from 'lucide-react'
import { useEffect, useState } from 'react'
import { BottomSheet } from './BottomSheet'
import { Toggle } from './DeveloperTools'
import { mail, type EmailPrefs } from '../services/shop'

const ROWS: { key: keyof EmailPrefs; title: string; hint: string }[] = [
  { key: 'login_alert', title: 'Sign-in alerts', hint: 'An email each time someone signs in to your account' },
  { key: 'stock', title: 'Stock alerts', hint: 'When a product runs out' },
  { key: 'news', title: 'News from ShopStock', hint: 'New features and messages to everyone from support' },
]

/** More → Email & notifications: which emails this person gets. */
export function EmailPrefsSheet({ open, onClose }: { open: boolean; onClose: () => void }) {
  const [state, setState] = useState<{ email: string; prefs: EmailPrefs } | null>(null)
  const [saving, setSaving] = useState<keyof EmailPrefs | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (open) mail.prefs().then(setState, () => setError('Could not load. Check your connection.'))
  }, [open])

  async function flip(key: keyof EmailPrefs) {
    if (!state) return
    setSaving(key); setError(null)
    try { setState(await mail.updatePrefs({ [key]: !state.prefs[key] })) } catch { setError('Not saved. Check your connection.') } finally { setSaving(null) }
  }

  return (
    <BottomSheet open={open} onClose={onClose} title="Email & notifications">
      {state ? (
        <>
          <p className="mb-3 text-[14px] text-ink-soft">Emails go to <b>{state.email}</b>. Password codes are always sent when you ask for one.</p>
          <ul className="divide-y divide-line overflow-hidden rounded-[22px] bg-card shadow-soft">
            {ROWS.map((r) => (
              <li key={r.key} className="flex items-center gap-3 px-4 py-3.5">
                <span className="flex-1"><span className="block font-medium">{r.title}</span><span className="block text-[12.5px] text-muted">{r.hint}</span></span>
                {saving === r.key ? <Loader2 className="size-5 animate-spin" /> : <Toggle on={state.prefs[r.key]} onChange={() => void flip(r.key)} />}
              </li>
            ))}
          </ul>
          <p className="mt-3 text-[12.5px] text-muted">In-app notifications (the bell) always stay on.</p>
        </>
      ) : !error && <div className="grid h-32 place-items-center"><Loader2 className="size-6 animate-spin" /></div>}
      {error && <p className="mt-2 text-[14px] text-danger">{error}</p>}
    </BottomSheet>
  )
}
