import {
  ArrowRight, BookOpen, HandCoins, Mail, Boxes, ChartColumn, ChevronDown, CloudOff, Home, LifeBuoy, PackagePlus, Receipt, Search,
  ShoppingBag, Smartphone, Wrench, X, type LucideIcon,
} from 'lucide-react'
import { useMemo, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { FixedHead } from '../components/FixedHead'
import { TopBar } from '../components/TopBar'
import { useAuthStore } from '../store/useAuthStore'

/**
 * The in-app help centre: what ShopStock is for, the daily routine, and
 * step-by-step guides for every screen, with screenshots and a button that
 * opens the screen being explained. Works offline once seen (screenshots are
 * cached by the service worker); open at /help or /help?topic=stock.
 */

interface Topic {
  id: string
  title: string
  icon: LucideIcon
  /** One line: what this part of the app is for. */
  why: string
  steps: string[]
  shots?: { src: string; caption: string }[]
  tip?: string
  open?: { to: string; label: string; permission?: string }
  developer?: boolean
}

const img = (name: string) => `/guide/img/${name}.jpg`

const TOPICS: Topic[] = [
  {
    id: 'start', title: 'Install and sign in', icon: Smartphone,
    why: 'Put ShopStock on your home screen and open it like any app.',
    steps: [
      'Open the link or scan the QR code someone shared with you.',
      'Tap Install app (Android) or Share → Add to Home Screen (iPhone).',
      'New here? Tap Create an account and fill in your name, phone, email and a password.',
      'Sign in with your phone number or email and your password. 024 123 4567 and +233 24 123 4567 both work.',
      'Forgot your password? Tap Forgot password?, type the email on your account, and enter the 6-digit code we email you with a new password. Codes come by email only, not by SMS.',
    ],
    shots: [{ src: img('02-login-phone'), caption: 'Sign in with phone or email' }, { src: img('04-install'), caption: 'Install on your phone' }],
    tip: 'After 5 wrong passwords the account locks for 15 minutes.',
  },
  {
    id: 'home', title: 'Home: your shop today', icon: Home,
    why: 'See at a glance how much you sold and what stock is running out.',
    steps: [
      'The yellow Sales card shows today’s money and a 7‑day line. Tap a day letter to see that day.',
      'The orange Stock card shows pieces in the shop and how many products are low or finished.',
      'Tap a tile to open those products. Scroll down for the low-stock list to reorder.',
      'Top right: the round arrows refresh the figures, and the red door beside them signs you out (it first checks that every sale is sent). The bell shows your notifications.',
    ],
    shots: [{ src: img('05-home'), caption: 'Sales card' }, { src: img('06-home-stock'), caption: 'Stock status card' }],
    open: { to: '/', label: 'Open Home' },
  },
  {
    id: 'stock', title: 'Add stock (goods received)', icon: PackagePlus,
    why: 'Count goods in when they arrive. Sales take them off by themselves.',
    steps: [
      'Open the Stock tab and tap Add stock.',
      'Search or pick the product. A new product? Add it right there.',
      'Type how many boxes and how many pieces are in each box. Add loose pieces if some are not in a full box.',
      'ShopStock works out the pieces: 5 boxes × 12 = 60 pieces; 3 boxes × 24 + 5 loose = 77 pieces.',
      'Add the other products the same way, then tap Add to stock and confirm.',
    ],
    shots: [{ src: img('19-add-stock-lines'), caption: '5 boxes × 12 = 60 pieces' }, { src: img('19b-add-stock-confirm'), caption: 'Check before adding' }],
    tip: 'Each product then shows Received, Sold and Remaining, so you always know what is left.',
    open: { to: '/receive/new', label: 'Add stock now', permission: 'goods.receive' },
  },
  {
    id: 'sell', title: 'Sell', icon: ShoppingBag,
    why: 'Record what a customer bought. A sale means the customer has paid.',
    steps: [
      'Open the Items tab. Search, scan a barcode or pick a category.',
      'Tap each product the customer is buying. It turns yellow. Tap again to add one more.',
      'Tap Create Sale and check the quantities. For boxes, tap Enter boxes & pieces.',
      'Tap Complete Sale, then Yes, create sale. The stock goes down at once.',
    ],
    shots: [{ src: img('08-items-ticked'), caption: 'Ticked items turn yellow' }, { src: img('10-boxes-pieces'), caption: 'Boxes at box price, pieces at piece price' }],
    tip: 'Blue cards are running low. Red cards are out of stock and cannot be sold until you add stock.',
    open: { to: '/items', label: 'Start selling', permission: 'sales.create' },
  },
  {
    id: 'credit', title: 'Credit sales (pay in parts)', icon: HandCoins,
    why: 'A customer or company takes goods now and pays bit by bit until the full amount.',
    steps: [
      'On Items, tick what they take (for example 50 curtains) and tap Create Sale.',
      'Tap “Sell on credit”. Type the customer or company name and what they pay now.',
      'Optional: pick the day they promised to pay next, and how much.',
      'Tap Create credit sale. The goods leave your stock at once (100 curtains → 50 left).',
      'More → Credit sales shows who still owes, who is due today and who is overdue.',
      'When they pay, open their credit sale and tap Collect payment. It adds to what they paid and shows the balance left.',
    ],
    tip: 'You can never take more than what is owed: the amount stops at the balance. When the balance reaches 0 it moves to “Paid in full”.',
    open: { to: '/credit-sales', label: 'Open Credit sales', permission: 'sales.view' },
  },
  {
    id: 'email', title: 'Email: reports and alerts', icon: Mail,
    why: 'Send reports by email and choose which emails you get.',
    steps: [
      'Reports or Stock → Email: pick who gets it (you, a supplier…), tick PDF and/or Excel files, add a message, Send.',
      'Sent to someone else? Buying prices and profit are left out.',
      'More → Email & notifications: switch sign-in alerts, stock alerts and news emails on or off.',
    ],
    open: { to: '/reports', label: 'Open Reports', permission: 'reports.view' },
  },
  {
    id: 'receipts', title: 'Receipts and past sales', icon: Receipt,
    why: 'Send a receipt and look back at what was sold on any day.',
    steps: [
      'After a sale the receipt opens. Tap Send: the PDF opens inside the app.',
      'Share it on WhatsApp or another app, or download it to the phone.',
      'The Sales tab lists sales by day. Use the arrows to change the day.',
      'Tap a sale to see its items, open the receipt again or return items.',
    ],
    shots: [{ src: img('12-receipt'), caption: 'Receipt' }, { src: img('14-sales'), caption: 'Sales by day' }],
    open: { to: '/sales', label: 'Open Sales', permission: 'sales.view' },
  },
  {
    id: 'products', title: 'Products and categories', icon: Boxes,
    why: 'Keep the list of what you sell, with prices and box sizes.',
    steps: [
      'More → Products → +. Type the name and the piece price.',
      'Sold in boxes? Enter pieces in one box (a box of 12 → 12) and the box price.',
      'Pick a category, or tap + New category to make one on the spot.',
      'A photo is optional. You can add it later.',
      'One drink in several sizes (Sobolo small and large)? Tap Sizes → on the new-product screen: type the name once, then each size with its price and how many you have.',
      'Already have the product? Open it → Add another size. When you sell, the sizes show on one card: tap it and choose the size.',
    ],
    shots: [{ src: img('20-new-product'), caption: 'New product' }, { src: img('21-new-category'), caption: 'New category' }],
    open: { to: '/products', label: 'Open Products', permission: 'products.manage' },
  },
  {
    id: 'reports', title: 'Reports and sending files', icon: ChartColumn,
    why: 'See sales, profit and stock, and send them as PDF or Excel.',
    steps: [
      'More → Reports & charts. Choose 7 days, 30 days or This month.',
      'Tap a bar to see one day. Only you see buying prices and profit.',
      'Tap PDF to view the report in the app, then Send or Download.',
      'On the Stock tab, Send gives the supplier what is left and what was sold, without your buying prices.',
    ],
    shots: [{ src: img('22-reports'), caption: 'Reports & charts' }, { src: img('17-stock-send'), caption: 'Send to the supplier' }],
    open: { to: '/reports', label: 'Open Reports', permission: 'reports.view' },
  },
  {
    id: 'fix', title: 'When the stock is not right', icon: Wrench,
    why: 'Correct damaged, lost or found items and count the shelf.',
    steps: [
      'More → Stock adjustments → +: record damaged, expired, lost or found items with a reason.',
      'More → Stock count: type what is really on the shelf. ShopStock shows the differences and fixes them.',
      'Every change is kept in the activity log and cannot be edited later.',
    ],
    shots: [{ src: img('24-adjust'), caption: 'Adjustment' }, { src: img('25-count'), caption: 'Stock count' }],
    open: { to: '/stock-count', label: 'Count stock', permission: 'stock.adjust' },
  },
  {
    id: 'offline', title: 'Offline, sync and updates', icon: CloudOff,
    why: 'Keep selling without internet. Nothing is lost.',
    steps: [
      'No internet? Sell anyway. Sales wait on the phone and are sent when you are back online.',
      'More → Sync & conflicts shows sales waiting to be sent, and any that need fixing.',
      'When a new version is out, a pop-up offers Update now. Your sales stay.',
    ],
    shots: [{ src: img('26-sync'), caption: 'Sync & conflicts' }, { src: img('27-notifications'), caption: 'Notifications' }],
    open: { to: '/sync', label: 'Open Sync', permission: 'sales.create' },
  },
  {
    id: 'developer', title: 'For the developer (support)', icon: LifeBuoy, developer: true,
    why: 'Monitor and configure the system. The developer does not sell, add stock, add products or change prices — that is the shop owner\'s work. He can view stock, sales and reports.',
    steps: [
      'More → Developer tools (yellow section) jumps straight to Users, Email settings, Backups or Clear data.',
      'Users: approve sign-ups, add users, reset passwords, block or unblock.',
      'Access: choose which tabs and actions the shop manager can use.',
      'Look & layout: card style, corners, fonts and text size for everyone.',
      'Devices: every phone and tablet that opens the app gets a code (D-0007) with its make, model and whether it is installed; each person has a code too (U-0002, shown in More). Send a message to a person (all their devices) or to one device: it pops up at once.',
      'App updates: upload the update zip and every phone updates itself (a 10-second countdown, never during a sale). See who is on the latest version, send the update again, or refresh every screen.',
      'Email: mail server and the two mailboxes (passwords stored locked), automatic emails, test email, news to everyone.',
      'Backups: make one now or download one. Danger zone: set stock to 0, clear sales, delete products or empty the shop — needs your password and CLEAR, and a backup is made first (if the backup fails you can choose to continue without one).',
    ],
    shots: [{ src: img('31-support-users'), caption: 'Users' }, { src: img('32-support-access'), caption: 'Access' }],
    open: { to: '/support', label: 'Open Support', permission: 'system.admin' },
  },
]

const ROUTINE = [
  { icon: PackagePlus, title: 'Goods arrive', text: 'Add stock: boxes × pieces' },
  { icon: ShoppingBag, title: 'Customer buys', text: 'Tick items, complete sale' },
  { icon: Receipt, title: 'Send receipt', text: 'WhatsApp or download' },
  { icon: ChartColumn, title: 'End of day', text: 'Check sales and low stock' },
]

const FAQ: [string, string][] = [
  ['Can I record who bought?', 'Yes. In New sale tap “Add customer (optional)” and type a name and/or phone. Earlier customers are suggested as you type. More → Customers shows each customer: what they bought, what they took on credit and what they still owe. Same phone number = same customer.'],
  ['Why can’t I sell a red product?', 'It is out of stock. Add stock first, then it can be sold.'],
  ['I typed the wrong quantity when adding stock.', 'Use More → Stock adjustments, or a stock count, to correct it. The history is kept.'],
  ['A customer brought items back.', 'Open the sale in the Sales tab and tap Return items. They can go back into stock.'],
  ['Does it work without internet?', 'Yes. Selling works offline and sends by itself later.'],
  ['Can I use it on a computer?', 'No. ShopStock opens on phones and tablets only.'],
  ['Who sees my buying prices?', 'Only you. Files sent to suppliers never include them.'],
  ['Do the stock numbers always add up?', 'Yes. Each product shows: received − sold − on credit − damaged = left on the shelf, with a ✓. Every change goes through one stock record, so they always agree.'],
  ['I sell one piece from a box. What happens?', 'Pieces come off the loose pieces first. If there are none, one box is opened: 5 boxes of 10, sell 3 pieces → 4 boxes + 7 pieces.'],
]

export default function Help() {
  const [params] = useSearchParams()
  const can = useAuthStore((s) => s.can)
  const signedIn = useAuthStore((s) => !!s.user)
  const [query, setQuery] = useState('')
  const [open, setOpen] = useState<string | null>(params.get('topic') ?? null)
  const [zoom, setZoom] = useState<string | null>(null)

  const topics = useMemo(() => {
    const q = query.trim().toLowerCase()
    return TOPICS
      .filter((t) => !t.developer || (signedIn && can('system.admin')))
      .filter((t) => !q || [t.title, t.why, ...t.steps, t.tip ?? ''].join(' ').toLowerCase().includes(q))
  }, [query, signedIn, can])

  return (
    <div className="min-h-dvh pb-12">
      <FixedHead>
        <TopBar title="Help & guide" fallback={signedIn ? '/more' : '/login'} />
        <div className="px-5">
          <label className="flex h-12 items-center gap-2 rounded-full bg-card px-4 shadow-soft">
            <Search className="size-5 text-muted" />
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search help: stock, sell, receipt…"
              className="min-w-0 flex-1 bg-transparent outline-none" />
            {query && <button type="button" aria-label="Clear" onClick={() => setQuery('')}><X className="size-4 text-muted" /></button>}
          </label>
        </div>
      </FixedHead>

      <div className="px-5">
        {!query && (
          <>
            <section className="rounded-(--radius-card) bg-sun p-5">
              <p className="flex items-center gap-2 text-[13px] font-medium uppercase tracking-wide opacity-70"><BookOpen className="size-4" /> What ShopStock is for</p>
              <p className="mt-2 text-[19px] font-semibold leading-snug">Count goods in, sell them, and always know what is received, sold and remaining.</p>
              <ul className="mt-3 grid grid-cols-2 gap-2 text-[13.5px]">
                {['Record goods that arrive', 'Sell and send receipts', 'Watch low and finished stock', 'Reports, PDF and Excel'].map((t) => (
                  <li key={t} className="rounded-2xl bg-card/70 px-3 py-2">{t}</li>
                ))}
              </ul>
            </section>

            <h2 className="mb-2 mt-6 text-[18px] font-semibold">Your day in 4 steps</h2>
            <ol className="relative space-y-2">
              {ROUTINE.map(({ icon: Icon, title, text }, i) => (
                <li key={title} className="flex items-center gap-3 rounded-(--radius-card) bg-card p-3 shadow-soft">
                  <span className="grid size-10 shrink-0 place-items-center rounded-full bg-inverse text-white"><Icon className="size-5" strokeWidth={1.75} /></span>
                  <span className="flex-1">
                    <span className="block font-medium">{i + 1}. {title}</span>
                    <span className="block text-[13px] text-muted">{text}</span>
                  </span>
                </li>
              ))}
            </ol>
            <h2 className="mb-2 mt-6 text-[18px] font-semibold">Step-by-step guides</h2>
          </>
        )}

        {topics.length === 0 && <p className="py-10 text-center text-muted">Nothing found for “{query}”.</p>}

        <ul className="space-y-2">
          {topics.map((t) => {
            const expanded = open === t.id || !!query
            const Icon = t.icon
            const showOpen = t.open && signedIn && (!t.open.permission || can(t.open.permission))
            return (
              <li key={t.id} id={t.id} className="scroll-mt-36 overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
                <button type="button" onClick={() => setOpen(open === t.id ? null : t.id)} aria-expanded={expanded}
                  className="tap flex w-full items-center gap-3 p-4 text-left">
                  <span className="grid size-10 shrink-0 place-items-center rounded-full bg-cream-deep"><Icon className="size-5" strokeWidth={1.75} /></span>
                  <span className="min-w-0 flex-1">
                    <span className="block font-semibold">{t.title}</span>
                    <span className="block text-[13px] text-muted">{t.why}</span>
                  </span>
                  <ChevronDown className={`size-5 shrink-0 text-muted transition-transform ${expanded ? 'rotate-180' : ''}`} />
                </button>
                {expanded && (
                  <div className="animate-pop px-4 pb-4">
                    <ol className="space-y-2">
                      {t.steps.map((s, i) => (
                        <li key={s} className="flex gap-3 text-[14.5px] leading-snug">
                          <span className="grid size-6 shrink-0 place-items-center rounded-full bg-sun text-[12px] font-semibold">{i + 1}</span>
                          <span>{s}</span>
                        </li>
                      ))}
                    </ol>
                    {t.shots && (
                      <div className="mt-4 grid grid-cols-2 gap-3">
                        {t.shots.map((s) => (
                          <button key={s.src} type="button" onClick={() => setZoom(s.src)} className="tap text-left">
                            <img src={s.src} alt={s.caption} loading="lazy" className="aspect-[9/16] w-full rounded-2xl border border-line object-cover object-top" />
                            <span className="mt-1 block text-[12px] text-muted">{s.caption}</span>
                          </button>
                        ))}
                      </div>
                    )}
                    {t.tip && <p className="mt-3 rounded-2xl bg-cream-deep px-3 py-2 text-[13.5px]">💡 {t.tip}</p>}
                    {showOpen && (
                      <Link to={t.open!.to} className="tap mt-3 flex h-12 items-center justify-center gap-2 rounded-full bg-inverse font-medium text-white">
                        {t.open!.label} <ArrowRight className="size-4" />
                      </Link>
                    )}
                  </div>
                )}
              </li>
            )
          })}
        </ul>

        {!query && (
          <>
            <h2 className="mb-2 mt-6 text-[18px] font-semibold">Common questions</h2>
            <ul className="divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
              {FAQ.map(([q, a]) => (
                <li key={q}>
                  <details className="group px-4 py-3">
                    <summary className="flex cursor-pointer list-none items-center justify-between gap-2 font-medium">
                      {q}<ChevronDown className="size-4 shrink-0 text-muted transition-transform group-open:rotate-180" />
                    </summary>
                    <p className="mt-2 text-[14px] text-muted">{a}</p>
                  </details>
                </li>
              ))}
            </ul>
            <a href="/guide/index.html" className="tap mt-4 flex items-center gap-3 rounded-(--radius-card) bg-card px-5 py-4 shadow-soft">
              <BookOpen className="size-5" strokeWidth={1.75} />
              <span className="flex-1">Full printable guide</span>
              <ArrowRight className="size-4 text-muted" />
            </a>
            <p className="mt-4 text-center text-[13px] text-muted">Still stuck? Contact the developer, John Seglah.</p>
          </>
        )}
      </div>

      {zoom && (
        <button type="button" onClick={() => setZoom(null)} aria-label="Close picture"
          className="fixed inset-0 z-50 grid place-items-center bg-black/85 p-6">
          <img src={zoom} alt="" className="max-h-full max-w-full rounded-2xl" />
          <span className="absolute right-5 top-[max(env(safe-area-inset-top),16px)] grid size-11 place-items-center rounded-full bg-card text-ink"><X className="size-5" /></span>
        </button>
      )}
    </div>
  )
}
