import { createPortal } from 'react-dom'
import { Download, Menu, MoreVertical, Share, SquarePlus, WifiOff, Zap, Smartphone } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import { browser, canPromptInstall, deviceLabel, installedBefore, installSnoozed, isInstalled, onInstallChange, OPEN_INSTALL_EVENT, platform, promptInstall, snoozeInstall } from '../lib/install'

/**
 * Pops up a few seconds after the app opens in the browser (not once it is
 * installed): one-tap Install on Android, step-by-step Add to Home Screen on
 * iPhone/iPad. "Not now" hides it for a day; More → Install app opens it any time.
 */
export function InstallPrompt() {
  const [open, setOpen] = useState(false)
  const [, rerender] = useState(0)
  const [busy, setBusy] = useState(false)
  const os = platform()

  useEffect(() => {
    const show = () => setOpen(true)
    window.addEventListener(OPEN_INSTALL_EVENT, show)
    // Pops up by itself only on a phone or tablet that has not installed it yet.
    const auto = os !== 'other' && !isInstalled() && !installedBefore() && !installSnoozed()
    // Android: wait for the browser's own one-tap Install (it shows at once when
    // ready); if it never comes, show the menu steps instead. iPhone: show the steps.
    const timer = auto ? setTimeout(show, os === 'android' ? 6000 : 2500) : undefined
    const off = onInstallChange(() => {
      rerender((n) => n + 1)
      if (auto && canPromptInstall()) setTimeout(show, 1500)
    })
    return () => { off(); window.removeEventListener(OPEN_INSTALL_EVENT, show); if (timer) clearTimeout(timer) }
  }, [os])

  if (!open || isInstalled()) return null

  const close = () => { snoozeInstall(); setOpen(false) }
  async function install() {
    setBusy(true)
    try {
      if (await promptInstall()) setOpen(false)
    } finally {
      setBusy(false)
    }
  }

  return createPortal((
    <div data-tour-allow className="fixed inset-0 z-[60] mx-auto flex max-w-[600px] flex-col justify-end" role="dialog" aria-modal="true" aria-label="Install ShopStock">
      <button type="button" aria-label="Close" onClick={close} className="absolute inset-0 bg-black/40 backdrop-blur-[2px]" />
      <div className="animate-rise relative rounded-t-[36px] bg-cream px-6 pb-[max(env(safe-area-inset-bottom),24px)] pt-3 shadow-[0_-20px_60px_rgb(28_28_28/0.25)]">
        <span className="mx-auto block h-1.5 w-12 rounded-full bg-ink/15" aria-hidden />

        <div className="mt-5 flex items-center gap-4">
          <img src="/icons/icon-192.png" alt="" className="size-[72px] rounded-[20px] shadow-[0_10px_24px_rgb(240_138_75/0.35)]" />
          <div>
            <p className="text-[13px] font-medium uppercase tracking-[0.08em] text-muted">Free · No app store needed</p>
            <h2 className="text-[24px] font-semibold leading-tight tracking-tight">Install ShopStock</h2>
            <p className="text-[14px] text-ink-soft">Put it on your home screen like an app.</p>
          </div>
        </div>

        <ul className="mt-5 grid grid-cols-3 gap-2">
          <Perk icon={<Zap className="size-5" />} text="Opens in one tap" />
          <Perk icon={<WifiOff className="size-5" />} text="Sells offline" />
          <Perk icon={<Smartphone className="size-5" />} text="Full screen" />
        </ul>

        <p className="mt-5 text-[12.5px] font-medium text-muted">On this {deviceLabel()}</p>
        {canPromptInstall() ? (
          <button type="button" onClick={() => void install()} disabled={busy}
            className="mt-2 flex h-14 w-full items-center justify-center gap-2 rounded-full bg-inverse text-[17px] font-medium text-white transition active:scale-[0.99] disabled:opacity-70">
            <Download className="size-5" /> Install app
          </button>
        ) : (
          <InstallSteps />
        )}

        <button type="button" onClick={close} className="tap mt-2 w-full text-[15px] font-medium text-ink-soft">Not now</button>
      </div>
    </div>
  ), document.body)
}

function Perk({ icon, text }: { icon: ReactNode; text: string }) {
  return (
    <li className="flex flex-col items-center gap-1.5 rounded-[20px] bg-card px-2 py-3 text-center text-[12.5px] font-medium shadow-soft">
      <span className="grid size-9 place-items-center rounded-full bg-sun">{icon}</span>
      {text}
    </li>
  )
}

function Step({ n, icon, children }: { n: number; icon: ReactNode; children: ReactNode }) {
  return (
    <li className="flex items-center gap-3 rounded-[20px] bg-card px-4 py-3 text-[14.5px] shadow-soft">
      <span className="grid size-7 shrink-0 place-items-center rounded-full bg-inverse text-[13px] font-semibold text-white">{n}</span>
      <span className="flex-1">{children}</span>
      <span className="grid size-9 shrink-0 place-items-center rounded-full bg-cream-deep">{icon}</span>
    </li>
  )
}

/** Only the steps for this phone and browser — never iPhone and Android together. */
function InstallSteps() {
  const os = platform()
  const b = browser()
  const share = <Share className="size-5 text-[#0A84FF]" />

  if (os === 'ios') {
    const ipad = /iPad|Macintosh/.test(navigator.userAgent)
    return (
      <>
        <ol className="mt-2 flex flex-col gap-2">
          {b === 'safari' ? (
            <Step n={1} icon={share}>Tap <b>Share</b> {ipad ? 'at the top right of Safari' : 'in Safari (bottom bar, or tap ⋯ first)'}</Step>
          ) : (
            <Step n={1} icon={share}>Tap <b>Share</b> {b === 'chrome' || b === 'edge' ? 'in the address bar (top right)' : 'in the browser menu'}</Step>
          )}
          <Step n={2} icon={<SquarePlus className="size-5" />}>Scroll down, choose <b>Add to Home Screen</b></Step>
          <Step n={3} icon={<span className="text-[15px] font-semibold text-[#0A84FF]">Add</span>}>Tap <b>Add</b> — the ShopStock icon appears</Step>
        </ol>
        {b !== 'safari' && <p className="mt-2 text-center text-[12.5px] text-muted">No “Add to Home Screen”? Open this page in <b>Safari</b> and try again.</p>}
      </>
    )
  }

  // Android (and anything else): the browser menu.
  const [menu, where, choose] =
    b === 'samsung' ? [<Menu key="m" className="size-5" />, <>the menu <b>☰</b> (bottom right)</>, <><b>Add page to</b> → <b>Home screen</b></>]
    : b === 'firefox' ? [<MoreVertical key="m" className="size-5" />, <>the menu <b>⋮</b></>, <><b>Install</b> or <b>Add to Home screen</b></>]
    : [<MoreVertical key="m" className="size-5" />, <>the browser menu <b>⋮</b> (top right)</>, <><b>Install app</b> or <b>Add to Home screen</b></>]
  return (
    <ol className="mt-2 flex flex-col gap-2">
      <Step n={1} icon={menu}>Tap {where}</Step>
      <Step n={2} icon={<Download className="size-5" />}>Choose {choose}</Step>
      <Step n={3} icon={<SquarePlus className="size-5" />}>Confirm — the ShopStock icon appears</Step>
    </ol>
  )
}
