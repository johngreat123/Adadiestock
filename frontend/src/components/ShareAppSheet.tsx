import { createPortal } from 'react-dom'
import { Check, Copy, Download, MessageCircle, MessageSquareText, QrCode, Share2, X } from 'lucide-react'
import QRCode from 'qrcode'
import { useEffect, useState } from 'react'
import { useShopName } from '../hooks/useShopName'
import { saveFile, shareFile, shareText } from '../lib/share'
import { api, currentToken } from '../services/api'

/** The address people open: the app's home on this server. */
export const appLink = () => `${window.location.origin}/`

interface Invite { path: string; shared: number; opens: number; joined: number }

/** Tell the server the link was shared (counted for the person who shared it). */
function countShare(via: string) {
  if (currentToken()) void api.post('/invite/shared', { via }).catch(() => undefined)
}

const OPEN_EVENT = 'shopstock:share-app'
export const openShareApp = () => window.dispatchEvent(new Event(OPEN_EVENT))

/**
 * Share ShopStock with someone: a QR code to scan from this screen, copy the
 * link, send it on WhatsApp or SMS, use the phone's share menu, or save a
 * printable QR poster for the shop wall.
 */
export function ShareAppSheet() {
  const [open, setOpen] = useState(false)
  const [svg, setSvg] = useState('')
  const [copied, setCopied] = useState(false)
  const [note, setNote] = useState<string | null>(null)
  const shop = useShopName()
  // Signed in: this person's own link, with an encrypted code inside (who shared it).
  const [invite, setInvite] = useState<Invite | null>(null)
  const link = invite ? `${window.location.origin}${invite.path}` : appLink()
  const message = `Open ${shop} on ShopStock: ${link}\nOpen it on your phone, then tap "Add to Home Screen" to install it.`

  useEffect(() => {
    const show = () => { setOpen(true); setCopied(false); setNote(null) }
    window.addEventListener(OPEN_EVENT, show)
    return () => window.removeEventListener(OPEN_EVENT, show)
  }, [])

  useEffect(() => {
    if (!open || !currentToken()) return
    void api.get<Invite>('/invite').then(setInvite).catch(() => undefined)
  }, [open])

  useEffect(() => {
    if (!open) return
    // Shown as a picture (no HTML is put into the page).
    void QRCode.toString(link, { type: 'svg', margin: 0, errorCorrectionLevel: 'H', color: { dark: '#1c1c1c', light: '#00000000' } })
      .then((x) => setSvg(`data:image/svg+xml;charset=utf-8,${encodeURIComponent(x)}`))
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false) }
    window.addEventListener('keydown', esc)
    return () => window.removeEventListener('keydown', esc)
  }, [open, link])

  if (!open) return null

  async function copy() {
    countShare('copy')
    try {
      await navigator.clipboard.writeText(link)
    } catch {
      const t = document.createElement('textarea')
      t.value = link
      document.body.appendChild(t)
      t.select()
      document.execCommand('copy')
      t.remove()
    }
    setCopied(true)
    setTimeout(() => setCopied(false), 2200)
  }

  async function shareLink() {
    countShare('share')
    const r = await shareText(message, 'ShopStock')
    if (r === 'copied') setNote('Link copied — paste it in any chat.')
  }

  async function poster(): Promise<File> {
    // A printable card: shop name, big QR code, the address.
    const W = 1080, H = 1440
    const c = document.createElement('canvas')
    c.width = W; c.height = H
    const g = c.getContext('2d')!
    g.fillStyle = '#F6F2E9'; g.fillRect(0, 0, W, H)
    g.fillStyle = '#F9E26B'
    g.beginPath(); g.roundRect(80, 80, W - 160, H - 160, 64); g.fill()
    g.fillStyle = '#1C1C1C'; g.textAlign = 'center'
    g.font = '600 64px Inter, system-ui, sans-serif'; g.fillText(shop, W / 2, 230)
    g.font = '400 40px Inter, system-ui, sans-serif'; g.fillText('Scan to open ShopStock', W / 2, 300)
    const qr = await QRCode.toDataURL(link, { width: 640, margin: 2, errorCorrectionLevel: 'H', color: { dark: '#1c1c1cff', light: '#ffffffff' } })
    const img = new Image()
    await new Promise((ok) => { img.onload = ok; img.src = qr })
    g.fillStyle = '#FFFFFF'; g.beginPath(); g.roundRect(W / 2 - 360, 380, 720, 720, 48); g.fill()
    g.drawImage(img, W / 2 - 320, 420, 640, 640)
    g.font = '500 38px Inter, system-ui, sans-serif'; g.fillText(window.location.host, W / 2, 1180)
    g.font = '400 32px Inter, system-ui, sans-serif'; g.fillStyle = '#3A3A3A'
    g.fillText('Open on your phone, then Add to Home Screen', W / 2, 1250)
    const blob = await new Promise<Blob>((ok) => c.toBlob((b) => ok(b!), 'image/png'))
    return new File([blob], 'ShopStock-QR.png', { type: 'image/png' })
  }

  async function sendPoster() {
    countShare('poster')
    const file = await poster()
    const r = await shareFile(file, message)
    if (r === 'saved') setNote('QR poster saved to your phone.')
  }

  async function savePoster() {
    countShare('poster')
    saveFile(await poster(), 'ShopStock-QR.png')
    setNote('QR poster saved — print it and put it up in the shop.')
  }

  const wa = `https://wa.me/?text=${encodeURIComponent(message)}`
  const sms = `sms:?&body=${encodeURIComponent(message)}`

  return createPortal((
    <div className="animate-fade fixed inset-0 z-[66] mx-auto flex max-w-[600px] flex-col justify-end" role="dialog" aria-modal="true" aria-labelledby="share-title">
      <button type="button" aria-label="Close" onClick={() => setOpen(false)} className="absolute inset-0 bg-black/45 backdrop-blur-[2px]" />
      <div className="animate-sheet relative max-h-[92dvh] overflow-y-auto rounded-t-[36px] bg-cream px-5 pb-[max(env(safe-area-inset-bottom),20px)] pt-3">
        <span className="mx-auto block h-1.5 w-12 rounded-full bg-ink/15" aria-hidden />
        <div className="mt-3 flex items-center justify-between">
          <h2 id="share-title" className="text-[22px] font-semibold tracking-tight">Share ShopStock</h2>
          <button type="button" onClick={() => setOpen(false)} aria-label="Close" className="tap grid size-11 place-items-center rounded-full bg-card shadow-soft"><X className="size-5" /></button>
        </div>
        <p className="text-[14px] text-ink-soft">Let someone scan the code with their phone camera, or send them the link.</p>

        {/* QR code on a white card (works in dark mode too) */}
        <div className="animate-pop mx-auto mt-4 w-full max-w-[320px] rounded-[30px] bg-sun p-4 shadow-soft">
          <div className="relative rounded-[22px] bg-card p-4">
            <div className="aspect-square w-full" role="img" aria-label="QR code with your share link">{svg && <img src={svg} alt="" className="size-full" />}</div>
            <img src="/icons/icon-192.png" alt="" className="absolute left-1/2 top-1/2 size-14 -translate-x-1/2 -translate-y-1/2 rounded-[14px] ring-[5px] ring-white" />
          </div>
          <p className="mt-3 flex items-center justify-center gap-1.5 text-[13px] font-medium"><QrCode className="size-4" /> Scan with the phone camera</p>
        </div>

        {/* The link + copy */}
        <div className="mt-4 flex items-center gap-2 rounded-full bg-card p-1.5 pl-5 shadow-soft">
          <span className="min-w-0 flex-1 truncate font-mono text-[14px]">{invite ? `${window.location.host}/join/••••••` : link.replace(/^https?:\/\//, '')}</span>
          <button type="button" onClick={() => void copy()}
            className={`flex h-11 shrink-0 items-center gap-1.5 rounded-full px-4 text-[14px] font-semibold transition ${copied ? 'bg-leaf text-leaf-ink' : 'bg-inverse text-white'}`}>
            {copied ? <><Check className="size-4" /> Copied</> : <><Copy className="size-4" /> Copy</>}
          </button>
        </div>

        <div className="mt-3 grid grid-cols-4 gap-2">
          <Action label="Share" onClick={() => void shareLink()} icon={<Share2 className="size-5" />} />
          <Action label="WhatsApp" href={wa} onClick={() => countShare('whatsapp')} icon={<MessageCircle className="size-5" />} tone="bg-[#25D366] text-white" />
          <Action label="SMS" href={sms} onClick={() => countShare('sms')} icon={<MessageSquareText className="size-5" />} />
          <Action label="QR poster" onClick={() => void sendPoster()} icon={<Download className="size-5" />} />
        </div>
        <button type="button" onClick={() => void savePoster()} className="mt-3 w-full text-center text-[13px] font-medium text-muted underline underline-offset-4">
          Save the QR poster to print
        </button>

        {note && <p role="status" className="mt-3 rounded-2xl bg-leaf px-4 py-3 text-center text-[13.5px] text-leaf-ink">{note}</p>}
        {invite && (
          <div className="mt-3 grid grid-cols-3 gap-2 text-center">
            {([['Shared', invite.shared], ['Opened', invite.opens], ['Joined', invite.joined]] as const).map(([k, v]) => (
              <div key={k} className="rounded-[18px] bg-card py-2.5 shadow-soft"><b className="block text-[18px]">{v}</b><span className="text-[12px] text-muted">{k}</span></div>
            ))}
          </div>
        )}
        <p className="mt-3 text-center text-[12px] text-muted">Your link is personal: the code in it is encrypted, so people who join through it are counted for you. They still need an account: they sign up, and you or support approve them.</p>
      </div>
    </div>
  ), document.body)
}

function Action({ label, icon, onClick, href, tone = 'bg-card' }: { label: string; icon: React.ReactNode; onClick?: () => void; href?: string; tone?: string }) {
  const inner = (
    <>
      <span className={`grid size-12 place-items-center rounded-full shadow-soft ${tone}`}>{icon}</span>
      <span className="text-[12.5px] font-medium">{label}</span>
    </>
  )
  const cls = 'tap flex flex-col items-center gap-1.5 rounded-[20px] py-2 transition active:scale-95'
  return href
    ? <a href={href} target="_blank" rel="noopener noreferrer" onClick={onClick} className={cls}>{inner}</a>
    : <button type="button" onClick={onClick} className={cls}>{inner}</button>
}
