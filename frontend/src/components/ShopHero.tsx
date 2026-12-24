import { Check, PackageCheck } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'

/** The scene is drawn at this size, then scaled to whatever room the screen has. */
const W = 340
const H = 210

/**
 * Login hero: a miniature of the app — the yellow Sales card with its bars,
 * the orange Stock donut, a product card in front and "Stock added" / "Sold"
 * tags. Drawn once at a fixed size and scaled to fit, so it shows on every
 * phone (short screens get a smaller picture, never none). Decorative only.
 */
export function ShopHero({ className = '' }: { className?: string }) {
  const box = useRef<HTMLDivElement>(null)
  const [scale, setScale] = useState(1)

  useEffect(() => {
    const el = box.current
    if (!el) return
    const fit = () => {
      const { width, height } = el.getBoundingClientRect()
      if (width > 0 && height > 0) setScale(Math.min(width / W, height / H, 1.12))
    }
    fit()
    const ro = new ResizeObserver(fit)
    ro.observe(el)
    return () => ro.disconnect()
  }, [])

  const bars = [34, 52, 40, 70, 46, 88, 62]

  return (
    <div ref={box} className={`relative ${className}`} aria-hidden>
      <div className="absolute left-1/2 top-1/2" style={{ width: W, height: H, transform: `translate(-50%, -50%) scale(${scale})` }}>
        {/* Soft glows */}
        <div className="absolute -right-4 top-0 size-44 rounded-full bg-tangerine/25 blur-3xl" />
        <div className="absolute -left-6 bottom-0 size-40 rounded-full bg-sun/40 blur-3xl" />

        {/* Yellow sales card */}
        <div className="hero-float absolute left-0 top-2 w-[190px] -rotate-[5deg] rounded-[26px] bg-sun p-4 shadow-[0_16px_34px_rgb(28_28_28/0.12)]">
          <p className="text-[12px] font-medium">Sales today</p>
          <p className="mt-0.5 text-[24px] font-semibold leading-none tracking-tight">GHS 465</p>
          <div className="mt-3 flex h-[52px] items-end gap-[6px]">
            {bars.map((h, i) => (
              <span key={i} className={`w-[8px] rounded-full ${i === bars.length - 1 ? 'bg-ink' : 'bg-ink/75'}`} style={{ height: `${h}%` }} />
            ))}
            <span className="ml-auto h-6 w-10 rounded-[7px] bg-[repeating-linear-gradient(135deg,rgb(28_28_28/0.8)_0_2px,transparent_2px_6px)]" />
          </div>
        </div>

        {/* Orange stock donut */}
        <div className="hero-float absolute right-0 top-6 w-[150px] rotate-[5deg] rounded-[26px] bg-tangerine p-4 shadow-[0_16px_34px_rgb(28_28_28/0.14)] [animation-delay:-2s]">
          <p className="text-[12px] font-medium">Stock</p>
          <div className="relative mx-auto mt-1 size-[92px]">
            <svg viewBox="0 0 120 120" className="size-full -rotate-90">
              <circle cx="60" cy="60" r="44" fill="none" stroke="rgb(255 255 255 / 0.35)" strokeWidth="18" />
              <circle cx="60" cy="60" r="44" fill="none" stroke="#1C1C1C" strokeWidth="18" strokeDasharray="190 277" />
              <circle cx="60" cy="60" r="44" fill="none" stroke="#F9E26B" strokeWidth="18" strokeDasharray="40 277" strokeDashoffset="-194" />
            </svg>
            <div className="absolute inset-0 flex flex-col items-center justify-center leading-none">
              <span className="text-[20px] font-semibold">248</span>
              <span className="mt-0.5 text-[9px]">items</span>
            </div>
          </div>
        </div>

        {/* Product card in front */}
        <div className="hero-float absolute bottom-[30px] left-1/2 flex w-[196px] -translate-x-1/2 items-center gap-3 rounded-[22px] bg-card p-3 shadow-[0_18px_36px_rgb(28_28_28/0.16)] [animation-delay:-4s]">
          <span className="grid size-11 shrink-0 place-items-center rounded-[14px] bg-cream-deep text-[22px]">🧴</span>
          <span className="min-w-0 leading-tight">
            <span className="block truncate text-[13px] font-semibold">Body lotion</span>
            <span className="block text-[11.5px] text-muted">6 boxes × 12</span>
            <span className="mt-0.5 block text-[12px] font-semibold">GHS 25.00</span>
          </span>
        </div>

        {/* Tags */}
        <div className="absolute bottom-0 left-[4%] flex items-center gap-2 rounded-full bg-card py-1.5 pl-1.5 pr-3.5 text-[12.5px] font-medium shadow-soft">
          <span className="grid size-7 place-items-center rounded-full bg-leaf text-leaf-ink"><PackageCheck className="size-4" strokeWidth={2} /></span>
          Stock added <span className="font-semibold text-leaf-ink">+24</span>
        </div>
        <div className="absolute bottom-0 right-[4%] flex items-center gap-1.5 rounded-full bg-inverse px-3.5 py-2 text-[12.5px] font-medium text-white shadow-soft">
          <Check className="size-3.5 text-sun" strokeWidth={3} /> Sold
        </div>
      </div>
    </div>
  )
}
