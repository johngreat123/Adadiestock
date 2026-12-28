import { ChevronDown, ChevronUp, Plus } from 'lucide-react'
import { useState } from 'react'
import { BottomSheet } from '../../components/BottomSheet'
import { Field } from '../../components/Field'
import { TopBar } from '../../components/TopBar'
import { EmptyState, ErrorCard, Skeleton, TONE, tone } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { ApiError } from '../../services/api'
import { shop, type Category, type StarterCategory } from '../../services/shop'

export const ICONS = ['🧃', '🥤', '🍶', '🧊', '🥫', '🍞', '🍫', '🛒', '🧴', '🧼', '🫧', '💄', '🧽', '👶', '💊', '🪥', '👗', '👟', '📱', '🔌', '🏠', '✏️', '🎁', '📦']

/**
 * Categories: icon, colour, product count; move up/down to reorder; tap to
 * edit in a bottom sheet. Delete only works when the category is empty.
 */
export default function Categories() {
  const { data, error, loading, reload } = useApi(() => shop.categories(), [])
  const [editing, setEditing] = useState<Category | 'new' | null>(null)
  const [moveError, setMoveError] = useState<string | null>(null)
  const suggestions = useApi(() => shop.categorySuggestions(), [])
  const [adding, setAdding] = useState<string | null>(null)

  async function addSuggested(c: StarterCategory) {
    setAdding(c.name); setMoveError(null)
    try { await shop.createCategory({ name: c.name, icon: c.icon, colour: c.colour as Category['colour'], is_active: true }); await Promise.all([reload(), suggestions.reload()]) }
    catch (e) { setMoveError(e instanceof ApiError ? e.message : 'Could not add it.') }
    finally { setAdding(null) }
  }

  async function move(index: number, by: -1 | 1) {
    if (!data) return
    const ids = data.map((c) => c.id)
    const target = index + by
    if (target < 0 || target >= ids.length) return
    ;[ids[index], ids[target]] = [ids[target]!, ids[index]!]
    try {
      setMoveError(null)
      await shop.reorderCategories(ids)
      await reload()
    } catch (e) {
      setMoveError(e instanceof ApiError ? e.message : 'Could not reorder.')
      await reload()
    }
  }

  return (
    <>
      <TopBar title="Categories" refresh />
      <div className="px-5 pb-28">
        {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
        {moveError && <p role="alert" className="mb-3 rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{moveError}</p>}
        {loading && !data && <Skeleton className="h-72" />}
        {suggestions.data && suggestions.data.length > 0 && (
          <section aria-label="Suggested categories" className="mb-4 rounded-[22px] bg-cream-deep p-3">
            <p className="text-[14px] font-semibold">Suggested</p>
            <p className="text-[12.5px] text-muted">Tap one to add it. Or tap + to make your own.</p>
            <div className="mt-2 flex flex-wrap gap-2">
              {suggestions.data.map((c) => (
                <button key={c.name} type="button" disabled={adding !== null} onClick={() => void addSuggested(c)}
                  className="flex h-10 items-center gap-1.5 rounded-full bg-card px-3.5 text-[14px] font-medium shadow-soft disabled:opacity-60">
                  <span aria-hidden>{c.icon}</span>{c.name}{adding === c.name ? '…' : <Plus className="size-4 text-muted" />}
                </button>
              ))}
            </div>
          </section>
        )}
        {data && data.length === 0 && <EmptyState emoji="🗂️" title="No categories yet">Add categories to group your products.</EmptyState>}
        {data && data.length > 0 && (
          <ul className="flex flex-col gap-2.5">
            {data.map((c, i) => {
              const t = tone(c.colour)
              return (
                <li key={c.id} className={`flex items-center gap-3 rounded-[22px] bg-card p-3 shadow-soft ${c.is_active ? '' : 'opacity-60'}`}>
                  <button type="button" onClick={() => setEditing(c)} className="flex min-w-0 flex-1 items-center gap-3 text-left">
                    <span className={`grid size-12 shrink-0 place-items-center rounded-[16px] text-2xl ${t.bg}`}>{c.icon ?? '📦'}</span>
                    <span className="min-w-0">
                      <span className="block truncate font-medium">{c.name}</span>
                      <span className="text-[13px] text-muted">{c.products_count ?? 0} products{c.is_active ? '' : ' · hidden'}</span>
                    </span>
                  </button>
                  <div className="flex flex-col">
                    <button type="button" aria-label={`Move ${c.name} up`} disabled={i === 0} onClick={() => void move(i, -1)} className="grid h-7 w-10 place-items-center rounded-full disabled:opacity-25"><ChevronUp className="size-5" /></button>
                    <button type="button" aria-label={`Move ${c.name} down`} disabled={i === data.length - 1} onClick={() => void move(i, 1)} className="grid h-7 w-10 place-items-center rounded-full disabled:opacity-25"><ChevronDown className="size-5" /></button>
                  </div>
                </li>
              )
            })}
          </ul>
        )}
      </div>
      <button type="button" onClick={() => setEditing('new')} aria-label="Add category"
        className="float-above-nav fixed bottom-[100px] right-[max(20px,calc(50vw_-_var(--app-w)/2_+_20px))] z-20 grid size-14 place-items-center rounded-full bg-sun shadow-soft">
        <Plus className="size-6" strokeWidth={2} />
      </button>

      {editing && (
        <CategorySheet category={editing === 'new' ? null : editing} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); void reload(); void suggestions.reload() }} />
      )}
    </>
  )
}

export function CategorySheet({ category, onClose, onSaved }: { category: Category | null; onClose: () => void; onSaved: (saved?: Category) => void }) {
  const [name, setName] = useState(category?.name ?? '')
  const [icon, setIcon] = useState(category?.icon ?? ICONS[0]!)
  const [colour, setColour] = useState(category?.colour ?? 'sun')
  const [active, setActive] = useState(category?.is_active ?? true)
  const [error, setError] = useState<ApiError | null>(null)
  const [busy, setBusy] = useState(false)

  async function run(fn: () => Promise<unknown>) {
    setBusy(true)
    setError(null)
    try {
      const saved = await fn()
      onSaved(saved && typeof saved === 'object' && 'id' in saved ? (saved as Category) : undefined)
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong.'))
    } finally {
      setBusy(false)
    }
  }

  const body = { name, icon, colour, is_active: active }

  return (
    <BottomSheet open onClose={onClose} title={category ? 'Edit category' : 'New category'}>
      <Field label="Name" value={name} onChange={(e) => setName(e.target.value)} error={error?.field('name')} placeholder="e.g. Toiletries" />
      <p className="mb-2 ml-4 mt-4 text-[13px] font-medium text-muted">Icon</p>
      <div className="flex flex-wrap gap-2">
        {ICONS.map((i) => (
          <button key={i} type="button" aria-label={`Icon ${i}`} aria-pressed={icon === i} onClick={() => setIcon(i)}
            className={`grid size-11 place-items-center rounded-full text-xl ${icon === i ? 'bg-ink' : 'bg-card shadow-soft'}`}>{i}</button>
        ))}
      </div>
      <p className="mb-2 ml-4 mt-4 text-[13px] font-medium text-muted">Colour</p>
      <div className="flex flex-wrap gap-2">
        {Object.keys(TONE).map((c) => (
          <button key={c} type="button" aria-label={`Colour ${c}`} aria-pressed={colour === c} onClick={() => setColour(c)}
            className={`size-11 rounded-full ${TONE[c]!.bg} ${colour === c ? 'ring-2 ring-ink ring-offset-2 ring-offset-cream' : 'ring-1 ring-ink/10'}`} />
        ))}
      </div>
      <label className="mt-4 flex h-14 items-center justify-between rounded-full bg-card px-5 shadow-soft">
        <span className="font-medium">Show in shop</span>
        <input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} className="peer sr-only" />
        <span className="relative h-7 w-12 rounded-full bg-cream-deep transition peer-checked:bg-ink after:absolute after:left-1 after:top-1 after:size-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:after:translate-x-5" aria-hidden />
      </label>

      {error && Object.keys(error.errors).filter((k) => k !== 'products_count').length === 0 && (
        <p role="alert" className="mt-3 rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error.message}</p>
      )}

      <button type="button" disabled={busy} onClick={() => void run(() => (category ? shop.updateCategory(category.id, body) : shop.createCategory(body)))}
        className="mt-5 h-14 w-full rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-60">{busy ? 'Saving…' : 'Save'}</button>
      {category && (
        <button type="button" disabled={busy} onClick={() => void run(() => shop.deleteCategory(category.id))}
          className="mt-2 h-12 w-full rounded-full text-[14px] font-medium text-danger">Delete category</button>
      )}
    </BottomSheet>
  )
}
