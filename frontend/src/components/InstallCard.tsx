import { Download } from 'lucide-react'
import { useEffect, useState } from 'react'
import { isInstalled, onInstallChange, openInstallSheet } from '../lib/install'

/** Stays on the dashboard until ShopStock is installed on this phone. */
export function InstallCard() {
  const [, rerender] = useState(0)
  useEffect(() => onInstallChange(() => rerender((n) => n + 1)), [])
  if (isInstalled() || localStorage.getItem('shopstock-installed') === '1') return null
  return (
    <button data-tour-allow type="button" onClick={openInstallSheet}
      className="panel tap mb-4 flex w-full items-center gap-3 rounded-(--radius-card) bg-inverse p-4 text-left text-white shadow-soft">
      <img src="/icons/icon-192.png" alt="" className="size-12 shrink-0 rounded-[14px]" />
      <span className="min-w-0 flex-1">
        <span className="block font-semibold">Install ShopStock</span>
        <span className="block text-[13px] text-white/70">Add it to your home screen — opens in one tap, works offline.</span>
      </span>
      <span className="grid size-10 shrink-0 place-items-center rounded-full bg-sun text-ink"><Download className="size-5" /></span>
      
    </button>
  )
}
