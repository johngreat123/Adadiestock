import { FileSpreadsheet, Loader2, X } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { ApiError } from '../services/api'
import { shop } from '../services/shop'
import { useAuthStore } from '../store/useAuthStore'

/** What a new shop sells, and where that takes her first. */
const KINDS = [
  { emoji: '🧃', label: 'Drinks', hint: 'Sobolo, juice, water', category: { name: 'Drinks', icon: '🧃', colour: 'tangerine' }, sizes: true, unit: 'bottle' },
  { emoji: '🥫', label: 'Food & provisions', hint: 'Rice, oil, tins', category: { name: 'Food & provisions', icon: '🥫', colour: 'sun' }, sizes: false, unit: 'piece' },
  { emoji: '🍫', label: 'Snacks & sweets', hint: 'Biscuits, sweets', category: { name: 'Snacks & sweets', icon: '🍫', colour: 'rose' }, sizes: false, unit: 'piece' },
  { emoji: '🧼', label: 'Toiletries & beauty', hint: 'Soap, creams', category: { name: 'Toiletries', icon: '🧼', colour: 'sky' }, sizes: false, unit: 'piece' },
  { emoji: '👗', label: 'Clothes & fabrics', hint: 'Dresses, cloth', category: { name: 'Clothes & fabrics', icon: '👗', colour: 'lilac' }, sizes: true, unit: 'piece' },
  { emoji: '📦', label: 'Something else', hint: 'Any other goods', category: null, sizes: false, unit: 'piece' },
] as const

const dismissKey = (shopId: number | undefined) => `shopstock:get-started:${shopId ?? 0}`

/**
 * Home, while the shop has no products yet: "What do you sell?" picks the
 * category (made if she does not have it) and opens the right screen for her
 * first product: drinks and clothes in sizes, the rest one by one. Can be
 * closed; it does not come back for this shop.
 */
export function GetStartedCard({ products }: { products: number }) {
  const navigate = useNavigate()
  const canAdd = useAuthStore((s) => s.can('products.manage'))
  const shopId = useAuthStore((s) => s.user?.shop?.id)
  const [hidden, setHidden] = useState(() => localStorage.getItem(dismissKey(shopId)) === '1')
  const [busy, setBusy] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  if (!canAdd || products > 0 || hidden) return null

  async function choose(kind: (typeof KINDS)[number]) {
    setBusy(kind.label); setError(null)
    try {
      let categoryId: number | null = null
      if (kind.category) {
        const have = await shop.categories()
        const found = have.find((c) => c.name.toLowerCase() === kind.category.name.toLowerCase())
        categoryId = found ? found.id : (await shop.createCategory({ ...kind.category, is_active: true })).id
      }
      const q = new URLSearchParams()
      if (categoryId) q.set('category', String(categoryId))
      if (kind.sizes) q.set('unit', kind.unit)
      navigate(`${kind.sizes ? '/products/new-sizes' : '/products/new'}${q.size ? `?${q}` : ''}`)
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Something went wrong. Try again.')
    } finally { setBusy(null) }
  }

  const close = () => { localStorage.setItem(dismissKey(shopId), '1'); setHidden(true) }

  return (
    <section aria-label="Get started" className="relative mb-3 rounded-(--radius-card) bg-card p-4 shadow-soft">
      <button type="button" onClick={close} aria-label="Close get started" className="absolute top-3 right-3 grid size-9 place-items-center rounded-full text-muted"><X className="size-5" /></button>
      <p className="text-[13px] font-medium text-muted">Get started</p>
      <h2 className="mt-0.5 pr-10 text-[20px] font-semibold tracking-tight">What do you sell?</h2>
      <p className="mt-1 text-[14px] text-ink-soft">Choose one and add your first product with its price and how many you have.</p>
      <div className="mt-3 grid grid-cols-2 gap-2">
        {KINDS.map((k) => (
          <button key={k.label} type="button" disabled={busy !== null} onClick={() => void choose(k)}
            className="flex min-h-[64px] items-center gap-2.5 rounded-[18px] bg-cream-deep px-3 py-2.5 text-left transition active:scale-[0.98] disabled:opacity-60">
            <span className="text-2xl" aria-hidden>{busy === k.label ? <Loader2 className="size-6 animate-spin" /> : k.emoji}</span>
            <span className="min-w-0">
              <span className="block text-[14.5px] font-medium leading-tight">{k.label}</span>
              <span className="block truncate text-[12px] text-muted">{k.hint}</span>
            </span>
          </button>
        ))}
      </div>
      {error && <p role="alert" className="mt-2 text-[13.5px] text-danger">{error}</p>}
      <Link to="/products/import" className="mt-3 flex items-center justify-center gap-2 rounded-full border border-line py-2.5 text-[14px] font-medium">
        <FileSpreadsheet className="size-4" /> Have a list? Add many from Excel
      </Link>
    </section>
  )
}
