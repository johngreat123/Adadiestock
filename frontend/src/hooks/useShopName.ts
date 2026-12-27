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
  // The person's own shop, as the server says who they are.
  const own = useAuthStore((s) => s.user?.shop?.name)
  const signedIn = useAuthStore((s) => !!s.user)
  useEffect(() => {
    if (own) { rememberShopName(own); setName(own) } else if (signedIn) setName('ShopStock') // never another person's name
  }, [own, signedIn])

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
