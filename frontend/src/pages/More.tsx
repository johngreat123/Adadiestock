import { deviceCode } from '../lib/device'
import { Contact, Smartphone, Rocket, BellRing, BookOpen, DatabaseBackup, Mail, Trash2, Users, HandCoins, QrCode, ChartNoAxesColumn, ChevronRight, Download, RefreshCw, ClipboardList, FileUp, History, KeyRound, LifeBuoy, LayoutGrid, LogIn, LogOut, Package, UserPlus, Scale, Settings, type LucideIcon } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { checkForUpdates, type CheckResult } from '../components/UpdatePrompt'
import { SignOutSheet } from '../components/SignOutSheet'
import { EmailPrefsSheet } from '../components/EmailPrefsSheet'
import { ShareLocationRow } from '../components/ShareLocationRow'
import { FixedHead } from '../components/FixedHead'
import { openShareApp } from '../components/ShareAppSheet'
import { TopBar } from '../components/TopBar'
import { isInstalled, openInstallSheet } from '../lib/install'
import { CURRENT, versionLabel } from '../lib/version'
import { useAuthStore } from '../store/useAuthStore'

interface Item {
  to: string
  label: string
  icon: LucideIcon
  permission?: string
  soon?: string
}

const ITEMS: Item[] = [
  { to: '/reports', label: 'Reports & charts', icon: ChartNoAxesColumn, permission: 'reports.view' },
  { to: '/credit-sales', label: 'Credit sales (pay in parts)', icon: HandCoins, permission: 'sales.view' },
  { to: '/customers', label: 'Customers: who bought what', icon: Contact, permission: 'sales.view' },
  { to: '/products', label: 'Products', icon: Package, permission: 'products.view' },
  { to: '/products/import', label: 'Import products (CSV)', icon: FileUp, permission: 'products.manage' },
  { to: '/categories', label: 'Categories', icon: LayoutGrid, permission: 'categories.manage' },
  { to: '/adjustments', label: 'Stock adjustments', icon: Scale, permission: 'stock.adjust' },
  { to: '/stock-count', label: 'Stock count', icon: ClipboardList, permission: 'stock.adjust' },
  { to: '/activity', label: 'Activity log', icon: History, permission: 'activity.view' },
  { to: '/sync', label: 'Sync & conflicts', icon: RefreshCw, permission: 'sales.create' },
  { to: '/settings', label: 'Settings', icon: Settings, permission: 'settings.manage' },
]

const DEV_TOOLS: [string, string, LucideIcon][] = [
  ['', 'All developer tools & checks', LifeBuoy],
  ['#users', 'Users: approve, reset, block', Users],
  ['#email', 'Email settings (mailboxes, passwords)', Mail],
  ['#devices', 'Devices: who uses which phone, send a message', Smartphone],
  ['#updates', 'App updates: update everyone, refresh screens', Rocket],
  ['#backups', 'Backups', DatabaseBackup],
  ['#danger', 'Clear stock, products or sales', Trash2],
]

export default function More() {
  const user = useAuthStore((s) => s.user)
  const can = useAuthStore((s) => s.can)
  const [leaving, setLeaving] = useState(false)
  const [emails, setEmails] = useState(false)
  const items = ITEMS.filter((i) => !i.permission || can(i.permission))

  return (
    <>
      <FixedHead>
        <TopBar title="More" back={false} />
        <div className="px-5">
          <div className="flex items-center gap-4 rounded-(--radius-card) bg-inverse p-5 text-white">
            <span className="grid size-12 shrink-0 place-items-center rounded-full bg-tangerine text-lg font-semibold">{user ? user.name.charAt(0) : '👀'}</span>
            {user ? (
              <div className="min-w-0">
                <p className="truncate text-lg font-semibold">{user.name}</p>
                <p className="truncate text-sm text-white/60">{user.role_label} · {user.email}</p>
                {user.phone && <p className="truncate text-sm text-white/60">{user.phone}</p>}
              </div>
            ) : (
              <div className="min-w-0">
                <p className="truncate text-lg font-semibold">Guest</p>
                <p className="text-sm leading-snug text-white/60">You are looking around with sample figures. Sign in to see your own shop.</p>
              </div>
            )}
          </div>
        </div>
      </FixedHead>
      <div className="px-5 pb-6">

        {can('system.admin') && (
          <section className="mb-4 overflow-hidden rounded-(--radius-card) bg-sun shadow-soft" aria-label="Developer tools">
            <p className="px-5 pt-4 text-[12px] font-semibold uppercase tracking-wide text-ink-soft">Developer tools</p>
            <ul className="divide-y divide-ink/10">
              {DEV_TOOLS.map(([hash, label, Icon]) => (
                <li key={hash}>
                  <Link to={`/support${hash}`} className="tap flex items-center gap-3 px-5 py-3.5">
                    <Icon className="size-5" strokeWidth={1.75} />
                    <span className="flex-1">{label}</span>
                    <ChevronRight className="size-5 opacity-60" />
                  </Link>
                </li>
              ))}
            </ul>
          </section>
        )}

        {items.length > 0 && (
          <ul className="mt-1 divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
            {items.map(({ to, label, icon: Icon, soon }) => (
              <li key={to}>
                {soon ? (
                  <div className="flex items-center gap-3 px-5 py-4 text-muted">
                    <Icon className="size-5" strokeWidth={1.75} />
                    <span className="flex-1">{label}</span>
                    <span className="rounded-full bg-cream-deep px-2.5 py-1 text-[11px] font-medium">{soon}</span>
                  </div>
                ) : (
                  <Link to={to} className="tap flex items-center gap-3 px-5 py-4">
                    <Icon className="size-5" strokeWidth={1.75} />
                    <span className="flex-1">{label}</span>
                    <ChevronRight className="size-5 text-muted" />
                  </Link>
                )}
              </li>
            ))}
          </ul>
        )}

        <ul className="mt-4 divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
          <li>
            <Link to="/help" className="tap flex w-full items-center gap-3 px-5 py-4">
              <BookOpen className="size-5" strokeWidth={1.75} />
              <span className="flex-1 text-left">Help & how to use the app</span>
              <ChevronRight className="size-5 text-muted" />
            </Link>
          </li>
          <li>
            <button type="button" onClick={() => setEmails(true)} className="tap flex w-full items-center gap-3 px-5 py-4">
              <BellRing className="size-5" strokeWidth={1.75} />
              <span className="flex-1 text-left">Email & notifications</span>
              <ChevronRight className="size-5 text-muted" />
            </button>
          </li>
          <li>
            <button type="button" onClick={openShareApp} className="tap flex w-full items-center gap-3 px-5 py-4">
              <QrCode className="size-5" strokeWidth={1.75} />
              <span className="flex-1 text-left">Share app (link or QR code)</span>
              <ChevronRight className="size-5 text-muted" />
            </button>
          </li>
          {!isInstalled() && (
            <li>
              <button type="button" onClick={openInstallSheet} className="tap flex w-full items-center gap-3 px-5 py-4">
                <Download className="size-5" strokeWidth={1.75} />
                <span className="flex-1 text-left">Install app on this phone</span>
                <ChevronRight className="size-5 text-muted" />
              </button>
            </li>
          )}
          {user && <ShareLocationRow />}
          {user ? (
            <>
              <li>
                <Link to="/change-password" className="tap flex items-center gap-3 px-5 py-4">
                  <KeyRound className="size-5" strokeWidth={1.75} />
                  <span className="flex-1">Change password</span>
                  <ChevronRight className="size-5 text-muted" />
                </Link>
              </li>
              <li>
                <button type="button" onClick={() => setLeaving(true)} className="tap flex w-full items-center gap-3 px-5 py-4 text-danger">
                  <LogOut className="size-5" strokeWidth={1.75} />
                  <span className="flex-1 text-left">Sign out</span>
                </button>
              </li>
            </>
          ) : (
            <>
              {/* Not signed in: nothing to sign out of — offer the way in instead. */}
              <li>
                <Link to="/login" className="tap flex items-center gap-3 px-5 py-4 font-medium">
                  <LogIn className="size-5" strokeWidth={1.75} />
                  <span className="flex-1">Sign in</span>
                  <ChevronRight className="size-5 text-muted" />
                </Link>
              </li>
              <li>
                <Link to="/register" className="tap flex items-center gap-3 px-5 py-4 font-medium">
                  <UserPlus className="size-5" strokeWidth={1.75} />
                  <span className="flex-1">Create an account</span>
                  <ChevronRight className="size-5 text-muted" />
                </Link>
              </li>
            </>
          )}
        </ul>
        <UpdateCheck />
        {user && <SignOutSheet open={leaving} onClose={() => setLeaving(false)} />}
        <EmailPrefsSheet open={emails} onClose={() => setEmails(false)} />
      </div>
    </>
  )
}

function UpdateCheck() {
  const user = useAuthStore((s) => s.user)
  const [state, setState] = useState<'idle' | 'busy' | CheckResult>('idle')
  const note = { idle: '', busy: 'Checking…', new: 'New version found', latest: 'You have the latest version', offline: 'You are offline — try again later', error: 'Could not reach the server — try again' }[state]
  async function run() {
    setState('busy')
    setState(await checkForUpdates().catch(() => 'offline' as const))
  }
  return (
    <button type="button" onClick={() => void run()} disabled={state === 'busy'}
      className="tap mt-4 flex w-full items-center gap-3 rounded-(--radius-card) bg-card px-5 py-4 text-left shadow-soft">
      <RefreshCw className={`size-5 ${state === 'busy' ? 'animate-spin' : ''}`} strokeWidth={1.75} />
      <span className="flex-1">
        <span className="block">Check for updates</span>
        <span className="block text-[12.5px] text-muted">ShopStock {versionLabel(CURRENT)}{note && ` · ${note}`}</span>
        {deviceCode() && <span className="block text-[12.5px] text-muted">This device: <b className="text-ink">{deviceCode()}</b>{user ? ` · you are U-${String(user.id).padStart(4, '0')}` : ''}</span>}
      </span>
    </button>
  )
}
