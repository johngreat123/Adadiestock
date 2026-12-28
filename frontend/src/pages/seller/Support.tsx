import { useNotifications } from '../../store/useNotifications'
import { phoneHint, typePhone } from '../../lib/phone'
import { CircleCheck, CircleX, Copy, MessageSquareText, DatabaseBackup, DatabaseZap, KeyRound, LockOpen, Mail, Phone, ShieldAlert, ShieldCheck, Trash2, User, UserCheck, UserPlus, UserX } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import { BottomSheet } from '../../components/BottomSheet'
import { AccessCard } from '../../components/AccessCard'
import { LayoutCard } from '../../components/LayoutCard'
import { AppUpdatesCard, DevicesCard, BackupList, DangerZoneCard, EmailPeopleCard, EmailSettingsCard, MessageSheet, StarterCategoriesCard, ShopOverviewCard, ShopsCard, type MessageTarget } from '../../components/DeveloperTools'
import { ConfirmSheet } from '../../components/ConfirmSheet'
import { Field } from '../../components/Field'
import { TopBar } from '../../components/TopBar'
import { FixedHead } from '../../components/FixedHead'
import { ErrorCard, Pill, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { shortDate, time } from '../../lib/format'
import { ApiError } from '../../services/api'
import { admin, system, type StaffUser } from '../../services/shop'

type Pending = { kind: 'reset' | 'unlock' | 'deactivate' | 'activate' | 'approve' | 'remove'; user: StaffUser }

const ACTION_TEXT: Record<Pending['kind'], { title: string; label: string; body: string }> = {
  approve: { title: 'Let this person in now?', label: 'Yes, let in', body: 'They signed up before sign-ups opened straight away. They can also get in by simply signing in.' },
  reset: { title: 'Reset password?', label: 'Yes, reset', body: 'They are signed out on every phone and get a temporary password to change at sign-in.' },
  unlock: { title: 'Unlock account?', label: 'Yes, unlock', body: 'Clears the failed sign-in count so they can try again now.' },
  deactivate: { title: 'Block this account?', label: 'Yes, block', body: 'They are signed out everywhere and cannot sign in until you unblock them.' },
  activate: { title: 'Unblock this account?', label: 'Yes, unblock', body: 'They can sign in again with their current password.' },
  remove: { title: 'Remove this user?', label: 'Yes, remove', body: 'They are signed out and can never sign in again. Their sales and stock records stay in the reports. Their email can be used again.' },
}

/**
 * Developer (developer) support: shop users (add, approve, reset password,
 * unlock, block, unblock, remove), the nightly checks (backup,
 * activity log, stock), backups, and the go-live checklist.
 */
const JUMPS: [string, string][] = [
  ['users', 'Users'], ['categories', 'Categories'], ['email', 'Email'], ['access', 'Access'], ['look', 'Look'], ['devices', 'Devices'], ['updates', 'App updates'], ['send', 'Email people'], ['backups', 'Backups'], ['danger', 'Clear data'],
]

export default function Support() {
  const { data, error, loading, reload } = useApi(() => system.status(), [])
  const [pending, setPending] = useState<Pending | null>(null)
  const [busy, setBusy] = useState<string | null>(null)
  const [message, setMessage] = useState<{ ok: boolean; text: string } | null>(null)
  const [temp, setTemp] = useState<{ name: string; password: string } | null>(null)
  const [adding, setAdding] = useState(false)
  const [messageTo, setMessageTo] = useState<MessageTarget | null>(null)

  async function run(key: string, task: () => Promise<string>) {
    setBusy(key)
    setMessage(null)
    try {
      setMessage({ ok: true, text: await task() })
      await reload()
    } catch (e) {
      setMessage({ ok: false, text: e instanceof ApiError ? e.message : 'Something went wrong.' })
    } finally {
      setBusy(null)
    }
  }

  async function confirmAction() {
    if (!pending) return
    const { kind, user } = pending
    await run(kind, async () => {
      if (kind === 'reset') {
        const r = await admin.resetPassword(user.id)
        setTemp({ name: user.name, password: r.temporary_password })
        return `Password reset for ${user.name}.`
      }
      if (kind === 'unlock') { await admin.unlock(user.id); return `${user.name} is unlocked.` }
      if (kind === 'remove') { await admin.removeUser(user.id); void useNotifications.getState().load().catch(() => undefined); return `${user.name} was removed.` }
      await admin.setActive(user.id, kind !== 'deactivate')
      if (kind === 'approve') {
        // The "waiting for approval" alert is closed on the server: show that in the bell now.
        void useNotifications.getState().load().catch(() => undefined)
        return `${user.name} is approved and can sign in.`
      }
      return kind === 'activate' ? `${user.name} can sign in again.` : `${user.name} is blocked.`
    })
    setPending(null)
  }

  const failing = data?.checks.filter((c) => !c.ok).length ?? 0
  // Opened from More with #email, #danger…: go to that part once it is shown.
  const loaded = !!data
  useEffect(() => {
    const id = window.location.hash.slice(1)
    if (loaded && id) setTimeout(() => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' }), 300)
  }, [loaded])

  return (
    <>
      <FixedHead>
        <TopBar title="Developer tools" refresh />
        <nav aria-label="Jump to" className="-mb-1 flex gap-2 overflow-x-auto px-5 [scrollbar-width:none]">
          {JUMPS.map(([id, label]) => (
            <a key={id} href={`#${id}`} onClick={(e) => { e.preventDefault(); document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' }); history.replaceState(null, '', `#${id}`) }}
              className={`flex h-10 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium ${id === 'danger' ? 'bg-danger-soft text-danger' : 'bg-card shadow-soft'}`}>{label}</a>
          ))}
        </nav>
      </FixedHead>
      <div className="flex flex-col gap-3 px-5 pb-10">
        {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
        {loading && !data && <Skeleton className="h-96" />}
        {message && (
          <p role="status" className={`rounded-[18px] px-4 py-3 text-[14px] ${message.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>{message.text}</p>
        )}

        {data && (
          <>
            {/* Users */}
            <div id="users" className="scroll-mt-32" />
            <Card title={`Users (${data.owners.length})`}>
              <p className="-mt-1 mb-3 text-[13px] text-muted">Shop users run the shop. You, the developer, also manage users, backups, security and updates.</p>
              <button type="button" onClick={() => setAdding(true)}
                className="flex h-12 w-full items-center justify-center gap-2 rounded-full bg-sun text-[15px] font-medium transition active:scale-[0.99]">
                <UserPlus className="size-5" /> Add user
              </button>
              <ul className="mt-3 flex flex-col divide-y divide-line">
                {[...data.owners].sort((a, b) => Number(b.is_pending) - Number(a.is_pending)).map((u) => (
                  <li key={u.id} className="flex flex-col gap-3 py-4 first:pt-1 last:pb-0">
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <p className="truncate font-semibold">{u.name}</p>
                        <p className="truncate text-[13px] text-muted">{u.email}{u.phone ? ` · ${u.phone}` : ''}</p>
                        <p className="mt-1 text-[12px] text-muted">Last sign-in: {u.last_login_at ? `${shortDate(u.last_login_at)} ${time(u.last_login_at)}` : 'never'}</p>
                      </div>
                      <div className="flex flex-col items-end gap-1">
                        {u.is_pending && <Pill className="bg-sky-500 text-white">Waiting approval</Pill>}
                        {!u.is_active && !u.is_pending && <Pill className="bg-danger-soft text-danger">Blocked</Pill>}
                        {u.is_locked && <Pill className="bg-sun">Locked</Pill>}
                        {u.must_change_password && <Pill className="bg-cream-deep">Must change password</Pill>}
                        {u.email_verified ? <Pill className="bg-leaf text-leaf-ink">Email confirmed</Pill> : <Pill className="bg-cream-deep">Email not confirmed</Pill>}
                        {u.is_active && !u.is_locked && !u.must_change_password && <Pill className="bg-leaf text-leaf-ink">Active</Pill>}
                      </div>
                    </div>
                    {u.is_pending ? (
                      <div className="grid grid-cols-2 gap-2">
                        <ActionButton icon={<UserCheck className="size-4" />} onClick={() => setPending({ kind: 'approve', user: u })}>Approve</ActionButton>
                        <ActionButton icon={<Trash2 className="size-4" />} onClick={() => setPending({ kind: 'remove', user: u })}>Reject</ActionButton>
                      </div>
                    ) : (
                      <div className="grid grid-cols-2 gap-2">
                        <ActionButton icon={<KeyRound className="size-4" />} onClick={() => setPending({ kind: 'reset', user: u })}>Reset password</ActionButton>
                        <ActionButton icon={<LockOpen className="size-4" />} disabled={!u.is_locked} onClick={() => setPending({ kind: 'unlock', user: u })}>Unlock</ActionButton>
                        {u.is_active
                          ? <ActionButton icon={<UserX className="size-4" />} onClick={() => setPending({ kind: 'deactivate', user: u })}>Block</ActionButton>
                          : <ActionButton icon={<UserCheck className="size-4" />} onClick={() => setPending({ kind: 'activate', user: u })}>Unblock</ActionButton>}
                        <ActionButton icon={<Trash2 className="size-4" />} onClick={() => setPending({ kind: 'remove', user: u })}>Remove</ActionButton>
                        <div className="col-span-2">
                          <ActionButton icon={<MessageSquareText className="size-4" />}
                            onClick={() => setMessageTo({ userId: u.id, userName: u.name, device: null, emailVerified: u.email_verified, email: u.email })}>
                            {u.email_verified ? 'Message or email' : 'Message in the app'}
                          </ActionButton>
                        </div>
                      </div>
                    )}
                  </li>
                ))}
              </ul>
              {data.owners.length === 0 && <p className="text-muted">No users yet.</p>}
              <MessageSheet target={messageTo} onClose={() => setMessageTo(null)} />
            </Card>

            <ShopOverviewCard />
            <div id="shops" className="scroll-mt-32"><ShopsCard /></div>
            <div id="categories" className="scroll-mt-32"><StarterCategoriesCard /></div>
            <div id="access" className="scroll-mt-32"><AccessCard /></div>
            <div id="look" className="scroll-mt-32"><LayoutCard /></div>
            <div id="email" className="scroll-mt-32"><EmailSettingsCard /></div>
            <div id="devices" className="scroll-mt-32"><DevicesCard /></div>
            <div id="updates" className="scroll-mt-32"><AppUpdatesCard /></div>
            <div id="send" className="scroll-mt-32"><EmailPeopleCard people={data.owners} /></div>
            <div id="backups" className="scroll-mt-32" />

            {/* Nightly checks */}
            <Card title="Nightly checks">
              <ul className="flex flex-col gap-2.5">
                <Status ok={!!data.last_backup?.ok} label="Backup"
                  detail={data.last_backup ? (data.last_backup.ok ? `${when(data.last_backup.at)}${data.last_backup.offsite ? ' · copied off the server' : ' · NOT copied off the server'}` : `Failed ${when(data.last_backup.at)}: ${data.last_backup.error ?? ''}`) : 'Never run'} />
                <Status ok={!!data.audit?.ok} label="Activity log intact"
                  detail={data.audit ? (data.audit.ok ? `${data.audit.entries} entries · ${when(data.audit.at)}` : `Broken at entry #${data.audit.broken_at} · ${when(data.audit.at)}`) : 'Never checked'} />
                <Status ok={data.pending_updates === 0} label="Database up to date"
                  detail={data.pending_updates === 0 ? 'No updates waiting' : `${data.pending_updates} update(s) waiting — tap Update database`} />
                <Status ok={data.stock_mismatches === 0} label="Stock matches the ledger"
                  detail={data.stock_mismatches === 0 ? 'Every product matches (checked now)' : `${data.stock_mismatches} product(s) differ — run shopstock:reconcile-stock`} />
              </ul>
              <div className="mt-3 grid grid-cols-2 gap-2">
                {data.pending_updates > 0 && (
                  <ActionButton icon={<DatabaseZap className="size-4" />} disabled={busy !== null}
                    onClick={() => void run('migrate', async () => (await system.migrate()).message)}>
                    {busy === 'migrate' ? 'Updating…' : 'Update database'}
                  </ActionButton>
                )}
                <ActionButton icon={<DatabaseBackup className="size-4" />} disabled={busy !== null}
                  onClick={() => void run('backup', async () => { const r = await system.backup(); return `Backup made: ${r.name} (${kb(r.size)})${r.offsite ? ', copied off the server' : ''}.` })}>
                  {busy === 'backup' ? 'Backing up…' : 'Back up now'}
                </ActionButton>
                <ActionButton icon={<ShieldCheck className="size-4" />} disabled={busy !== null}
                  onClick={() => void run('audit', async () => { const r = await system.auditCheck(); return r.ok ? `Activity log intact: ${r.entries} entries.` : `Activity log broken at entry #${r.broken_at}.` })}>
                  {busy === 'audit' ? 'Checking…' : 'Check log now'}
                </ActionButton>
              </div>
              <BackupList backups={data.backups} />
            </Card>

            {/* Security */}
            <Card title="Security" note="Last 24 hours">
              <div className="grid grid-cols-3 gap-2 text-center">
                <Stat value={data.security.failed_logins_24h} label="Wrong passwords" />
                <Stat value={data.security.lockouts_24h} label="Accounts locked" />
                <Stat value={data.security.blocked.length} label="Addresses blocked" warn={data.security.blocked.length > 0} />
              </div>
              {data.security.blocked.length > 0 && (
                <ul className="mt-3 divide-y divide-line">
                  {data.security.blocked.map((b) => (
                    <li key={b.ip} className="flex items-start justify-between gap-3 py-2.5">
                      <span className="min-w-0">
                        <span className="flex items-center gap-1.5 font-mono text-[14px] font-medium"><ShieldAlert className="size-4 text-danger" /> {b.ip}</span>
                        <span className="block text-[12px] text-muted">{b.reason}</span>
                        <span className="block text-[12px] text-muted">Until {when(b.until)}</span>
                      </span>
                      <button type="button" disabled={busy !== null} onClick={() => void run('unblock', async () => { await system.unblock(b.ip); return `${b.ip} can connect again.` })}
                        className="h-9 shrink-0 rounded-full bg-cream-deep px-3 text-[13px] font-medium">Unblock</button>
                    </li>
                  ))}
                </ul>
              )}
              {data.security.recent.length > 0 && (
                <>
                  <p className="mt-4 text-[13px] font-semibold">Recent sign-in activity</p>
                  <ul className="mt-1 divide-y divide-line">
                    {data.security.recent.map((e, i) => (
                      <li key={i} className="flex justify-between gap-3 py-2 text-[13px]">
                        <span className="min-w-0">
                          <span className={e.action === 'auth.login' ? '' : 'text-danger'}>{SECURITY_LABEL[e.action] ?? e.action}</span>
                          {e.detail && <span className="text-muted"> · {e.detail}</span>}
                          {e.ip && <span className="block font-mono text-[11.5px] text-muted">{e.ip}</span>}
                        </span>
                        <span className="shrink-0 text-muted">{when(e.at)}</span>
                      </li>
                    ))}
                  </ul>
                </>
              )}
              <p className="mt-3 text-[12px] text-muted">Automatic: 5 wrong passwords lock the account for 15 min; 15 failed sign-ins from one address block it for 1 hour; hacking tools and attack probes are blocked for 24 hours.</p>
            </Card>

            {/* Backups */}
            <Card title="Backups" note={data.offsite_configured ? 'Encrypted · kept here and off the server' : 'Encrypted · only on this server'}>
              {data.backups.length === 0 && <p className="text-muted">No backups yet.</p>}
              <ul className="divide-y divide-line">
                {data.backups.map((b) => (
                  <li key={b.name} className="flex items-center justify-between gap-3 py-2.5">
                    <span className="min-w-0">
                      <span className="block truncate text-[14px] font-medium">{shortDate(b.created_at)} · {time(b.created_at)}</span>
                      <span className="block truncate text-[12px] text-muted">{b.name}</span>
                    </span>
                    <span className="shrink-0 text-right text-[12px] text-muted">{kb(b.size)}<br />{b.offsite ? 'off-site ✓' : 'local only'}</span>
                  </li>
                ))}
              </ul>
              <p className="mt-2 text-[12px] text-muted">Restore from the server terminal: php artisan shopstock:restore &lt;file&gt;</p>
            </Card>

            {/* Go-live checklist */}
            <Card title="Go-live checklist" note={failing === 0 ? 'Ready for production' : `${failing} to fix before going live`}>
              <ul className="flex flex-col gap-2.5">
                {data.checks.map((c) => <Status key={c.key} ok={c.ok} label={c.label} detail={c.ok ? undefined : c.fix} />)}
              </ul>
            </Card>

            <div id="danger" className="scroll-mt-32"><DangerZoneCard onDone={() => void reload()} /></div>

            <p className="px-1 text-center text-[12px] text-muted">
              {data.app.environment} · PHP {data.app.php} · Laravel {data.app.laravel}{data.app.debug ? ' · debug on' : ''}
            </p>
          </>
        )}
      </div>

      {pending && (
        <ConfirmSheet open title={ACTION_TEXT[pending.kind].title} confirmLabel={ACTION_TEXT[pending.kind].label}
          tone={pending.kind === 'deactivate' || pending.kind === 'remove' ? 'danger' : 'ink'} busy={busy !== null}
          onCancel={() => setPending(null)} onConfirm={() => void confirmAction()}>
          <p className="font-semibold">{pending.user.name}</p>
          <p className="mt-1 text-[14px] text-ink-soft">{ACTION_TEXT[pending.kind].body}</p>
        </ConfirmSheet>
      )}

      {adding && (
        <AddUserSheet onClose={() => setAdding(false)} onAdded={(name, password) => {
          setAdding(false)
          setTemp({ name, password })
          setMessage({ ok: true, text: `${name} was added.` })
          void reload()
        }} />
      )}

      {temp && <TempPassword name={temp.name} password={temp.password} onClose={() => setTemp(null)} />}
    </>
  )
}

/** Developer adds a shop user; they get a temporary password to change at first sign-in. */
function AddUserSheet({ onClose, onAdded }: { onClose: () => void; onAdded: (name: string, password: string) => void }) {
  const [form, setForm] = useState({ name: '', email: '', phone: '' })
  const [error, setError] = useState<ApiError | null>(null)
  const [busy, setBusy] = useState(false)

  async function save() {
    setBusy(true)
    setError(null)
    try {
      const r = await admin.createUser(form)
      onAdded(r.user.name, r.temporary_password)
    } catch (e) {
      setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong.'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <BottomSheet open onClose={onClose} title="Add user">
      <form onSubmit={(e) => { e.preventDefault(); void save() }} noValidate className="flex flex-col gap-3">
        {error && Object.keys(error.errors).length === 0 && <p role="alert" className="rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error.message}</p>}
        <Field label="Name" hideLabel icon={User} placeholder="Full name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} error={error?.field('name')} />
        <Field label="Email" hideLabel icon={Mail} type="email" inputMode="email" autoCapitalize="none" placeholder="Email (their login)" value={form.email}
          onChange={(e) => setForm({ ...form, email: e.target.value })} error={error?.field('email')} />
        <Field label="Phone" hideLabel icon={Phone} type="tel" inputMode="tel" placeholder="Phone (optional), e.g. 024 123 4567" value={form.phone} onChange={(e) => setForm({ ...form, phone: typePhone(e.target.value) })} error={error?.field('phone') ?? phoneHint(form.phone) ?? undefined} />
        <p className="ml-4 text-[13px] text-muted">You get a temporary password to give them. They choose their own at first sign-in.</p>
        <button type="submit" disabled={busy} className="mt-2 h-14 rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-60">
          {busy ? 'Adding…' : 'Add user'}
        </button>
      </form>
    </BottomSheet>
  )
}

/** Shown once: the server never stores or shows it again. */
function TempPassword({ name, password, onClose }: { name: string; password: string; onClose: () => void }) {
  const [copied, setCopied] = useState<boolean | 'failed'>(false)

  async function copy() {
    try {
      await navigator.clipboard.writeText(password)
      setCopied(true)
    } catch {
      setCopied('failed') // no copy on this browser: the password is selectable
    }
  }

  return (
    <BottomSheet open onClose={onClose} title="Temporary password">
      <p className="text-[14px] text-ink-soft">Give this to {name} privately (call or in person). It is shown only once; they must choose a new password when they sign in.</p>
      <p className="mt-4 select-all rounded-(--radius-card) bg-card p-5 text-center font-mono text-[22px] font-semibold tracking-wide shadow-soft">{password}</p>
      {copied === 'failed' && <p role="status" className="mt-2 text-center text-[13px] text-muted">This phone cannot copy here: press and hold the password to copy it.</p>}
      <div className="mt-4 grid grid-cols-2 gap-2">
        <button type="button" onClick={() => void copy()} className="flex h-14 items-center justify-center gap-2 rounded-full bg-cream-deep font-medium"><Copy className="size-4" /> {copied === true ? 'Copied' : 'Copy'}</button>
        <button type="button" onClick={onClose} className="h-14 rounded-full bg-inverse font-medium text-white">Done</button>
      </div>
    </BottomSheet>
  )
}

function Card({ title, note, children }: { title: string; note?: string; children: ReactNode }) {
  return (
    <section className="rounded-(--radius-card) bg-card p-4 shadow-soft" aria-label={title}>
      <div className="mb-3 flex items-baseline justify-between gap-2">
        <h2 className="text-[17px] font-semibold">{title}</h2>
        {note && <span className="text-right text-[12px] text-muted">{note}</span>}
      </div>
      {children}
    </section>
  )
}

function Status({ ok, label, detail }: { ok: boolean; label: string; detail?: string }) {
  return (
    <li className="flex items-start gap-2.5">
      {ok
        ? <CircleCheck className="mt-0.5 size-5 shrink-0 text-leaf-ink" aria-label="OK" />
        : <CircleX className="mt-0.5 size-5 shrink-0 text-danger" aria-label="Needs attention" />}
      <span className="min-w-0">
        <span className="block text-[14px] font-medium">{label}</span>
        {detail && <span className="block text-[12.5px] text-muted">{detail}</span>}
      </span>
    </li>
  )
}

function ActionButton({ icon, children, onClick, disabled }: { icon: ReactNode; children: ReactNode; onClick: () => void; disabled?: boolean }) {
  return (
    <button type="button" onClick={onClick} disabled={disabled}
      className="flex h-11 items-center justify-center gap-1.5 rounded-full bg-cream-deep px-3 text-[13.5px] font-medium disabled:opacity-40">
      {icon} {children}
    </button>
  )
}

const SECURITY_LABEL: Record<string, string> = {
  'auth.login': 'Signed in', 'auth.login_failed': 'Wrong password', 'auth.locked': 'Account locked',
  'security.ip_blocked': 'Address blocked', 'security.ip_unblocked': 'Address unblocked',
}

function Stat({ value, label, warn = false }: { value: number; label: string; warn?: boolean }) {
  return (
    <div className={`rounded-[16px] px-2 py-3 ${warn ? 'bg-danger-soft text-danger' : 'bg-cream-deep'}`}>
      <p className="text-[22px] font-semibold tabular-nums">{value}</p>
      <p className="text-[11.5px] leading-tight">{label}</p>
    </div>
  )
}

function when(iso: string): string {
  return `${shortDate(iso)} ${time(iso)}`
}

function kb(bytes: number): string {
  return bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`
}
