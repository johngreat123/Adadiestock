import { ChevronDown, Phone, UserRound, X } from 'lucide-react'
import { phoneHint, typePhone } from '../lib/phone'
import { useEffect, useMemo, useState } from 'react'
import { customers, type Customer } from '../services/shop'

export interface CustomerValue { name: string; phone: string }

const digits = (s: string) => s.replace(/\D+/g, '').replace(/^233(?=\d{9})/, '0')

/**
 * Optional "who bought": closed by default so a quick sale stays quick.
 * Suggests earlier customers (same phone = same customer) as you type.
 */
export function CustomerFields({ value, onChange }: { value: CustomerValue; onChange: (v: CustomerValue) => void }) {
  const [open, setOpen] = useState(value.name !== '' || value.phone !== '')
  const [known, setKnown] = useState<Customer[]>([])

  useEffect(() => {
    if (!open || known.length > 0 || !navigator.onLine) return
    customers.list().then((r) => setKnown(r.data), () => undefined)
  }, [open, known.length])

  const matches = useMemo(() => {
    const n = value.name.trim().toLowerCase()
    const p = digits(value.phone)
    if (n.length < 2 && p.length < 3) return []
    return known.filter((c) => (n.length >= 2 && (c.name ?? '').toLowerCase().includes(n)) || (p.length >= 3 && (c.phone ?? '').includes(p)))
      .filter((c) => !((c.name ?? '') === value.name.trim() && (c.phone ?? '') === digits(value.phone)))
      .slice(0, 4)
  }, [known, value])

  if (!open) {
    return (
      <button type="button" onClick={() => setOpen(true)}
        className="mt-3 flex h-11 w-full items-center justify-between rounded-full bg-cream-deep px-4 text-[14px] font-medium">
        <span className="flex items-center gap-2"><UserRound className="size-4" /> Add customer <span className="font-normal text-muted">(optional)</span></span>
        <ChevronDown className="size-4 text-muted" />
      </button>
    )
  }

  return (
    <div className="mt-3 rounded-[22px] bg-cream-deep p-3">
      <div className="flex items-center justify-between">
        <p className="text-[13.5px] font-semibold">Customer <span className="font-normal text-muted">(optional)</span></p>
        <button type="button" aria-label="No customer" onClick={() => { onChange({ name: '', phone: '' }); setOpen(false) }}
          className="grid size-8 place-items-center rounded-full bg-card"><X className="size-4" /></button>
      </div>
      <div className="mt-2 grid grid-cols-1 gap-2 min-[380px]:grid-cols-2">
        <label className="flex h-11 items-center gap-2 rounded-full bg-card px-4 focus-within:ring-2 focus-within:ring-ink">
          <UserRound className="size-4 shrink-0 text-muted" aria-hidden />
          <input value={value.name} onChange={(e) => onChange({ ...value, name: e.target.value })} maxLength={120} placeholder="Name"
            aria-label="Customer name" autoComplete="off" className="min-w-0 flex-1 bg-transparent outline-none" />
        </label>
        <label className="flex h-11 items-center gap-2 rounded-full bg-card px-4 focus-within:ring-2 focus-within:ring-ink">
          <Phone className="size-4 shrink-0 text-muted" aria-hidden />
          <input value={value.phone} onChange={(e) => onChange({ ...value, phone: typePhone(e.target.value) })} maxLength={16} placeholder="Phone, e.g. 024 123 4567"
            aria-label="Customer phone" type="tel" inputMode="tel" autoComplete="off" className="min-w-0 flex-1 bg-transparent outline-none" />
        </label>
      </div>
      {phoneHint(value.phone) && <p className="mt-1 ml-4 text-[12.5px] text-danger" role="status">{phoneHint(value.phone)}</p>}
      {matches.length > 0 && (
        <div className="mt-2 flex flex-wrap gap-1.5" aria-label="Earlier customers">
          {matches.map((c) => (
            <button key={c.key} type="button" onClick={() => onChange({ name: c.name ?? '', phone: c.phone ?? '' })}
              className="rounded-full bg-card px-3 py-1.5 text-left text-[12.5px] shadow-soft">
              <span className="font-medium">{c.name ?? 'No name'}</span>{c.phone && <span className="text-muted"> · {c.phone}</span>}
            </button>
          ))}
        </div>
      )}
      <p className="mt-2 text-[12px] text-muted">Same phone number = same customer. See their history in More → Customers.</p>
    </div>
  )
}
