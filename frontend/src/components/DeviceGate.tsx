import { useEffect, useState, type ReactNode } from 'react'
import { Logo } from './Logo'

/**
 * ShopStock is approved for real phones and tablets only. Computers get a
 * notice instead of the app, and so do computers pretending to be a phone
 * (browser "device mode", responsive simulators, Android emulators).
 *
 * A real phone or tablet must pass all of these:
 *  1. It has a touch screen (a mouse-only computer fails).
 *  2. Its graphics chip is a phone chip (Adreno, Mali, PowerVR, Apple GPU…).
 *     Computers report Intel / NVIDIA / Radeon / Apple M-series, and
 *     emulators report software graphics (SwiftShader, llvmpipe…).
 *  3. The page fills the device: a simulator shows a phone-sized page inside
 *     a much bigger computer window.
 *  4. A phone browser name (Android / iPhone) is not running on a computer
 *     system (Windows / Mac / Linux desktop).
 * On the developer's Mac (localhost / home Wi-Fi) the gate is off so the app
 * can be tested in a mobile simulator; on the live site it is always on.
 */
export function isDesktop(): boolean {
  if (typeof window === 'undefined') return false
  const touch = (navigator.maxTouchPoints ?? 0) > 0 || 'ontouchstart' in window
  const mouseOnly = window.matchMedia('(hover: hover) and (pointer: fine)').matches && !window.matchMedia('(any-pointer: coarse)').matches
  return !touch && mouseOnly
}

let gpu: string | null | undefined
/** The graphics chip's name, if the browser tells it. */
export function graphicsChip(): string | null {
  if (gpu !== undefined) return gpu
  try {
    const canvas = document.createElement('canvas')
    const gl = (canvas.getContext('webgl') ?? canvas.getContext('experimental-webgl')) as WebGLRenderingContext | null
    if (!gl) return (gpu = null)
    const ext = gl.getExtension('WEBGL_debug_renderer_info')
    gpu = String(gl.getParameter(ext ? ext.UNMASKED_RENDERER_WEBGL : gl.RENDERER) ?? '') || null
    gl.getExtension('WEBGL_lose_context')?.loseContext()
  } catch {
    gpu = null
  }
  return gpu
}

const COMPUTER_GPU = /\b(Intel|NVIDIA|GeForce|Quadro|RTX|GTX|Radeon|AMD Radeon|Apple M\d|Iris|UHD Graphics|HD Graphics|Microsoft Basic Render)\b/i
const EMULATOR_GPU = /SwiftShader|llvmpipe|softpipe|Emulator|VirtualBox|VMware|Parallels|Mesa OffScreen/i
const PHONE_GPU = /Adreno|Mali|PowerVR|Apple GPU|Xclipse|Immortalis|Maleoon|Vivante|Tegra|VideoCore/i

/** The reason this is not a real phone or tablet, or null when it is one. */
export function simulatorReason(): string | null {
  const ua = navigator.userAgent
  const saysPhone = /Android|iPhone|iPod|iPad|Mobile/i.test(ua)
  if (!saysPhone) return null // a computer browser that does not pretend: caught by isDesktop()

  const chip = graphicsChip() ?? ''
  if (EMULATOR_GPU.test(chip)) return 'emulator-graphics'
  if (COMPUTER_GPU.test(chip) && !PHONE_GPU.test(chip)) return 'computer-graphics'

  // A phone-sized page inside a much wider computer window. Both screen sides
  // are used, so a phone turned sideways (mid-turn sizes) never matches.
  const outer = window.outerWidth
  if (outer > 0 && outer - Math.max(window.innerWidth, screen.width, screen.height) > 160) return 'window'

  // "Android"/"iPhone" in the browser name, but a computer system underneath.
  const platform = navigator.platform ?? ''
  const uaPlatform = (navigator as Navigator & { userAgentData?: { platform?: string } }).userAgentData?.platform ?? ''
  if (/Android|iPhone|iPod/i.test(ua) && (/^(Win|Mac)/i.test(platform) || /^(Windows|macOS|Chrome OS)$/i.test(uaPlatform))) return 'platform'

  return null
}

const GATE_KEY = 'shopstock-device-gate'

/**
 * Running on the developer's own Mac (localhost or the home Wi-Fi), not the
 * live website. Only here may a computer or a phone simulator open the app.
 */
function onThisMac(): boolean {
  const h = window.location.hostname
  return h === 'localhost' || h === '127.0.0.1' || h === '[::1]' || h.endsWith('.local')
    || /^(10|192\.168)\./.test(h) || /^172\.(1[6-9]|2\d|3[01])\./.test(h)
}

/**
 * The live site: real phones and tablets only, always (no switch can turn
 * this off). On this Mac the check is off so a mobile simulator can be used;
 * localStorage 'shopstock-device-gate' = 'on' turns it on there for testing.
 */
function gateActive(): boolean {
  if (!onThisMac()) return true
  try { return localStorage.getItem(GATE_KEY) === 'on' } catch { return false }
}

function blockedReason(): 'computer' | 'simulator' | null {
  if (!gateActive()) return null
  if (isDesktop()) return 'computer'
  return simulatorReason() ? 'simulator' : null
}

export function DeviceGate({ children }: { children: ReactNode }) {
  const [blocked, setBlocked] = useState(blockedReason)
  // Switching a browser into phone mode after the page opened is caught too.
  // Checked once the window has settled, so a phone or tablet being turned
  // sideways is never mistaken for a simulator (no rotate notice, ever).
  useEffect(() => {
    if (!gateActive()) return
    let t: ReturnType<typeof setTimeout> | undefined
    const check = () => { clearTimeout(t); t = setTimeout(() => setBlocked(blockedReason()), 600) }
    window.addEventListener('resize', check)
    return () => { clearTimeout(t); window.removeEventListener('resize', check) }
  }, [])
  if (!blocked) return children

  const url = window.location.origin
  return (
    <main className="grid min-h-dvh place-items-center bg-cream px-6 text-center">
      <div className="max-w-[420px]">
        <span className="mx-auto grid size-20 place-items-center rounded-[26px] bg-gradient-to-br from-[#FCEB8E] to-[#F39A5B] shadow-soft">
          <Logo className="size-11 text-ink" />
        </span>
        <h1 className="mt-6 text-[28px] font-semibold tracking-tight">Open ShopStock on your phone or tablet</h1>
        <p className="mt-3 text-[16px] text-ink-soft">
          {blocked === 'simulator'
            ? 'This looks like a computer or a phone simulator. ShopStock only opens on a real phone or tablet.'
            : 'This shop app is made for phones and tablets only. Computers are not supported.'}
        </p>
        <p className="mt-6 rounded-[20px] bg-card px-5 py-4 font-mono text-[15px] shadow-soft">{url}</p>
        <p className="mt-3 text-[14px] text-muted">Type this address in Chrome (Android) or Safari (iPhone / iPad), then add it to your home screen.</p>
      </div>
    </main>
  )
}
