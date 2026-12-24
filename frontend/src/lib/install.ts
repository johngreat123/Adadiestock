/**
 * "Install as app" support. Chrome/Edge/Samsung Internet on Android fire
 * `beforeinstallprompt` (we keep it to show our own button); iPhone/iPad
 * Safari never do, so the user is shown Share → Add to Home Screen instead.
 */
interface InstallPromptEvent extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

let deferred: InstallPromptEvent | null = null
const listeners = new Set<() => void>()
const notify = () => listeners.forEach((l) => l())

export function listenForInstall(): void {
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault() // we show our own, nicer prompt
    deferred = e as InstallPromptEvent
    notify()
  })
  window.addEventListener('appinstalled', () => {
    deferred = null
    localStorage.setItem('shopstock-installed', '1')
    notify()
  })
}

export function onInstallChange(cb: () => void): () => void {
  listeners.add(cb)
  return () => listeners.delete(cb)
}

export const canPromptInstall = () => deferred !== null

export async function promptInstall(): Promise<boolean> {
  if (!deferred) return false
  await deferred.prompt()
  const { outcome } = await deferred.userChoice
  deferred = null
  notify()
  return outcome === 'accepted'
}

/** Already running as an installed app (home-screen icon). */
export function isInstalled(): boolean {
  return window.matchMedia('(display-mode: standalone)').matches
    || window.matchMedia('(display-mode: fullscreen)').matches
    || (navigator as Navigator & { standalone?: boolean }).standalone === true
}

export function platform(): 'ios' | 'android' | 'other' {
  const ua = navigator.userAgent
  if (/iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1)) return 'ios'
  if (/Android/.test(ua)) return 'android'
  return 'other'
}

const SNOOZE_KEY = 'shopstock-install-snooze'
export const snoozeInstall = (days = 1) => localStorage.setItem(SNOOZE_KEY, String(Date.now() + days * 86_400_000))
export const installSnoozed = () => Number(localStorage.getItem(SNOOZE_KEY) ?? 0) > Date.now()

/** Lets any screen (e.g. More → Install app) open the install sheet. */
export const OPEN_INSTALL_EVENT = 'shopstock:open-install'
export const openInstallSheet = () => window.dispatchEvent(new Event(OPEN_INSTALL_EVENT))
