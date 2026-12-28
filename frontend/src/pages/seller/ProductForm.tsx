import { useAuthStore } from '../../store/useAuthStore'
import { ask } from '../../components/AskDialog'
import { CategorySheet } from './Categories'
import { Barcode, Camera, ChevronDown, ImagePlus, Lock, Loader2, Package, Tag, X } from 'lucide-react'
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { BoxQty } from '../../components/BoxQty'
import { ConfirmSheet } from '../../components/ConfirmSheet'
import { Field } from '../../components/Field'
import { sameOrigin } from '../../components/ProductThumb'
import { TopBar } from '../../components/TopBar'
import { ErrorCard, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { money } from '../../lib/format'
import { ApiError } from '../../services/api'
import { shop, type Product, type ProductInput, type Unit } from '../../services/shop'

const UNITS: Unit[] = ['piece', 'bottle', 'sachet', 'cup', 'pack', 'carton', 'litre', 'gallon', 'kg', 'dozen']
const UNIT_LABEL: Record<Unit, string> = { piece: 'Piece', bottle: 'Bottle', sachet: 'Sachet', cup: 'Cup', pack: 'Pack', carton: 'Carton', litre: 'Litre', gallon: 'Gallon', kg: 'Kg', dozen: 'Dozen' }
/** Quick picks for the size: drinks often come small and large. */
const SIZES = ['Small', 'Medium', 'Large', '350 ml', '500 ml', '1 L', '1.5 L']
const MAX_PHOTOS = 3

interface FormState {
  name: string; brand: string; category_id: string; size: string; unit: Unit
  units_per_box: string; sku: string; barcode: string; selling_price: string; box_price: string
  cost: string; cost_per: 'piece' | 'box'; reorder_level: string; is_active: boolean
}

const EMPTY: FormState = {
  name: '', brand: '', category_id: '', size: '', unit: 'piece', units_per_box: '1',
  sku: '', barcode: '', selling_price: '', box_price: '', cost: '', cost_per: 'piece', reorder_level: '5', is_active: true,
}

/** Price text → pesewas (integer) for previews only; the server does the real maths. */
function pesewas(v: string): number {
  const [w = '0', f = ''] = v.split('.')
  return Number(w || 0) * 100 + Number((f + '00').slice(0, 2))
}

/**
 * Add / edit product, phone-first:
 * photo (optional — can be added now or later), name, price, pieces per box,
 * buying price per piece or per box, and — when adding — the stock you have
 * now in boxes or pieces (saved as an "Opening stock" goods receipt).
 */
export default function ProductForm() {
  const params = useParams()
  const id = params.id ? Number(params.id) : null
  const navigate = useNavigate()
  const categories = useApi(() => shop.categories(), [])
  const canCategories = useAuthStore((s) => s.can('categories.manage'))
  const [newCategory, setNewCategory] = useState(false)
  const existing = useApi(() => (id ? shop.product(id) : Promise.resolve(null)), [id])
  // "Add another size": a new product that starts as a copy of this one, without its size, prices or codes.
  const sizeOf = Number(useSearchParams()[0].get('size_of')) || null
  const original = useApi(() => (!id && sizeOf ? shop.product(sizeOf) : Promise.resolve(null)), [id, sizeOf])

  const [form, setForm] = useState<FormState>(EMPTY)
  const [product, setProduct] = useState<Product | null>(null)
  const [pendingPhotos, setPendingPhotos] = useState<File[]>([])
  const [opening, setOpening] = useState(0)
  const [openingMode, setOpeningMode] = useState<'box' | 'piece'>('box')
  const [moreOpen, setMoreOpen] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)
  const [busy, setBusy] = useState(false)
  const [confirmStock, setConfirmStock] = useState(false)
  const [uploading, setUploading] = useState(false)
  const fileRef = useRef<HTMLInputElement>(null)

  useEffect(() => {
    const p = existing.data
    if (!p) return
    setProduct(p)
    setForm({
      name: p.name, brand: p.brand ?? '', category_id: String(p.category_id),
      size: p.size ?? '', unit: p.unit, units_per_box: String(p.units_per_box ?? 1), sku: p.sku, barcode: p.barcode ?? '',
      selling_price: p.selling_price, box_price: p.box_price ?? '', cost: p.cost_price ?? '', cost_per: 'piece', reorder_level: String(p.reorder_level), is_active: p.is_active,
    })
  }, [existing.data])

  useEffect(() => {
    const p = original.data
    if (!p) return
    setForm((f) => ({
      ...f, name: p.name, brand: p.brand ?? '', category_id: String(p.category_id), unit: p.unit, units_per_box: String(p.units_per_box ?? 1),
      reorder_level: String(p.reorder_level), is_active: true, size: '', sku: '', barcode: '', selling_price: '', box_price: '', cost: '',
    }))
  }, [original.data])

  const askedCategory = useSearchParams()[0].get('category')
  useEffect(() => {
    setForm((f) => ({
      ...f,
      category_id: f.category_id || (askedCategory && categories.data?.some((c) => String(c.id) === askedCategory) ? askedCategory : '') || String(categories.data?.find((c) => c.is_active)?.id ?? ''),
    }))
  }, [categories.data])

  const set = <K extends keyof FormState>(key: K, value: FormState[K]) => setForm((f) => ({ ...f, [key]: value }))
  const err = (field: string) => error?.field(field)
  const perBox = Math.max(1, Number(form.units_per_box || 1))
  const previews = useMemo(() => pendingPhotos.map((f) => URL.createObjectURL(f)), [pendingPhotos])
  useEffect(() => () => previews.forEach((u) => URL.revokeObjectURL(u)), [previews])
  const photoCount = (product?.images?.length ?? 0) + pendingPhotos.length

  const costHint = form.cost && perBox > 1
    ? form.cost_per === 'box'
      ? `≈ ${money(String(Math.round(pesewas(form.cost) / perBox) / 100))} per piece`
      : `= ${money(String((pesewas(form.cost) * perBox) / 100))} per box`
    : null

  async function save(confirmDuplicate = false) {
    setConfirmStock(false)
    setBusy(true)
    setError(null)
    const body: ProductInput = {
      name: form.name, brand: form.brand || null, category_id: Number(form.category_id),
      size: form.size || null, unit: form.unit, units_per_box: perBox, barcode: form.barcode || null,
      selling_price: form.selling_price, box_price: perBox > 1 && form.box_price ? form.box_price : null, reorder_level: Number(form.reorder_level || 0), is_active: form.is_active,
      ...(form.cost_per === 'box' && perBox > 1 ? { cost_price_box: form.cost || null } : { cost_price: form.cost || null }),
      ...(form.sku ? { sku: form.sku } : {}),
      ...(!id && opening > 0 ? { opening_stock: opening } : {}),
      ...(confirmDuplicate ? { confirm_duplicate: true } : {}),
    }
    try {
      const saved = id ? await shop.updateProduct(id, body) : await shop.createProduct(body)
      // Photos picked before saving are uploaded now; a failed photo never loses the product.
      for (const file of pendingPhotos) {
        try { await shop.addImage(saved.id, file) } catch { /* can be added later from Edit */ }
      }
      navigate(`/products/${saved.id}`, { replace: true })
    } catch (e) {
      const apiErr = e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong.')
      if (apiErr.code === 'POSSIBLE_DUPLICATE' && await ask.confirm({ title: 'Already in your products?', body: apiErr.message, confirmLabel: 'Save anyway', cancelLabel: 'Check first' })) {
        setBusy(false)
        return save(true)
      }
      setError(apiErr)
      if (['sku', 'barcode', 'reorder_level'].some((f) => apiErr.field(f))) setMoreOpen(true)
    } finally {
      setBusy(false)
    }
  }

  async function pickPhoto(file: File) {
    if (!id) {
      setPendingPhotos((p) => [...p, file].slice(0, MAX_PHOTOS))
      return
    }
    setUploading(true)
    try {
      setProduct(await shop.addImage(id, file))
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Upload failed.'))
    } finally {
      setUploading(false)
    }
  }

  if (id && existing.loading) return (<><TopBar title="Edit product" /><div className="px-5"><Skeleton className="h-96" /></div></>)
  if (existing.error) return (<><TopBar title="Edit product" /><div className="px-5"><ErrorCard message={existing.error.message} /></div></>)

  return (
    <>
      <TopBar title={id ? 'Edit product' : original.data ? 'Add another size' : 'Add product'} />
      <form onSubmit={(e) => { e.preventDefault(); if (!id && opening > 0) setConfirmStock(true); else void save() }} noValidate className="flex flex-col gap-4 px-5 pb-32">
        {/* Photos: optional, now or later */}
        <div className="flex gap-2.5 overflow-x-auto pb-1">
          {product?.images?.map((img) => (
            <Photo key={img.id} src={sameOrigin(img.thumb_url)} onRemove={async () => setProduct(await shop.removeImage(id!, img.id))} />
          ))}
          {previews.map((src, i) => (
            <Photo key={src} src={src} onRemove={() => setPendingPhotos((p) => p.filter((_, j) => j !== i))} />
          ))}
          {photoCount < MAX_PHOTOS && (
            <button type="button" onClick={() => fileRef.current?.click()} disabled={uploading}
              className={`grid shrink-0 place-items-center rounded-[22px] border-2 border-dashed border-ink/20 text-muted ${photoCount === 0 ? 'h-28 w-full' : 'size-24'}`}>
              {uploading ? <Loader2 className="size-6 animate-spin" /> : (
                <span className="flex flex-col items-center gap-1 text-[13px]">
                  {photoCount === 0 ? <ImagePlus className="size-7" strokeWidth={1.5} /> : <Camera className="size-6" strokeWidth={1.5} />}
                  {photoCount === 0 ? 'Add photo (optional — you can add it later)' : 'Add'}
                </span>
              )}
            </button>
          )}
          <input ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp" className="hidden"
            onChange={(e) => { const f = e.target.files?.[0]; if (f) void pickPhoto(f); e.target.value = '' }} />
        </div>
        {err('image') && <p className="ml-5 text-[13px] text-danger">{err('image')}</p>}

        {!id && !original.data && (
          <Link to={`/products/new-sizes${askedCategory ? `?category=${askedCategory}` : ''}`} className="flex items-center justify-between gap-3 rounded-[20px] bg-sun px-4 py-3 text-[14px]">
            <span><b>Sold in more than one size?</b> Like Sobolo small and large: add all the sizes in one go.</span>
            <span className="shrink-0 font-semibold">Sizes →</span>
          </Link>
        )}
        <Field label="Product name" value={form.name} onChange={(e) => set('name', e.target.value)} error={err('name')} placeholder="e.g. Irish Spring Original" />
        <div className="grid grid-cols-2 gap-3">
          <Field label="Brand" value={form.brand} onChange={(e) => set('brand', e.target.value)} error={err('brand')} placeholder="Irish Spring" />
          <Field label="Size" value={form.size} onChange={(e) => set('size', e.target.value)} error={err('size')} placeholder={original.data ? 'e.g. Large' : 'e.g. Small, 500 ml'} />
        </div>
        {original.data && (
          <p className="-mt-1 rounded-2xl bg-sun px-4 py-2.5 text-[13.5px]">
            Another size of <b>{original.data.name}</b>{original.data.size ? ` (now: ${original.data.size})` : ''}. Give it its size and price. When selling, both sizes show on one card.
          </p>
        )}
        <div className="-mt-1 flex flex-wrap gap-1.5" role="group" aria-label="Quick sizes">
          {SIZES.map((sz) => (
            <button key={sz} type="button" onClick={() => set('size', sz)} aria-pressed={form.size === sz}
              className={`h-9 rounded-full px-3.5 text-[13px] font-medium ${form.size === sz ? 'bg-inverse text-white' : 'bg-card shadow-soft'}`}>{sz}</button>
          ))}
        </div>
        <div className="grid grid-cols-2 gap-3">
          <Select label="Category" value={form.category_id} onChange={(v) => set('category_id', v)} error={err('category_id')}
            options={(categories.data ?? []).filter((c) => c.is_active || String(c.id) === form.category_id).map((c) => ({ value: String(c.id), label: `${c.icon ?? ''} ${c.name}` }))} />
          {canCategories && (
            <button type="button" onClick={() => setNewCategory(true)} className="tap -mt-1 ml-4 self-start text-[14px] font-medium underline underline-offset-4">
              + New category
            </button>
          )}
          {newCategory && (
            <CategorySheet category={null} onClose={() => setNewCategory(false)}
              onSaved={(c) => { setNewCategory(false); void categories.reload(); if (c) set('category_id', String(c.id)) }} />
          )}
          <Select label="Sold as" value={form.unit} onChange={(v) => set('unit', v as Unit)} options={UNITS.map((u) => ({ value: u, label: UNIT_LABEL[u] }))} />
        </div>

        {/* Box / price block */}
        <section className="rounded-(--radius-card) bg-card p-4 shadow-soft">
          <p className="mb-3 flex items-center gap-2 font-semibold"><Package className="size-5" /> Box & price</p>
          <Field label="Pieces in one box (1 if not sold in boxes)" inputMode="numeric" value={form.units_per_box}
            onChange={(e) => set('units_per_box', e.target.value.replace(/\D/g, '').slice(0, 5))} error={err('units_per_box')} placeholder="1" />
          <p className="-mt-1 mb-2 ml-4 text-[12.5px] text-muted">
            Example: a box holds 12 → type <b>12</b> (5 such boxes = 60 pieces). Sold only one by one → <b>1</b>.
          </p>
          <Field className="mt-3" label="Selling price per piece (GHS)" inputMode="decimal" value={form.selling_price}
            onChange={(e) => set('selling_price', e.target.value.replace(/[^\d.]/g, ''))} error={err('selling_price')} placeholder="0.00" />
          {perBox > 1 && (
            <>
              <Field className="mt-3" label={`Selling price for a full box of ${perBox} (GHS, optional)`} inputMode="decimal" value={form.box_price}
                onChange={(e) => set('box_price', e.target.value.replace(/[^\d.]/g, ''))} error={err('box_price')}
                placeholder={form.selling_price ? `${(pesewas(form.selling_price) * perBox / 100).toFixed(2)} (= ${perBox} × piece price)` : '0.00'} />
              <p className="mt-1.5 ml-4 text-[12.5px] text-muted">
                Full boxes sell at this price, loose pieces at the piece price. Leave empty to charge {perBox} × the piece price.
              </p>
            </>
          )}
          <div className="mt-3">
            <div className="mb-2 ml-4 flex items-center justify-between">
              <span className="text-[13px] font-medium text-muted">Buying price (GHS)</span>
              {perBox > 1 && (
                <span className="flex rounded-full bg-cream-deep p-0.5 text-[12px] font-medium">
                  {(['piece', 'box'] as const).map((m) => (
                    <button key={m} type="button" onClick={() => set('cost_per', m)} aria-pressed={form.cost_per === m}
                      className={`h-7 rounded-full px-3 ${form.cost_per === m ? 'bg-card shadow-soft' : 'text-ink-soft'}`}>per {m}</button>
                  ))}
                </span>
              )}
            </div>
            <Field label="Buying price" hideLabel icon={Lock} inputMode="decimal" value={form.cost} placeholder="0.00"
              onChange={(e) => set('cost', e.target.value.replace(/[^\d.]/g, ''))} error={err('cost_price') ?? err('cost_price_box')} />
            <p className="mt-1.5 ml-4 text-[12.5px] text-muted">{costHint ? `${costHint} · ` : ''}Only you can see this.</p>
          </div>
        </section>

        {/* Stock in hand (create only) */}
        {!id && (
          <section className="rounded-(--radius-card) bg-sun p-4">
            <p className="font-semibold">Stock you have now</p>
            <p className="mb-3 text-[13px] text-ink-soft">Optional. Count what you have and it goes straight into stock.</p>
            <BoxQty label="Opening stock" pieces={opening} onChange={setOpening} perBox={perBox} mode={openingMode} onMode={setOpeningMode} />
            {err('opening_stock') && <p className="mt-1.5 ml-4 text-[13px] text-danger">{err('opening_stock')}</p>}
          </section>
        )}

        {/* Rarely used fields */}
        <button type="button" onClick={() => setMoreOpen((o) => !o)} aria-expanded={moreOpen}
          className="flex h-12 items-center justify-between rounded-full bg-card px-5 font-medium shadow-soft">
          More: barcode, SKU, reorder level
          <ChevronDown className={`size-5 transition ${moreOpen ? 'rotate-180' : ''}`} />
        </button>
        {moreOpen && (
          <>
            <div className="grid grid-cols-2 gap-3">
              <Field label="Barcode" icon={Barcode} inputMode="numeric" value={form.barcode} onChange={(e) => set('barcode', e.target.value)} error={err('barcode')} placeholder="Scan or type" />
              <Field label="SKU" icon={Tag} value={form.sku} onChange={(e) => set('sku', e.target.value.toUpperCase())} error={err('sku')} placeholder="Auto" />
            </div>
            <Field label="Reorder when stock is at or below (pieces)" inputMode="numeric" value={form.reorder_level}
              onChange={(e) => set('reorder_level', e.target.value.replace(/\D/g, ''))} error={err('reorder_level')} />
            <label className="flex h-14 items-center justify-between rounded-full bg-card px-5 shadow-soft">
              <span className="font-medium">Available for sale</span>
              <input type="checkbox" checked={form.is_active} onChange={(e) => set('is_active', e.target.checked)} className="peer sr-only" />
              <span className="relative h-7 w-12 rounded-full bg-cream-deep transition peer-checked:bg-ink after:absolute after:left-1 after:top-1 after:size-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:after:translate-x-5" aria-hidden />
            </label>
          </>
        )}

        {error && Object.keys(error.errors).length === 0 && error.code !== 'POSSIBLE_DUPLICATE' && (
          <p role="alert" className="rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error.message}</p>
        )}

        <ConfirmSheet open={confirmStock} title="Add product and stock?" confirmLabel="Yes, save" busy={busy}
          onCancel={() => setConfirmStock(false)} onConfirm={() => void save()}>
          <p className="font-medium">{form.name || 'New product'}</p>
          <p className="mt-1 text-[15px]">
            <span className="font-semibold">{opening} pieces</span> go into stock
            {perBox > 1 && opening >= perBox ? ` (${Math.floor(opening / perBox)} box${Math.floor(opening / perBox) > 1 ? 'es' : ''}${opening % perBox ? ` + ${opening % perBox}` : ''})` : ''}
.
          </p>
        </ConfirmSheet>

        <div className="safe-bottom fixed inset-x-0 bottom-0 z-30 mx-auto max-w-(--app-w) bg-gradient-to-t from-cream via-cream to-cream/0 px-5 pt-6">
          <button type="submit" disabled={busy} className="flex h-14 w-full items-center justify-center gap-2 rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-60">
            {busy && <Loader2 className="size-5 animate-spin" />} {busy ? 'Saving…' : 'Save Product'}
          </button>
        </div>
      </form>
    </>
  )
}

function Photo({ src, onRemove }: { src: string; onRemove: () => void }) {
  return (
    <div className="relative size-24 shrink-0 overflow-hidden rounded-[20px] bg-card shadow-soft">
      <img src={src} alt="" className="size-full object-cover" />
      <button type="button" aria-label="Remove photo" onClick={onRemove}
        className="absolute right-1 top-1 grid size-7 place-items-center rounded-full bg-inverse/70 text-white"><X className="size-4" /></button>
    </div>
  )
}

function Select({ label, value, onChange, options, error }: {
  label: string; value: string; onChange: (v: string) => void; options: { value: string; label: string }[]; error?: string
}): ReactNode {
  return (
    <label className="block">
      <span className="mb-2 ml-4 block text-[13px] font-medium text-muted">{label}</span>
      <select value={value} onChange={(e) => onChange(e.target.value)}
        className={`h-14 w-full appearance-none rounded-full px-5 text-base outline-none focus:bg-white focus:ring-2 focus:ring-ink ${error ? 'bg-danger-soft/60 ring-1 ring-danger' : 'bg-cream-deep'}`}>
        {options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
      </select>
      {error && <span className="mt-1.5 ml-5 block text-[13px] text-danger">{error}</span>}
    </label>
  )
}
