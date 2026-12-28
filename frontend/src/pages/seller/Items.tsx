import { useLayout, type Layout } from '../../lib/layout'
import { ArrowRight, Minus, Plus, ScanLine, Search } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { BarcodeScanner, cameraScanSupported } from '../../components/BarcodeScanner'
import { BottomSheet } from '../../components/BottomSheet'
import { ProductThumb } from '../../components/ProductThumb'
import { SyncStatus } from '../../components/SyncStatus'
import { FixedHead } from '../../components/FixedHead'
import { TopBar } from '../../components/TopBar'
import { CheckCircle, ChipButton, EmptyState, ErrorCard, Skeleton, StockPill } from '../../components/ui'
import { useApi, useDebounced } from '../../hooks/useApi'
import { money } from '../../lib/format'
import { ApiError } from '../../services/api'
import { applyHeld, cacheProducts, cachedLookup, cachedProducts } from '../../services/offlineDB'
import { shop, type Product } from '../../services/shop'
import { useAuthStore } from '../../store/useAuthStore'
import { cartTotal, useCartStore } from '../../store/useCartStore'
import CartSheet, { CartBody, type SaleDone } from './CartSheet'

/**
 * Items (POS) — reference "Items" screen: search + filter, category chips,
 * two-column product grid with check circles (selected card turns yellow),
 * yellow "+" and black "Create Sale →" action bar.
 */
export default function Items() {
  const navigate = useNavigate()
  const view = useLayout().product_view
  const canAddStock = useAuthStore((s) => s.can('goods.receive'))
  const [q, setQ] = useState('')
  const [categoryId, setCategoryId] = useState<number | null>(null)
  const [cartOpen, setCartOpen] = useState(false)
  const [scanOpen, setScanOpen] = useState(false)
  const search = useDebounced(q)

  const categories = useApi(() => shop.categories(true), [])
  // Online: server list (cached on the phone). Offline: the cached catalogue.
  const products = useApi(async () => {
    try {
      const r = await shop.products({ q: search, category_id: categoryId, per_page: 100 })
      void cacheProducts(r.items)
      const items = await applyHeld(r.items)
      useCartStore.getState().refreshProducts(items)
      return { ...r, items, offline: false }
    } catch (e) {
      if (e instanceof ApiError && e.status === 0) {
        const items = await cachedProducts({ q: search, category_id: categoryId })
        return { items, total: items.length, lastPage: 1, offline: true }
      }
      throw e
    }
  }, [search, categoryId])

  // Back to the app or this screen: fetch the stock again (it may have changed).
  useEffect(() => {
    const again = () => { if (document.visibilityState === 'visible') void products.reload() }
    document.addEventListener('visibilitychange', again)
    window.addEventListener('focus', again)
    return () => { document.removeEventListener('visibilitychange', again); window.removeEventListener('focus', again) }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [products.reload])

  const lines = useCartStore((s) => s.lines)
  const toggle = useCartStore((s) => s.toggle)
  const cart = Object.values(lines)
  const count = cart.reduce((n, l) => n + l.qty, 0)

  // Everything is shown so she can see what has run out, in stock first.
  // Out-of-stock cards (red) cannot be added to a sale; low stock is blue.
  const visible = useMemo(
    () => [...(products.data?.items ?? [])].sort((a, b) => Number(a.stock_on_hand === 0) - Number(b.stock_on_hand === 0)),
    [products.data],
  )
  // One drink in several sizes (same name and brand, e.g. Sobolo Small and
  // Large): one card; tapping it lets her choose the size.
  const entries = useMemo(() => groupSizes(visible), [visible])
  const [sizesOf, setSizesOf] = useState<Product[] | null>(null)
  const [notice, setNotice] = useState<string | null>(null)
  useEffect(() => {
    if (!notice) return
    const t = setTimeout(() => setNotice(null), 3500)
    return () => clearTimeout(t)
  }, [notice])
  const pick = (p: Product) => {
    if (p.stock_on_hand <= 0 && !lines[p.id]) {
      setNotice(`${p.name} is out of stock. Add stock before selling it.`)
      return
    }
    toggle(p)
  }

  const saleDone = (result: SaleDone) => {
    setCartOpen(false)
    void products.reload()
    navigate(result.offline ? `/sales/offline/${result.key}` : `/sales/${result.id}/receipt`)
  }

  return (
    <div className="wide:grid wide:grid-cols-[minmax(0,3fr)_minmax(340px,2fr)] wide:items-start">
    <div className="min-w-0">
      <FixedHead>
      <TopBar title="Items" refresh back={false} menu={<SyncStatus />} />
      <div className="px-5">
        {/* Search + filter (reference) */}
        <div className="flex gap-3">
          <label className="flex h-12 flex-1 items-center gap-3 rounded-full bg-cream-deep px-4 focus-within:bg-white focus-within:ring-2 focus-within:ring-ink">
            <Search className="size-5 text-muted" strokeWidth={1.75} aria-hidden />
            <input
              type="search"
              value={q}
              onChange={(e) => setQ(e.target.value)}
              placeholder="Search products…"
              aria-label="Search products"
              className="h-full min-w-0 flex-1 bg-transparent text-base outline-none"
            />
            <button type="button" onClick={() => setScanOpen(true)} aria-label="Scan or type a barcode" className="-mr-1 grid size-9 place-items-center rounded-full text-ink-soft">
              <ScanLine className="size-5" strokeWidth={1.75} />
            </button>
          </label>
        </div>

        {/* Category chips */}
        <div className="-mx-5 mt-3 flex gap-2 overflow-x-auto px-5 pb-1 [scrollbar-width:none]">
          <ChipButton active={categoryId === null} onClick={() => setCategoryId(null)}>All</ChipButton>
          {(categories.data ?? []).map((c) => (
            <ChipButton key={c.id} active={categoryId === c.id} onClick={() => setCategoryId(c.id)}>
              {c.icon} {c.name.split(' & ')[0]}
            </ChipButton>
          ))}
        </div>

        <p className="mt-3 text-[13px] text-muted">Tick what was sold, then tap <b className="text-ink">Create Sale</b>.</p>
        <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-[12px] text-ink-soft">
          <span className="flex items-center gap-1.5"><span className="size-3 rounded-full bg-sky-200 ring-2 ring-sky-500" aria-hidden />Low stock</span>
          <span className="flex items-center gap-1.5"><span className="size-3 rounded-full bg-danger-soft ring-2 ring-danger" aria-hidden />Out of stock (cannot be sold)</span>
        </p>

        {products.data?.offline && (
          <p className="mt-3 rounded-[18px] bg-inverse px-4 py-3 text-[13px] text-white">
            You are offline. Showing saved products — sales are kept on this phone and sent when you are back online.
          </p>
        )}
      </div>
      </FixedHead>

      <div className="px-5">
        {/* Grid */}
        <div className="mt-1">
          {products.error && <ErrorCard message={products.error.message} onRetry={() => void products.reload()} />}
          {products.loading && !products.data && (
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">{[0, 1, 2, 3].map((i) => <Skeleton key={i} className="h-[214px]" />)}</div>
          )}
          {products.data && visible.length === 0 && (
            <EmptyState emoji={q ? '🔎' : '📦'} title={q ? 'Not found' : 'No products yet'}
              action={canAddStock ? <button type="button" onClick={() => navigate('/receive/new')} className="tap rounded-full bg-inverse px-5 font-medium text-white">Add stock</button> : undefined}>
              {q ? 'Check the name, or add the product and its stock first.' : 'Add stock first. Products appear here once they are added.'}
            </EmptyState>
          )}
          <ul className={VIEW_GRID[view]}>
            {entries.map((e) => e.length === 1 ? (
              <li key={e[0]!.id}>
                <ProductCard view={view} product={e[0]!} qty={lines[e[0]!.id]?.qty ?? 0} onToggle={() => pick(e[0]!)} />
              </li>
            ) : (
              <li key={`sizes-${e[0]!.id}`}>
                <ProductCard view={view} product={sizesCard(e)} sizes={e} qty={e.reduce((n, x) => n + (lines[x.id]?.qty ?? 0), 0)} onToggle={() => setSizesOf(e)} />
              </li>
            ))}
          </ul>
        </div>
      </div>

    </div>

      {/* Tablet landscape: the sale stays open on the right (60 / 40 split). */}
      <aside aria-label="New sale" className="sticky top-0 hidden h-dvh flex-col border-l border-line bg-cream px-5 pt-[max(env(safe-area-inset-top),20px)] pb-5 wide:flex">
        <h2 className="mb-3 text-[22px] font-semibold tracking-tight">New sale</h2>
        <CartBody panel onDone={saleDone} />
      </aside>

      {notice && (
        <p role="alert" className="float-above-nav fixed inset-x-0 bottom-[160px] z-30 mx-auto w-[calc(100%-40px)] max-w-[400px] rounded-[18px] bg-danger px-4 py-3 text-center text-[14px] font-medium text-white shadow-soft">
          {notice}
        </p>
      )}

      {/* Action bar (reference: yellow "+" and black "Create Sale →") */}
      <div className="float-above-nav fixed inset-x-0 bottom-[88px] z-20 mx-auto flex max-w-(--app-w) items-center gap-3 px-5 wide:hidden">
        <button type="button" onClick={() => setCartOpen(true)} disabled={count === 0}
          className="flex h-14 flex-1 items-center justify-between rounded-full bg-inverse pl-7 pr-6 text-[17px] font-medium text-white shadow-[0_10px_30px_rgb(28_28_28/0.25)] transition active:scale-[0.99] disabled:bg-ink/60">
          <span className="flex-1 text-center">
            {count === 0 ? 'Create Sale' : `Create Sale · ${count} · ${money(cartTotal(cart))}`}
          </span>
          <ArrowRight className="size-5" />
        </button>
      </div>
      <div className="h-24 wide:hidden" aria-hidden />

      <CartSheet open={cartOpen} onClose={() => setCartOpen(false)} onDone={saleDone} />
      <SizeSheet sizes={sizesOf ? sizesOf.map((x) => visible.find((v) => v.id === x.id) ?? x) : null} onClose={() => setSizesOf(null)} />


      <ScanSheet open={scanOpen} onClose={() => setScanOpen(false)} onFound={(p) => {
        setScanOpen(false)
        if (!lines[p.id]) pick(p)
      }} />
    </div>
  )
}

/** Product card (reference): check circle + category top, photo, name, price, stock pill. Selected → yellow. */
/** How product cards are laid out (developer's Look & layout setting). */
const VIEW_GRID: Record<Layout['product_view'], string> = {
  grid: 'grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4',
  compact: 'grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6',
  large: 'grid grid-cols-1 gap-3 sm:grid-cols-2',
  list: 'grid grid-cols-1 gap-2 sm:grid-cols-2',
}

function ProductCard({ product, qty, onToggle, view, sizes }: { product: Product; qty: number; onToggle: () => void; view: Layout['product_view']; sizes?: Product[] }) {
  const out = product.stock_on_hand <= 0
  const low = !out && product.stock_status === 'low_stock'
  const selected = qty > 0
  // Yellow = in this sale, blue = low stock, red = out of stock (cannot be sold).
  const tone = selected ? 'bg-sun' : out ? 'bg-danger-soft ring-2 ring-danger' : low ? 'bg-sky-100 ring-2 ring-sky-500' : 'bg-card shadow-soft'
  const badge = selected ? (
    <span className="grid h-6 min-w-6 place-items-center rounded-full bg-inverse px-1.5 text-[12px] font-semibold text-white" aria-hidden>{qty}</span>
  ) : out ? (
    <span className="rounded-full bg-danger px-2 py-0.5 text-[11px] font-semibold text-white">Out</span>
  ) : low ? (
    <span className="rounded-full bg-sky-500 px-2 py-0.5 text-[11px] font-semibold text-white">Low</span>
  ) : <CheckCircle checked={false} />
  const label = sizes
    ? `${product.name}, ${sizes.length} sizes, ${priceText(sizes)}${selected ? `, ${qty} in sale` : ''}. Choose a size.`
    : `${product.name}, ${money(product.selling_price)}, ${out ? 'out of stock' : `${product.stock_on_hand} in stock`}${selected ? `, ${qty} in sale` : ''}`
  const price = sizes ? priceText(sizes) : `${money(product.selling_price)}${product.size ? ` · ${product.size}` : ''}`
  const base = `w-full text-left transition active:scale-[0.98] ${tone}`

  if (view === 'list' || view === 'large') {
    const big = view === 'large'
    return (
      <button type="button" onClick={onToggle} aria-disabled={out && !selected} aria-pressed={selected} aria-label={label}
        className={`${base} flex items-center gap-3 rounded-(--radius-card) ${big ? 'p-3' : 'px-3 py-2.5'}`}>
        <div className={`shrink-0 ${big ? 'w-28' : 'w-14'}`}><ProductThumb product={product} size={big ? 'md' : 'sm'} /></div>
        <div className="min-w-0 flex-1">
          <p className={`${big ? 'line-clamp-2 text-[17px]' : 'truncate text-[15px]'} font-medium leading-tight`}>{product.name}</p>
          <p className="mt-0.5 truncate text-[13px] text-ink-soft">{price}</p>
          {big ? <div className="mt-2"><StockPill status={product.stock_status} qty={product.stock_on_hand} /></div>
            : <p className="text-[12px] text-muted">{out ? 'Out of stock' : `${product.stock_on_hand} in stock`}</p>}
        </div>
        <div className="shrink-0">{badge}</div>
      </button>
    )
  }

  if (view === 'compact') {
    return (
      <button type="button" onClick={onToggle} aria-disabled={out && !selected} aria-pressed={selected} aria-label={label}
        className={`${base} relative flex flex-col rounded-(--radius-card) p-2`}>
        <span className="absolute right-1.5 top-1.5 z-10">{badge}</span>
        <div className="[&>div]:h-[72px]"><ProductThumb product={product} /></div>
        <p className="mt-2 line-clamp-2 min-h-[32px] text-[12.5px] font-medium leading-tight">{product.name}</p>
        <p className="mt-0.5 truncate text-[11.5px] text-ink-soft">{sizes ? `${sizes.length} sizes` : money(product.selling_price)}</p>
        <p className="text-[11px] text-muted">{out ? 'Out' : `${product.stock_on_hand} left`}</p>
      </button>
    )
  }

  return (
    <button
      type="button"
      onClick={onToggle}
      aria-disabled={out && !selected}
      aria-pressed={selected}
      aria-label={label}
      className={`${base} flex flex-col rounded-(--radius-card) p-3`}
    >
      <div className="flex items-center justify-between">
        {badge}
        <span className="truncate pl-2 text-[11.5px] text-muted">{sizes ? `${sizes.length} sizes` : product.category?.name.split(' & ')[0]}</span>
      </div>
      <div className="mt-2"><ProductThumb product={product} /></div>
      <p className="mt-3 line-clamp-2 min-h-[40px] text-[15px] font-medium leading-tight">{product.name}</p>
      <p className="mt-0.5 text-[13px] text-ink-soft">{price}</p>
      <div className="mt-2"><StockPill status={product.stock_status} qty={product.stock_on_hand} /></div>
    </button>
  )
}

/** Products that are one item in several sizes: same name and brand. Order kept. */
function groupSizes(items: Product[]): Product[][] {
  const groups = new Map<string, Product[]>()
  for (const p of items) {
    const key = `${p.name.trim().toLowerCase()}|${(p.brand ?? '').trim().toLowerCase()}`
    groups.set(key, [...(groups.get(key) ?? []), p])
  }
  // Smallest price first: Small, then Large.
  return [...groups.values()].map((g) => [...g].sort((a, b) => Number(a.selling_price) - Number(b.selling_price)))
}

/** The card for a group: the first size's photo, the stock of all sizes together. */
function sizesCard(g: Product[]): Product {
  const stock = g.reduce((n, p) => n + Math.max(0, p.stock_on_hand), 0)
  const first = g.find((p) => p.images?.length) ?? g[0]!
  return { ...first, stock_on_hand: stock, stock_status: stock <= 0 ? 'out_of_stock' : g.every((p) => p.stock_status !== 'in_stock') ? 'low_stock' : 'in_stock' } as Product
}

function priceText(sizes: Product[]): string {
  const prices = sizes.map((x) => Number(x.selling_price))
  const lo = Math.min(...prices), hi = Math.max(...prices)
  return lo === hi ? `${money(String(lo))} · ${sizes.length} sizes` : `${money(String(lo))} – ${money(String(hi))}`
}

/** Choose the size (and how many) of a drink sold in several sizes. */
function SizeSheet({ sizes, onClose }: { sizes: Product[] | null; onClose: () => void }) {
  const lines = useCartStore((s) => s.lines)
  const setLine = useCartStore((s) => s.setLine)
  const first = sizes?.[0]
  return (
    <BottomSheet open={!!sizes} onClose={onClose} title={first ? `${first.name}: choose a size` : 'Choose a size'}>
      {sizes && (
        <div className="flex flex-col gap-2 pb-2">
          {sizes.map((p) => {
            const qty = lines[p.id]?.qty ?? 0
            const out = p.stock_on_hand <= 0
            return (
              <div key={p.id} className={`flex items-center gap-3 rounded-[22px] p-3 ${qty > 0 ? 'bg-sun' : out ? 'bg-danger-soft' : 'bg-card shadow-soft'}`}>
                <div className="w-14 shrink-0"><ProductThumb product={p} size="sm" /></div>
                <div className="min-w-0 flex-1">
                  <p className="truncate text-[16px] font-semibold">{p.size || 'No size given'}</p>
                  <p className="text-[13.5px] text-ink-soft">{money(p.selling_price)} · {out ? <span className="font-medium text-danger">out of stock</span> : `${p.stock_on_hand} left`}</p>
                </div>
                {out && qty === 0 ? (
                  <span className="rounded-full bg-danger px-2.5 py-1 text-[12px] font-semibold text-white">Out</span>
                ) : qty === 0 ? (
                  <button type="button" onClick={() => setLine(p, 1)} aria-label={`Add ${p.size || p.name}`}
                    className="flex h-11 items-center gap-1 rounded-full bg-inverse px-4 text-[14px] font-medium text-white"><Plus className="size-4" /> Add</button>
                ) : (
                  <div className="flex items-center gap-1" role="group" aria-label={`${p.size || p.name}: ${qty} in the sale`}>
                    <button type="button" onClick={() => setLine(p, qty - 1)} aria-label="One less" className="grid size-11 place-items-center rounded-full bg-card shadow-soft"><Minus className="size-4" /></button>
                    <span className="w-8 text-center text-[17px] font-semibold" aria-live="polite">{qty}</span>
                    <button type="button" onClick={() => setLine(p, qty + 1)} disabled={qty >= p.stock_on_hand} aria-label="One more" className="grid size-11 place-items-center rounded-full bg-inverse text-white disabled:opacity-40"><Plus className="size-4" /></button>
                  </div>
                )}
              </div>
            )
          })}
          <button type="button" onClick={onClose} className="mt-2 h-14 rounded-full bg-inverse text-[16px] font-medium text-white">Done</button>
        </div>
      )}
    </BottomSheet>
  )
}

/**
 * Barcode entry. Bluetooth/USB scanners type the code and press Enter, so a
 * focused input works for them; camera scanning comes with the PWA phase.
 */
function ScanSheet({ open, onClose, onFound }: { open: boolean; onClose: () => void; onFound: (p: Product) => void }) {
  const [code, setCode] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const [camera, setCamera] = useState(false)

  async function find(value = code) {
    if (!value.trim()) return
    setBusy(true)
    setError(null)
    try {
      let product: Product | undefined
      try {
        product = await shop.lookup(value.trim())
      } catch (e) {
        if (!(e instanceof ApiError && e.status === 0)) throw e
        product = await cachedLookup(value)
        if (!product) throw new ApiError(404, 'NOT_FOUND', 'Not found')
      }
      setCode('')
      onFound(product)
    } catch (e) {
      setError(e instanceof ApiError && e.status === 404 ? 'No product with this barcode or SKU.' : 'Could not search. Try again.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <BottomSheet open={open} onClose={() => { setCamera(false); onClose() }} title="Scan barcode">
      {camera ? (
        <div className="mb-4">
          <BarcodeScanner onClose={() => setCamera(false)} onCode={(c) => { setCamera(false); setCode(c); void find(c) }} />
        </div>
      ) : cameraScanSupported() ? (
        <button type="button" onClick={() => setCamera(true)} className="mb-4 flex h-14 w-full items-center justify-center gap-2 rounded-full bg-sun font-medium">
          <ScanLine className="size-5" /> Scan with camera
        </button>
      ) : null}
      <form onSubmit={(e) => { e.preventDefault(); void find() }}>
        <label className="flex h-14 items-center gap-3 rounded-full bg-card px-5 ring-2 ring-ink">
          <ScanLine className="size-5" strokeWidth={1.75} aria-hidden />
          <input autoFocus inputMode="numeric" value={code} onChange={(e) => setCode(e.target.value)}
            placeholder="Scan or type barcode / SKU" aria-label="Barcode or SKU" className="h-full flex-1 bg-transparent text-base outline-none" />
        </label>
        {error && <p className="mt-2 ml-5 text-[13px] text-danger">{error}</p>}
        <button type="submit" disabled={busy} className="mt-5 h-14 w-full rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-60">
          {busy ? 'Searching…' : 'Add to sale'}
        </button>
      </form>
    </BottomSheet>
  )
}
