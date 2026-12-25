import { CURRENT } from './version'

/**
 * This phone or tablet: a permanent id made the first time the app opens
 * here, and what kind of device it is. Sent with every request (X-Device-Id)
 * so the developer can see each device and message one in particular.
 */

const ID_KEY = 'shopstock-device-id'
const CODE_KEY = 'shopstock-device-code'

function newId(): string {
  if (typeof crypto !== 'undefined' && 'randomUUID' in crypto) return crypto.randomUUID()
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0
    return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16)
  })
}

let cached: string | null = null
/** The same id for as long as the app's data stays on this device. */
export function deviceId(): string {
  if (cached) return cached
  try {
    const have = localStorage.getItem(ID_KEY)
    if (have && /^[0-9a-f-]{36}$/i.test(have)) return (cached = have.toLowerCase())
    const made = newId()
    localStorage.setItem(ID_KEY, made)
    return (cached = made)
  } catch {
    return (cached = cached ?? newId()) // private mode: still one id for this visit
  }
}

/** The short code the server gave this device (D-0007), once known. */
export const deviceCode = (): string | null => { try { return localStorage.getItem(CODE_KEY) } catch { return null } }

export interface DeviceInfo {
  uid: string
  type: 'phone' | 'tablet' | 'desktop'
  os: string | null
  os_version: string | null
  brand: string | null
  model: string | null
  browser: string | null
  installed: boolean
  screen: string
  app_version: string
}

/** Model prefixes common in Ghana → maker. */
const BRANDS: [RegExp, string][] = [
  [/^SM-|^Galaxy/i, 'Samsung'], [/^TECNO|^Tecno/i, 'Tecno'], [/^Infinix/i, 'Infinix'], [/^itel/i, 'itel'],
  [/^Redmi|^POCO|^Mi |^M\d{4}|^2\d{3}[A-Z0-9]{4,}/i, 'Xiaomi'], [/^Pixel/i, 'Google'], [/^CPH|^OPPO/i, 'Oppo'],
  [/^RMX/i, 'Realme'], [/^vivo|^V2\d{3}/i, 'vivo'], [/^moto|^XT\d/i, 'Motorola'], [/^Nokia|^TA-/i, 'Nokia'],
  [/^HUAWEI|^[A-Z]{3}-L\d/i, 'Huawei'], [/^Honor/i, 'Honor'], [/^LM-|^LG/i, 'LG'], [/^Lenovo/i, 'Lenovo'], [/^KF[A-Z]/i, 'Amazon'],
]

function browserName(ua: string): string {
  if (/SamsungBrowser/i.test(ua)) return 'Samsung Internet'
  if (/OPR\/|OPiOS|Opera/i.test(ua)) return 'Opera'
  if (/EdgA?\/|EdgiOS/i.test(ua)) return 'Edge'
  if (/FxiOS|Firefox/i.test(ua)) return 'Firefox'
  if (/CriOS|Chrome\//i.test(ua)) return 'Chrome'
  if (/Safari/i.test(ua)) return 'Safari'
  return 'Browser'
}

interface UAData { mobile?: boolean; getHighEntropyValues?: (hints: string[]) => Promise<{ model?: string; platformVersion?: string; platform?: string }> }

export async function deviceInfo(): Promise<DeviceInfo> {
  const ua = navigator.userAgent
  const uad = (navigator as Navigator & { userAgentData?: UAData }).userAgentData
  const touch = navigator.maxTouchPoints > 1
  let os: string | null = null
  let osVersion: string | null = null
  let brand: string | null = null
  let model: string | null = null
  let type: DeviceInfo['type'] = 'phone'

  if (/iPad/.test(ua) || (/Macintosh/.test(ua) && touch)) {
    os = 'iPadOS'; brand = 'Apple'; model = 'iPad'; type = 'tablet'
  } else if (/iPhone|iPod/.test(ua)) {
    os = 'iOS'; brand = 'Apple'; model = 'iPhone'
  } else if (/Android/i.test(ua)) {
    os = 'Android'
    osVersion = /Android (\d+(?:\.\d+)?)/i.exec(ua)?.[1] ?? null
    const m = /Android [^;)]*;\s*([^;)]+?)(?:\s+Build\/|\))/i.exec(ua)?.[1]?.trim()
    model = m && m !== 'K' ? m : null // Chrome hides the model as "K"
    type = /Mobile/i.test(ua) ? 'phone' : 'tablet'
  } else {
    os = /Windows/.test(ua) ? 'Windows' : /Mac OS X/.test(ua) ? 'macOS' : /CrOS/.test(ua) ? 'ChromeOS' : /Linux/.test(ua) ? 'Linux' : null
    type = touch && Math.min(screen.width, screen.height) >= 600 ? 'tablet' : touch ? 'phone' : 'desktop'
  }
  const ios = /OS (\d+)[._](\d+)/.exec(ua)
  if (ios && (os === 'iOS' || os === 'iPadOS')) osVersion = `${ios[1]}.${ios[2]}`

  // Chrome on Android tells the real model when asked.
  try {
    const hi = await uad?.getHighEntropyValues?.(['model', 'platformVersion'])
    if (hi?.model) model = hi.model
    if (hi?.platformVersion && os === 'Android') osVersion = hi.platformVersion.split('.')[0] ?? osVersion
  } catch { /* not offered */ }

  if (model && !brand) brand = BRANDS.find(([re]) => re.test(model ?? ''))?.[1] ?? null
  if (brand && model?.toLowerCase().startsWith(brand.toLowerCase())) model = model.slice(brand.length).trim() || model

  const installed = window.matchMedia?.('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true

  return {
    uid: deviceId(), type, os, os_version: osVersion?.slice(0, 20) ?? null,
    brand, model: model?.slice(0, 60) ?? null, browser: browserName(ua), installed,
    screen: `${Math.round(screen.width)}x${Math.round(screen.height)}`, app_version: CURRENT.version,
  }
}

let registering: Promise<void> | null = null
/** Tell the server about this device (once per app start, after sign-in). */
export function registerDevice(post: (info: DeviceInfo) => Promise<{ code: string }>): Promise<void> {
  registering ??= deviceInfo()
    .then(async (info) => ({ ...info, ...(await import('./location').then((m) => m.locationForCheckIn()).catch(() => ({}))) }))
    .then(post)
    .then((r) => { try { localStorage.setItem(CODE_KEY, r.code) } catch { /* ignore */ } })
    .catch(() => { registering = null }) // try again next time
  return registering
}

/** After sign-out the next person registers this device as theirs. */
export function forgetRegistration(): void { registering = null }
