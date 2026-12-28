import { Loader2, Plus, Trash2 } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { ask } from '../../components/AskDialog'
import { Field } from '../../components/Field'
import { TopBar } from '../../components/TopBar'
import { useApi } from '../../hooks/useApi'
import { money } from '../../lib/format'
import { ApiError } from '../../services/api'
import { shop, type Unit } from '../../services/shop'
import { useAuthStore } from '../../store/useAuthStore'
import { CategorySheet } from './Categories'

const UNITS: [Unit, string][] = [['bottle', 'Bottle'], ['sachet', 'Sachet'], ['cup', 'Cup'], ['piece', 'Piece'], ['pack', 'Pack'], ['carton', 'Carton'], ['litre', 'Litre'], ['gallon', 'Gallon'], ['kg', 'Kg'], ['dozen', 'Dozen']]
const QUICK = ['Small', 'Medium', 'Large', '350 ml', '500 ml', '1 L', '1.5 L']

type Row = { key: number; size: string; price: string; stock: string; cost: string }
let nextKey = 1
const row = (size = ''): Row => ({ key: nextKey++, size, price: '', stock: '', cost: '' })

/**
 * One product in several sizes, in one screen (e.g. Sobolo): the name,
 * category and how it is sold once, then a row for each size with its price
 * and how many she has now. Each size becomes its own product with its own
 * stock; on the Sell screen they show as one card with a size picker.
 */
export default function ProductSizes() {
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const canSeeCost = useAuthStore((s) => s.can('cost.view'))
  const canCategories = useAuthStore((s) => s.can('categories.manage'))
  const categories = useApi(() => shop.categories(), [])
  const [name, setName] = useState(params.get('name') ?? '')
  const [categoryId, setCategoryId] = useState(params.get('category') ?? '')
  const [unit, setUnit] = useState<Unit>((params.get('unit') as Unit) || 'bottle')
  const [rows, setRows] = useState<Row[]>(() => [row('Small'), row('Large')])
  const [newCategory, setNewCategory] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)

  useEffect(() => {
    if (!categoryId && categories.data?.length) setCategoryId(String(categories.data.find((c) => c.is_active)?.id ?? ''))
  }, [categories.data, categoryId])

  const set = (key: number, patch: Partial<Row>) => setRows((rs) => rs.map((r) => (r.key === key ? { ...r, ...patch } : r)))
  const filled = rows.filter((r) => r.size.trim() || r.price.trim())
  const ready = name.trim().length >= 2 && !!categoryId && filled.length > 0 && filled.every((r) => r.size.trim() && Number(r.price) >= 0 && r.price.trim() !== '')
  const totalPieces = filled.reduce((n, r) => n + (Number(r.stock) || 0), 0)
  const err = (k: string) => error?.errors[k]?.[0]
  const unitWord = UNITS.find(([u]) => u === unit)?.[1].toLowerCase() ?? 'piece'

  async function save(confirmDuplicate = false) {
    setBusy(true); setError(null)
    try {
      const made = await shop.createSizes({
        name: name.trim(), category_id: Number(categoryId), unit,
        sizes: filled.map((r) => ({ size: r.size.trim(), selling_price: r.price.trim(), opening_stock: Number(r.stock) || 0, ...(r.cost.trim() ? { cost_price: r.cost.trim() } : {}) })),
        ...(confirmDuplicate ? { confirm_duplicate: true } : {}),
      })
      navigate(made[0] ? `/products/${made[0].id}` : '/products', { replace: true })
    } catch (e) {
      const apiErr = e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong.')
      if (apiErr.code === 'POSSIBLE_DUPLICATE' && await ask.confirm({ title: 'Already in your products?', body: apiErr.message, confirmLabel: 'Save anyway', cancelLabel: 'Check first' })) {
        setBusy(false)
        return save(true)
      }
      setError(apiErr)
    } finally { setBusy(false) }
  }

  return (
    <>
      <TopBar title="Add in sizes" />
      <form className="flex flex-col gap-4 px-5 pb-32" onSubmit={(e) => { e.preventDefault(); if (ready && !busy) void save() }}>
        <p className="rounded-2xl bg-sun px-4 py-3 text-[14px]">
          For one drink or item in several sizes, like <b>Sobolo</b> small and large. Each size gets its own price and stock. When you sell, they show on one card.
        </p>

        <Field label="Product name" value={name} onChange={(e) => setName(e.target.value)} placeholder="e.g. Sobolo" error={err('name')} />
        <div className="grid grid-cols-2 gap-3">
          <label className="block">
            <span className="mb-2 ml-4 block text-[13px] font-medium text-muted">Category</span>
            <select value={categoryId} onChange={(e) => setCategoryId(e.target.value)} className="h-14 w-full appearance-none rounded-full bg-cream-deep px-5 text-base outline-none focus:bg-white focus:ring-2 focus:ring-ink">
              {(categories.data ?? []).filter((c) => c.is_active).map((c) => <option key={c.id} value={c.id}>{`${c.icon ?? ''} ${c.name}`}</option>)}
            </select>
            {err('category_id') && <span className="mt-1.5 ml-5 block text-[13px] text-danger">{err('category_id')}</span>}
          </label>
          <label className="block">
            <span className="mb-2 ml-4 block text-[13px] font-medium text-muted">Sold as</span>
            <select value={unit} onChange={(e) => setUnit(e.target.value as Unit)} className="h-14 w-full appearance-none rounded-full bg-cream-deep px-5 text-base outline-none focus:bg-white focus:ring-2 focus:ring-ink">
              {UNITS.map(([u, l]) => <option key={u} value={u}>{l}</option>)}
            </select>
          </label>
        </div>
        {canCategories && (
          <button type="button" onClick={() => setNewCategory(true)} className="-mt-2 ml-4 self-start text-[14px] font-medium underline underline-offset-4">+ New category</button>
        )}
        {categories.data && categories.data.length === 0 && <p className="-mt-2 ml-4 text-[13px] text-danger">Add a category first (e.g. Drinks).</p>}

        <section aria-label="Sizes" className="flex flex-col gap-3">
          <p className="ml-1 text-[15px] font-semibold">Sizes</p>
          {rows.map((r, i) => (
            <div key={r.key} className="rounded-[22px] bg-card p-3 shadow-soft">
              <div className="flex items-center gap-2">
                <input value={r.size} onChange={(e) => set(r.key, { size: e.target.value })} maxLength={50} placeholder="Size, e.g. Large" aria-label={`Size ${i + 1}`}
                  className={`h-12 min-w-0 flex-1 rounded-full px-4 text-[16px] font-medium outline-none focus:ring-2 focus:ring-ink ${err(`sizes.${i}.size`) ? 'bg-danger-soft/60' : 'bg-cream-deep'}`} />
                {rows.length > 1 && (
                  <button type="button" onClick={() => setRows((rs) => rs.filter((x) => x.key !== r.key))} aria-label={`Remove size ${r.size || i + 1}`}
                    className="grid size-11 shrink-0 place-items-center rounded-full bg-danger-soft text-danger"><Trash2 className="size-4" /></button>
                )}
              </div>
              <div className="mt-2 flex flex-wrap gap-1.5">
                {QUICK.map((q) => (
                  <button key={q} type="button" onClick={() => set(r.key, { size: q })} aria-pressed={r.size === q}
                    className={`h-8 rounded-full px-3 text-[12.5px] font-medium ${r.size === q ? 'bg-inverse text-white' : 'bg-cream-deep'}`}>{q}</button>
                ))}
              </div>
              <div className={`mt-2 grid gap-2 ${canSeeCost ? 'grid-cols-3' : 'grid-cols-2'}`}>
                <label className="block text-[12.5px] font-medium text-muted">
                  <span className="ml-3">Price per {unitWord}</span>
                  <input value={r.price} onChange={(e) => set(r.key, { price: e.target.value.replace(/[^\d.]/g, '') })} inputMode="decimal" placeholder="0.00"
                    className={`mt-1 h-12 w-full rounded-full px-4 text-[16px] text-ink outline-none focus:ring-2 focus:ring-ink ${err(`sizes.${i}.selling_price`) ? 'bg-danger-soft/60' : 'bg-cream-deep'}`} />
                </label>
                <label className="block text-[12.5px] font-medium text-muted">
                  <span className="ml-3">How many now</span>
                  <input value={r.stock} onChange={(e) => set(r.key, { stock: e.target.value.replace(/\D/g, '').slice(0, 7) })} inputMode="numeric" placeholder="0"
                    className="mt-1 h-12 w-full rounded-full bg-cream-deep px-4 text-[16px] text-ink outline-none focus:ring-2 focus:ring-ink" />
                </label>
                {canSeeCost && (
                  <label className="block text-[12.5px] font-medium text-muted">
                    <span className="ml-3">Cost each</span>
                    <input value={r.cost} onChange={(e) => set(r.key, { cost: e.target.value.replace(/[^\d.]/g, '') })} inputMode="decimal" placeholder="optional"
                      className="mt-1 h-12 w-full rounded-full bg-cream-deep px-4 text-[16px] text-ink outline-none focus:ring-2 focus:ring-ink" />
                  </label>
                )}
              </div>
              {(err(`sizes.${i}.size`) || err(`sizes.${i}.selling_price`)) && <p className="mt-1.5 ml-3 text-[13px] text-danger">{err(`sizes.${i}.size`) ?? err(`sizes.${i}.selling_price`)}</p>}
              {r.price && Number(r.stock) > 0 && <p className="mt-1.5 ml-3 text-[12.5px] text-muted">{r.stock} × {money(r.price)} = {money(String(Number(r.stock) * Number(r.price)))} worth</p>}
            </div>
          ))}
          {rows.length < 10 && (
            <button type="button" onClick={() => setRows((rs) => [...rs, row()])}
              className="flex h-12 items-center justify-center gap-2 rounded-full border-2 border-dashed border-ink/20 text-[15px] font-medium text-ink-soft"><Plus className="size-5" /> Add a size</button>
          )}
          <p className="ml-1 text-[12.5px] text-muted">Leave “How many now” empty if you will add stock later. Photos and barcodes: open each size after saving.</p>
        </section>

        {error && Object.keys(error.errors).length === 0 && <p role="alert" className="rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error.message}</p>}
        <p className="text-center text-[13px] text-muted">Only one size? <Link to="/products/new" className="font-medium underline underline-offset-4">Add a single product</Link></p>

        <div className="float-above-nav fixed inset-x-0 bottom-[88px] z-20 mx-auto max-w-(--app-w) px-5">
          <button type="submit" disabled={!ready || busy}
            className="flex h-14 w-full items-center justify-center gap-2 rounded-full bg-inverse text-[17px] font-medium text-white shadow-[0_10px_30px_rgb(28_28_28/0.25)] disabled:opacity-50">
            {busy && <Loader2 className="size-5 animate-spin" />}
            {busy ? 'Saving…' : `Save ${filled.length || ''} size${filled.length === 1 ? '' : 's'}${totalPieces ? ` · ${totalPieces} in stock` : ''}`.replace('  ', ' ')}
          </button>
        </div>
      </form>
      {newCategory && (
        <CategorySheet category={null} onClose={() => setNewCategory(false)}
          onSaved={(c) => { setNewCategory(false); void categories.reload(); if (c) setCategoryId(String(c.id)) }} />
      )}
    </>
  )
}
