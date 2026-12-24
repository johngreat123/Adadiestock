import { Check, Grid3x3, LayoutGrid, LayoutList, Loader2, RotateCcw, Rows3, Square } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import { useApi } from '../hooks/useApi'
import { applyLayout, DEFAULT_LAYOUT, type Layout } from '../lib/layout'
import { ApiError } from '../services/api'
import { system } from '../services/shop'
import { useAuthStore } from '../store/useAuthStore'

type Choice<K extends keyof Layout> = { value: Layout[K]; label: string; icon?: ReactNode; sample?: string }

const VIEWS: Choice<'product_view'>[] = [
  { value: 'grid', label: 'Grid', icon: <LayoutGrid className="size-4" /> },
  { value: 'large', label: 'Large', icon: <Rows3 className="size-4" /> },
  { value: 'compact', label: 'Compact', icon: <Grid3x3 className="size-4" /> },
  { value: 'list', label: 'List', icon: <LayoutList className="size-4" /> },
]
const CORNERS: Choice<'corners'>[] = [
  { value: 'round', label: 'Round' }, { value: 'soft', label: 'Soft' }, { value: 'square', label: 'Square' },
]
const STYLES: Choice<'card_style'>[] = [
  { value: 'shadow', label: 'Shadow' }, { value: 'outline', label: 'Outline' }, { value: 'flat', label: 'Flat' },
]
const FONTS: Choice<'font'>[] = [
  { value: 'inter', label: 'Modern', sample: "'Inter Variable', Inter, system-ui" },
  { value: 'system', label: 'Phone', sample: 'system-ui, -apple-system, Roboto' },
  { value: 'rounded', label: 'Rounded', sample: "ui-rounded, 'SF Pro Rounded', Nunito, system-ui" },
  { value: 'serif', label: 'Classic', sample: "ui-serif, Georgia, serif" },
]
const SIZES: Choice<'text_size'>[] = [
  { value: 'small', label: 'A', sample: '13px' }, { value: 'normal', label: 'A', sample: '15px' },
  { value: 'large', label: 'A', sample: '17px' }, { value: 'xlarge', label: 'A', sample: '19px' },
]
const SIZE_NAMES: Record<Layout['text_size'], string> = { small: 'Small', normal: 'Normal', large: 'Large', xlarge: 'Extra large' }
const RADIUS: Record<Layout['corners'], string> = { round: '22px', soft: '14px', square: '6px' }

/**
 * Developer only: how the app looks for everyone in the shop. Changes show
 * at once on this phone as a preview; Save sends them to every phone.
 */
export function LayoutCard() {
  const { data, error } = useApi(() => system.layout(), [])
  const [draft, setDraft] = useState<Layout>(DEFAULT_LAYOUT)
  const [saved, setSaved] = useState<Layout>(DEFAULT_LAYOUT)
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<{ ok: boolean; text: string } | null>(null)

  useEffect(() => { if (data) { setDraft(data.layout); setSaved(data.layout) } }, [data])
  // Leaving the page without saving puts the saved look back.
  useEffect(() => () => applyLayout(useAuthStore.getState().user?.layout ?? undefined), [])

  function set<K extends keyof Layout>(key: K, value: Layout[K]) {
    const next = { ...draft, [key]: value }
    setDraft(next)
    setNote(null)
    applyLayout(next, false) // preview
  }

  const changed = JSON.stringify(draft) !== JSON.stringify(saved)

  async function save() {
    setBusy(true)
    try {
      const res = await system.updateLayout(draft)
      setSaved(res.layout)
      applyLayout(res.layout)
      void useAuthStore.getState().refreshMe().catch(() => undefined)
      setNote({ ok: true, text: 'Saved. Every phone gets the new look straight away.' })
    } catch (e) {
      setNote({ ok: false, text: e instanceof ApiError ? e.message : 'Could not save. Try again.' })
    } finally {
      setBusy(false)
    }
  }

  if (error) return null

  return (
    <section className="mt-4 rounded-(--radius-card) bg-card p-5 shadow-soft" aria-labelledby="layout-title">
      <div className="flex items-start justify-between gap-3">
        <div>
          <h2 id="layout-title" className="text-[18px] font-semibold">Look & layout</h2>
          <p className="text-[13px] text-muted">For everyone in the shop. Try options — this phone shows them at once.</p>
        </div>
        <button type="button" onClick={() => { setDraft(DEFAULT_LAYOUT); applyLayout(DEFAULT_LAYOUT, false) }}
          className="tap flex shrink-0 items-center gap-1 rounded-full bg-cream-deep px-3 text-[12.5px] font-medium" aria-label="Back to default look">
          <RotateCcw className="size-3.5" /> Default
        </button>
      </div>

      {/* Live preview of one product card */}
      <div className="mt-4 rounded-[20px] bg-cream p-3" aria-hidden>
        <p className="mb-2 text-[11px] font-medium uppercase tracking-[0.08em] text-muted">Preview</p>
        <Preview layout={draft} />
      </div>

      <Group title="Product cards (Items)">
        <div className="grid grid-cols-4 gap-2" role="radiogroup" aria-label="Product cards">
          {VIEWS.map((o) => (
            <button key={o.value} type="button" role="radio" aria-checked={draft.product_view === o.value} onClick={() => set('product_view', o.value)}
              className={`flex flex-col items-center justify-center gap-1 rounded-[16px] py-2.5 text-[12.5px] font-medium transition active:scale-95 [&_svg]:size-5 ${draft.product_view === o.value ? 'bg-inverse text-white' : 'bg-cream-deep text-ink-soft'}`}>
              {o.icon}{o.label}
            </button>
          ))}
        </div>
      </Group>
      <Group title="Card corners">
        <Segmented options={CORNERS.map((c) => ({ ...c, icon: <span className="size-4 border-2 border-current" style={{ borderRadius: c.value === 'round' ? 8 : c.value === 'soft' ? 4 : 1 }} /> }))}
          value={draft.corners} onPick={(v) => set('corners', v)} />
      </Group>
      <Group title="Card style">
        <Segmented options={STYLES.map((c) => ({ ...c, icon: <Square className={`size-4 ${c.value === 'flat' ? 'opacity-40' : ''}`} strokeWidth={c.value === 'outline' ? 2.5 : 1.5} /> }))}
          value={draft.card_style} onPick={(v) => set('card_style', v)} />
      </Group>
      <Group title="Font">
        <div className="grid grid-cols-2 gap-2">
          {FONTS.map((f) => (
            <button key={f.value} type="button" onClick={() => set('font', f.value)} aria-pressed={draft.font === f.value}
              className={`flex items-center gap-3 rounded-[16px] px-3 py-2.5 text-left transition ${draft.font === f.value ? 'bg-inverse text-white' : 'bg-cream-deep'}`}>
              <span className="text-[24px] leading-none" style={{ fontFamily: f.sample }}>Aa</span>
              <span className="text-[13.5px] font-medium">{f.label}</span>
            </button>
          ))}
        </div>
      </Group>
      <Group title={`Text size · ${SIZE_NAMES[draft.text_size]}`}>
        <div className="grid grid-cols-4 gap-2" role="radiogroup" aria-label="Text size">
          {SIZES.map((s) => (
            <button key={s.value} type="button" role="radio" aria-checked={draft.text_size === s.value} aria-label={SIZE_NAMES[s.value]}
              onClick={() => set('text_size', s.value)}
              className={`flex h-12 items-center justify-center rounded-[14px] font-semibold transition ${draft.text_size === s.value ? 'bg-inverse text-white' : 'bg-cream-deep'}`}
              style={{ fontSize: s.sample }}>
              {s.label}
            </button>
          ))}
        </div>
      </Group>

      {note && <p className={`mt-4 rounded-2xl px-4 py-3 text-[13.5px] ${note.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`} role="status">{note.text}</p>}

      <button type="button" onClick={() => void save()} disabled={!changed || busy}
        className="mt-4 flex h-13 w-full items-center justify-center gap-2 rounded-full bg-inverse py-3.5 text-[16px] font-medium text-white disabled:opacity-40">
        {busy ? <Loader2 className="size-5 animate-spin" /> : <Check className="size-5" />} {changed ? 'Save for everyone' : 'Saved'}
      </button>
    </section>
  )
}

function Group({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="mt-4">
      <p className="mb-2 text-[13px] font-medium text-ink-soft">{title}</p>
      {children}
    </div>
  )
}

function Segmented<V extends string>({ options, value, onPick }: { options: { value: V; label: string; icon?: ReactNode }[]; value: V; onPick: (v: V) => void }) {
  const i = Math.max(0, options.findIndex((o) => o.value === value))
  return (
    <div role="radiogroup" className="relative grid rounded-full bg-cream-deep p-1" style={{ gridTemplateColumns: `repeat(${options.length}, 1fr)` }}>
      <span aria-hidden className="absolute inset-y-1 left-1 rounded-full bg-inverse shadow-soft transition-transform duration-300 ease-[cubic-bezier(0.3,1.3,0.5,1)]"
        style={{ width: `calc((100% - 0.5rem) / ${options.length})`, transform: `translateX(${i * 100}%)` }} />
      {options.map((o) => (
        <button key={o.value} type="button" role="radio" aria-checked={o.value === value} onClick={() => onPick(o.value)}
          className={`relative z-10 flex h-10 items-center justify-center gap-1.5 rounded-full text-[13px] font-medium transition-colors duration-300 ${o.value === value ? 'text-white' : 'text-ink-soft'}`}>
          {o.icon}{o.label}
        </button>
      ))}
    </div>
  )
}

/** A tiny product card drawn with the chosen options. */
function Preview({ layout }: { layout: Layout }) {
  const r = RADIUS[layout.corners]
  const shadow = layout.card_style === 'shadow' ? 'var(--shadow-soft)' : layout.card_style === 'outline' ? '0 0 0 1px var(--color-line)' : 'none'
  const card = (big = false) => (
    <div className={`flex ${layout.product_view === 'grid' || layout.product_view === 'compact' ? 'flex-col' : 'items-center gap-3'} bg-card p-2.5`} style={{ borderRadius: r, boxShadow: shadow }}>
      <div className={`${layout.product_view === 'list' ? 'size-10' : layout.product_view === 'large' ? 'size-16' : 'h-12 w-full'} shrink-0 bg-sun/70`} style={{ borderRadius: `calc(${r} - 6px)` }} />
      <div className={layout.product_view === 'grid' || layout.product_view === 'compact' ? 'mt-2' : ''}>
        <p className="text-[13px] font-medium leading-tight">{big ? 'Nivea Roll-on' : 'Rexona 50ml'}</p>
        <p className="text-[11.5px] text-muted">GHS 25 · 12 left</p>
      </div>
    </div>
  )
  const cols = layout.product_view === 'compact' ? 'grid-cols-3' : layout.product_view === 'grid' ? 'grid-cols-2' : 'grid-cols-1'
  return <div className={`grid gap-2 ${cols}`}>{card(true)}{card()}{layout.product_view === 'compact' && card()}</div>
}
