import { Check, Eye, EyeOff, Loader2 } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useApi } from '../hooks/useApi'
import { ApiError } from '../services/api'
import { system } from '../services/shop'

const TAB_LABELS: Record<string, string> = { home: 'Home', stock: 'Stock', items: 'Items (selling)', sales: 'Sales' }

/** What each switch allows, in the shop's words. */
const PROCESS_LABELS: Record<string, { label: string; hint: string }> = {
  'products.view': { label: 'See products', hint: 'Product list and details' },
  'products.manage': { label: 'Add and edit products', hint: 'New products, photos, import' },
  'prices.change': { label: 'Change prices', hint: 'Piece, box and cost prices' },
  'cost.view': { label: 'See cost prices and profit', hint: 'Buying prices in reports' },
  'categories.manage': { label: 'Manage categories', hint: 'Add, rename, remove' },
  'goods.view': { label: 'See stock added', hint: 'Stock tab and history' },
  'goods.receive': { label: 'Add stock', hint: 'Count new goods in' },
  'sales.create': { label: 'Sell', hint: 'Items tab and Create Sale' },
  'sales.view': { label: 'See sales', hint: 'Sales tab and receipts' },
  'sales.return': { label: 'Returns and refunds', hint: 'Take items back' },
  'stock.adjust': { label: 'Correct stock', hint: 'Damage, stock count' },
  'reports.view': { label: 'Reports', hint: 'Charts, Excel and PDF' },
  'settings.manage': { label: 'Shop settings', hint: 'Shop name, currency' },
  'activity.view': { label: 'Activity log', hint: 'Who did what' },
}

/**
 * Developer only: switch processes on or off for the shop manager (checked
 * by the server, not just hidden) and hide bottom tabs.
 */
export function AccessCard() {
  const { data, error, reload } = useApi(() => system.access(), [])
  const [blocked, setBlocked] = useState<string[]>([])
  const [hidden, setHidden] = useState<string[]>([])
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<{ ok: boolean; text: string } | null>(null)

  useEffect(() => {
    if (data) { setBlocked(data.blocked); setHidden(data.hidden_tabs) }
  }, [data])

  const dirty = !!data && (JSON.stringify([...blocked].sort()) !== JSON.stringify([...data.blocked].sort()) || JSON.stringify([...hidden].sort()) !== JSON.stringify([...data.hidden_tabs].sort()))
  const flip = (list: string[], set: (v: string[]) => void, key: string) => set(list.includes(key) ? list.filter((k) => k !== key) : [...list, key])

  async function save() {
    setBusy(true)
    setNote(null)
    try {
      await system.updateAccess({ blocked, hidden_tabs: hidden })
      await reload()
      setNote({ ok: true, text: 'Saved. It applies the next time the shop manager opens the app.' })
    } catch (e) {
      setNote({ ok: false, text: e instanceof ApiError ? e.message : 'Could not save.' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="rounded-(--radius-card) bg-card p-5 shadow-soft">
      <h2 className="text-[18px] font-semibold">Shop manager access</h2>
      <p className="mt-1 text-[13px] text-muted">Choose what the shop manager can do. Switched-off processes are refused by the server too.</p>
      {error && <p className="mt-3 text-[14px] text-danger">{error.message}</p>}

      {data && (
        <>
          <p className="mt-5 text-[12px] font-semibold uppercase tracking-[0.08em] text-muted">Bottom tabs</p>
          <div className="mt-2 grid grid-cols-2 gap-2">
            {data.tabs.map((t) => {
              const shown = !hidden.includes(t)
              return (
                <button key={t} type="button" onClick={() => flip(hidden, setHidden, t)} aria-pressed={shown}
                  className={`flex h-12 items-center gap-2 rounded-full px-4 text-[14px] font-medium transition active:scale-[0.98] ${shown ? 'bg-inverse text-white' : 'bg-cream-deep text-ink-soft line-through'}`}>
                  {shown ? <Eye className="size-4" /> : <EyeOff className="size-4" />} {TAB_LABELS[t] ?? t}
                </button>
              )
            })}
          </div>

          <p className="mt-5 text-[12px] font-semibold uppercase tracking-[0.08em] text-muted">Processes</p>
          <ul className="mt-1 divide-y divide-line">
            {data.choices.map((p) => {
              const on = !blocked.includes(p)
              const info = PROCESS_LABELS[p] ?? { label: p, hint: '' }
              return (
                <li key={p}>
                  <button type="button" role="switch" aria-checked={on} onClick={() => flip(blocked, setBlocked, p)}
                    className="flex w-full items-center gap-3 py-3 text-left">
                    <span className="min-w-0 flex-1">
                      <span className="block text-[15px] font-medium">{info.label}</span>
                      <span className="block text-[12.5px] text-muted">{info.hint}</span>
                    </span>
                    <span className={`relative h-7 w-12 shrink-0 rounded-full transition ${on ? 'bg-leaf-ink' : 'bg-cream-deep'}`} aria-hidden>
                      <span className={`absolute top-0.5 grid size-6 place-items-center rounded-full bg-card shadow-soft transition-all ${on ? 'left-[22px]' : 'left-0.5'}`}>
                        {on && <Check className="size-3.5 text-leaf-ink" strokeWidth={3} />}
                      </span>
                    </span>
                  </button>
                </li>
              )
            })}
          </ul>

          {note && <p role="status" className={`mt-3 rounded-[16px] px-4 py-3 text-[14px] ${note.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>{note.text}</p>}
          <button type="button" onClick={() => void save()} disabled={!dirty || busy}
            className="mt-4 flex h-14 w-full items-center justify-center gap-2 rounded-full bg-inverse text-[16px] font-medium text-white transition disabled:opacity-40">
            {busy && <Loader2 className="size-5 animate-spin" />} {dirty ? 'Save access' : 'No changes'}
          </button>
        </>
      )}
    </section>
  )
}
