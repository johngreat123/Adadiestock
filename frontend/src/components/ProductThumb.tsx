import type { Product } from '../services/shop'
import { tone } from './ui'

/** Turn an absolute signed URL into a same-origin path (served via the Vite/production proxy). */
export function sameOrigin(url: string): string {
  try {
    const u = new URL(url)
    return u.pathname + u.search
  } catch {
    return url
  }
}

/**
 * Product photo, or — until a photo is added — a soft tile with the
 * category icon and the brand initials, so every card still looks finished.
 */
export function ProductThumb({ product, size = 'md' }: { product: Product; size?: 'sm' | 'md' | 'lg' }) {
  const image = product.images?.[0]
  const box = size === 'lg' ? 'h-56' : size === 'md' ? 'h-[104px]' : 'size-14'
  const t = tone(product.category?.colour)
  const initials = (product.brand ?? product.name).replace(/[^A-Za-z ]/g, '').split(' ').map((w) => w[0]).join('').slice(0, 2).toUpperCase()

  if (image) {
    return (
      <div className={`${box} flex items-center justify-center overflow-hidden rounded-[18px]`}>
        <img src={sameOrigin(size === 'lg' ? image.url : image.thumb_url)} alt="" loading="lazy" className="h-full w-full object-contain mix-blend-multiply" />
      </div>
    )
  }

  return (
    <div className={`${box} relative flex items-center justify-center overflow-hidden rounded-[18px] ${t.bg}`} aria-hidden>
      <span className={size === 'sm' ? 'text-2xl' : 'text-5xl'}>{product.category?.icon ?? '📦'}</span>
      {size !== 'sm' && (
        <span className="absolute bottom-2 right-2 rounded-full bg-card/85 px-2 py-0.5 text-[10px] font-bold tracking-wide text-ink">{initials}</span>
      )}
    </div>
  )
}
