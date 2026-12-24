import { useEffect, useState } from 'react'
import { admin } from '../services/shop'
import { useAuthStore } from '../store/useAuthStore'

const KEY = 'shopstock-shop-name'

/** Remember the shop name on the phone so offline receipts show it too. */
export function rememberShopName(name: string): void {
  localStorage.setItem(KEY, name)
}

/** The shop name from Settings (cached on the phone; "ShopStock" until known). */
export function useShopName(): string {
  const [name, setName] = useState(() => localStorage.getItem(KEY) || 'ShopStock')
  const canRead = useAuthStore((s) => s.can('settings.manage'))

  useEffect(() => {
    if (!canRead) return
    let live = true
    admin.settings()
      .then((s) => { if (live && s.business_name) { rememberShopName(s.business_name); setName(s.business_name) } })
      .catch(() => undefined) // offline: keep the cached name
    return () => { live = false }
  }, [canRead])

  return name
}
