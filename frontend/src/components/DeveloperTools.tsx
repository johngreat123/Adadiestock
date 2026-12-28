import { AlertTriangle, CheckCircle2, Clock, Eye, EyeOff, KeyRound, Laptop, MessageSquareText, Smartphone, Tablet, X, Download, Loader2, Mail, Megaphone, RefreshCw, Rocket, Send, Store, Trash2 } from 'lucide-react'
import { ask } from './AskDialog'
import { useEffect, useState, type ReactNode } from 'react'
import { BottomSheet } from './BottomSheet'
import { ConfirmSheet } from './ConfirmSheet'
import { Field } from './Field'
import { useApi } from '../hooks/useApi'
import { money, shortDate, time } from '../lib/format'
import { ApiError } from '../services/api'
import { system, type DangerAction, type MailCheck, type MailSettings, type MailSettingsInput, type RelayInput, type StarterCategoryList, type ReleaseInfo, type DeviceSummary } from '../services/shop'
import { CURRENT, versionLabel } from '../lib/version'
import { useAuthStore } from '../store/useAuthStore'

/* Developer-only cards for Support: the shop, email settings, emailing people, backups, danger zone. */

function Card({ title, icon, note, children, tone = 'bg-card' }: { title: string; icon: ReactNode; note?: string; children: ReactNode; tone?: string }) {
  return (
    <section className={`rounded-(--radius-card) p-4 shadow-soft ${tone}`} aria-label={title}>
      <h2 className="flex items-center gap-2 text-[17px] font-semibold">{icon}{title}</h2>
      {note && <p className="mt-0.5 text-[13px] text-muted">{note}</p>}
      <div className="mt-3">{children}</div>
    </section>
  )
}

const msg = (e: unknown) => e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'Something went wrong. Try again.'

/* ------------------------------ The shop ------------------------------ */

export function ShopOverviewCard() {
  const { data } = useApi(() => system.shop(), [])
  if (!data) return null
  const c = data.counts
  return (
    <Card title={data.name || 'The shop'} icon={<Store className="size-5" />} note="All shops together, at a glance">
      <div className="grid grid-cols-3 gap-2 text-center">
        {[[c.products, 'Products'], [c.pieces, 'Pieces in stock'], [c.categories, 'Categories'], [c.deliveries, 'Deliveries'], [c.sales, 'Sales'], [money(c.sales_value), 'Sold value']].map(([v, l]) => (
          <div key={String(l)} className="rounded-2xl bg-cream-deep px-2 py-2.5">
            <p className="text-[16px] font-semibold tabular-nums">{v}</p>
            <p className="text-[11.5px] text-muted">{l}</p>
          </div>
        ))}
      </div>
      <ul className="mt-3 divide-y divide-line">
        {data.owners.map((o) => (
          <li key={o.id} className="flex items-center justify-between gap-2 py-2 text-[13.5px]">
            <span className="min-w-0"><span className="block truncate font-medium">{o.name}</span><span className="block truncate text-muted">{o.phone ?? ''} {o.email}</span></span>
            <span className={`shrink-0 rounded-full px-2.5 py-1 text-[11.5px] font-medium ${o.pending ? 'bg-sky-500 text-white' : o.active ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>
              {o.pending ? 'Waiting' : o.active ? (o.last_login_at ? `Seen ${shortDate(o.last_login_at)}` : 'Active') : 'Blocked'}
            </span>
          </li>
        ))}
      </ul>
    </Card>
  )
}

/* ------------------------------ Every shop ----------------------------- */

/** Each person has their own shop. Hide one (its people cannot open it; nothing is lost) or remove it with everything in it. */
export function ShopsCard() {
  const { data, reload } = useApi(() => system.shops(), [])
  const [busy, setBusy] = useState<string | null>(null)
  const [note, setNote] = useState<{ ok: boolean; text: string } | null>(null)
  if (!data) return null

  async function act(key: string, fn: () => Promise<unknown>, ok: string) {
    setBusy(key); setNote(null)
    try { await fn(); await reload(); setNote({ ok: true, text: ok }) } catch (e) { setNote({ ok: false, text: msg(e) }) } finally { setBusy(null) }
  }
  const hide = async (id: number, name: string) => {
    const reason = await ask.text({
      title: `Close ${name} for now?`, body: 'Its people cannot open it until you show it again. Nothing is lost.',
      label: 'Reason they will see (optional)', placeholder: 'e.g. Closed for stock-taking', optional: true, confirmLabel: 'Close shop', maxLength: 200,
    })
    if (reason !== null) void act('hide-' + id, () => system.hideShop(id, reason), `${name} is hidden.`)
  }
  const remove = async (id: number, name: string) => {
    const typed = await ask.text({
      title: `Remove ${name}?`, tone: 'danger',
      body: 'This removes the shop and EVERYTHING in it: products, photos, stock, sales and credit sales. It cannot be undone.',
      label: `Type the shop name to confirm: ${name}`, placeholder: name, mustMatch: name, confirmLabel: 'Remove for ever',
    })
    if (typed !== null) void act('remove-' + id, () => system.removeShop(id, typed), `${name} was removed.`)
  }

  return (
    <Card title={`Shops (${data.length})`} icon={<Store className="size-5" />} note="Each person sees only their own shop">
      {data.length === 0 && <p className="text-[13.5px] text-muted">No shops yet. People create theirs when they first sign in.</p>}
      <ul className="divide-y divide-line">
        {data.map((s) => (
          <li key={s.id} className="py-3">
            <div className="flex items-start justify-between gap-2">
              <span className="min-w-0">
                <span className="block truncate text-[15px] font-semibold">{s.name}</span>
                <span className="block truncate text-[12.5px] text-muted">{s.owner ? `${s.owner.name} · ${s.owner.phone ?? s.owner.email}` : 'No owner'}</span>
                <span className="block text-[12.5px] text-muted">{s.products} products · {s.sales} sales · {money(Number(s.sales_value))}{s.users > 1 ? ` · ${s.users} people` : ''}</span>
                {s.hidden && <span className="mt-1 block text-[12.5px] text-danger">Hidden{s.hidden_reason ? `: ${s.hidden_reason}` : ''}</span>}
              </span>
              <span className={`shrink-0 rounded-full px-2.5 py-1 text-[11.5px] font-medium ${s.hidden ? 'bg-danger-soft text-danger' : 'bg-leaf text-leaf-ink'}`}>{s.hidden ? 'Hidden' : 'Open'}</span>
            </div>
            <div className="mt-2 flex gap-2">
              {s.hidden
                ? <button type="button" disabled={busy !== null} onClick={() => void act('show-' + s.id, () => system.showShop(s.id), `${s.name} is open again.`)} className="flex h-9 items-center gap-1.5 rounded-full border border-line px-3 text-[13px] font-medium disabled:opacity-60">{busy === 'show-' + s.id ? <Loader2 className="size-3.5 animate-spin" /> : <Eye className="size-3.5" />} Show</button>
                : <button type="button" disabled={busy !== null} onClick={() => void hide(s.id, s.name)} className="flex h-9 items-center gap-1.5 rounded-full border border-line px-3 text-[13px] font-medium disabled:opacity-60">{busy === 'hide-' + s.id ? <Loader2 className="size-3.5 animate-spin" /> : <EyeOff className="size-3.5" />} Hide</button>}
              <button type="button" disabled={busy !== null} onClick={() => void remove(s.id, s.name)} className="flex h-9 items-center gap-1.5 rounded-full px-3 text-[13px] font-medium text-danger disabled:opacity-60">{busy === 'remove-' + s.id ? <Loader2 className="size-3.5 animate-spin" /> : <Trash2 className="size-3.5" />} Remove</button>
            </div>
          </li>
        ))}
      </ul>
      {note && <p role="status" className={`mt-2 rounded-2xl px-3 py-2 text-[13.5px] ${note.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>{note.text}</p>}
    </Card>
  )
}

/* ------------------------------- Email -------------------------------- */

export function EmailSettingsCard() {
  const me = useAuthStore((s) => s.user)
  const { data, reload } = useApi(() => system.mail(), [])
  const [form, setForm] = useState<MailSettingsInput | null>(null)
  const [busy, setBusy] = useState<string | null>(null)
  const [note, setNote] = useState<{ ok: boolean; text: string } | null>(null)
  const [testTo, setTestTo] = useState(me?.email ?? '')
  const [checks, setChecks] = useState<Partial<Record<'account' | 'info', MailCheck>>>({})

  async function check(sender: 'account' | 'info') {
    setBusy('check-' + sender); setNote(null)
    try { const r = await system.checkMail(sender); setChecks((c) => ({ ...c, [sender]: r.check })) }
    catch (e) { setChecks((c) => ({ ...c, [sender]: { ok: false, sender, address: '', message: msg(e), server: null } })) }
    finally { setBusy(null) }
  }

  useEffect(() => {
    if (data) setForm({ host: data.host, port: data.port, encryption: data.encryption, from_name: data.from_name, account_address: data.account_address, account_password: '', info_address: data.info_address, info_password: '', events: data.events })
  }, [data])

  if (!data || !form) return null
  const set = <K extends keyof MailSettingsInput>(k: K, v: MailSettingsInput[K]) => setForm({ ...form, [k]: v })

  async function act(key: string, fn: () => Promise<MailSettings | void>, ok: string) {
    setBusy(key); setNote(null)
    try { await fn(); await reload(); setNote({ ok: true, text: ok }) } catch (e) { setNote({ ok: false, text: msg(e) }) } finally { setBusy(null) }
  }

  return (
    <Card title="Email" icon={<Mail className="size-5" />} note="Sign-up, sign-in alerts, password codes, reports and news">
      <p className={`mb-3 rounded-2xl px-3 py-2 text-[13px] ${data.ready ? 'bg-leaf text-leaf-ink' : 'bg-sun'}`}>
        {!data.ready ? 'Not set up: no email is sent yet. Fill in the server and a mailbox password.'
          : data.relay_ready ? `Ready: emails go out from your mailboxes through ${data.relay_host} (best for the inbox).`
          : 'Ready: emails go out from your mailboxes. Emails landing in spam? Set up an email service below.'}
      </p>
      <div className="flex flex-col gap-3">
        <Field label="Mail server (SMTP)" value={form.host} onChange={(e) => set('host', e.target.value.trim())} placeholder="mail.yourdomain.com" autoCapitalize="none" />
        <div className="grid grid-cols-2 gap-2">
          <Field label="Port" inputMode="numeric" value={String(form.port)} onChange={(e) => set('port', Number(e.target.value.replace(/\D/g, '')) || 0)} />
          <div>
            <p className="mb-2 ml-4 text-[13px] font-medium text-muted">Security</p>
            <div className="flex h-14 gap-1 rounded-full bg-cream-deep p-1">
              {(['ssl', 'tls'] as const).map((v) => (
                <button key={v} type="button" onClick={() => setForm({ ...form, encryption: v, port: v === 'ssl' ? 465 : 587 })}
                  className={`flex-1 rounded-full text-[14px] font-medium ${form.encryption === v ? 'bg-inverse text-white' : ''}`}>{v.toUpperCase()}</button>
              ))}
            </div>
          </div>
        </div>
        <Field label="Sender name" value={form.from_name} onChange={(e) => set('from_name', e.target.value)} />
        <Mailbox title="Account mailbox" hint="Welcome, sign-in alerts, password codes" address={form.account_address} isSet={data.account_password_set}
          onAddress={(v) => set('account_address', v)} password={form.account_password} onPassword={(v) => set('account_password', v)}
          fromServer={data.sources?.account_password === 'env'} result={checks.account} checking={busy === 'check-account'} onCheck={() => void check('account')} disabled={busy !== null} />
        <Mailbox title="Info mailbox" hint="Reports, exports and news" address={form.info_address} isSet={data.info_password_set}
          onAddress={(v) => set('info_address', v)} password={form.info_password} onPassword={(v) => set('info_password', v)}
          fromServer={data.sources?.info_password === 'env'} result={checks.info} checking={busy === 'check-info'} onCheck={() => void check('info')} disabled={busy !== null} />
        <p className="-mt-1 px-1 text-[12px] text-muted">Save first, then “Check sign-in”: it signs in to the mail server without sending an email.</p>

        <RelayBox data={data} onSaved={reload} />

        <div>
          <p className="mb-1 text-[13px] font-semibold">Automatic emails</p>
          <ul className="divide-y divide-line">
            {Object.entries(data.event_labels).map(([k, label]) => (
              <li key={k}>
                <label className="flex items-center justify-between gap-3 py-2.5 text-[14px]">
                  {label}
                  <Toggle on={form.events[k] ?? true} onChange={(v) => set('events', { ...form.events, [k]: v })} />
                </label>
              </li>
            ))}
          </ul>
        </div>

        <button type="button" disabled={busy !== null} onClick={() => void act('save', () => system.updateMail(form), 'Email settings saved.')}
          className="flex h-12 items-center justify-center gap-2 rounded-full bg-inverse font-medium text-white disabled:opacity-60">
          {busy === 'save' && <Loader2 className="size-4 animate-spin" />} Save email settings
        </button>

        <div className="rounded-2xl bg-cream-deep p-3">
          <p className="text-[13px] font-semibold">Send a test email</p>
          <input value={testTo} onChange={(e) => setTestTo(e.target.value)} type="email" aria-label="Test email address"
            className="mt-2 h-11 w-full rounded-full bg-card px-4 outline-none" />
          <div className="mt-2 grid grid-cols-2 gap-2">
            {(['account', 'info'] as const).map((s) => (
              <button key={s} type="button" disabled={busy !== null || !testTo}
                onClick={() => void act('test-' + s, () => system.testMail(testTo, s), `Test sent from the ${s} mailbox to ${testTo}.`)}
                className="flex h-10 items-center justify-center gap-1.5 rounded-full bg-card text-[13px] font-medium disabled:opacity-60">
                {busy === 'test-' + s ? <Loader2 className="size-4 animate-spin" /> : <Send className="size-4" />} From {s}
              </button>
            ))}
          </div>
          <p className="mt-2 text-[12px] text-muted">Save first. A test sends a real email.</p>
        </div>

        {data.sources && Object.values(data.sources).includes('saved') && (
          <button type="button" disabled={busy !== null}
            onClick={() => void ask.confirm({ title: 'Use the server\'s email settings?', body: 'The email settings saved in the app are forgotten, and the server\'s own settings are used.', confirmLabel: 'Yes, use them', tone: 'danger' })
              .then((yes) => { if (yes) void act('reset', async () => { await system.resetMail(); setChecks({}) }, 'Now using the server\'s email settings.') })}
            className="flex h-10 items-center justify-center gap-1.5 rounded-full border border-line text-[13px] font-medium disabled:opacity-60">
            {busy === 'reset' ? <Loader2 className="size-4 animate-spin" /> : <RefreshCw className="size-4" />} Use the server's settings instead
          </button>
        )}

        {note && <p role="status" className={`rounded-2xl px-3 py-2 text-[13.5px] ${note.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>{note.text}</p>}
        {data.last_error && <p className="text-[12.5px] text-danger">Last problem ({shortDate(data.last_error.at)} {time(data.last_error.at)}): {data.last_error.error}</p>}
        {data.log && data.log.length > 0 && (
          <div>
            <div className="mb-1 flex items-center justify-between">
              <p className="text-[13px] font-semibold">Recent emails</p>
              <button type="button" disabled={busy !== null}
                onClick={() => void ask.confirm({ title: 'Clear the whole email log?', body: 'Every entry in Recent emails is removed. The emails themselves were already sent.', confirmLabel: 'Yes, clear', tone: 'danger' })
                  .then((yes) => { if (yes) void act('log-all', () => system.clearMailLog(), 'Email log cleared.') })}
                className="flex h-8 items-center gap-1 rounded-full border border-line px-3 text-[12.5px] font-medium disabled:opacity-60">
                {busy === 'log-all' ? <Loader2 className="size-3.5 animate-spin" /> : <Trash2 className="size-3.5" />} Clear all
              </button>
            </div>
            <ul className="divide-y divide-line text-[12.5px]">
              {data.log.slice(0, 8).map((l) => (
                <li key={l.id} className="relative py-2 pr-10">
                  <button type="button" disabled={busy !== null} aria-label={`Remove “${l.subject}” from the log`}
                    onClick={() => void act('log-' + l.id, () => system.clearMailLog(l.id), 'Removed from the log.')}
                    className="absolute top-1.5 right-0 grid size-8 place-items-center rounded-full text-muted disabled:opacity-60">
                    {busy === 'log-' + l.id ? <Loader2 className="size-4 animate-spin" /> : <X className="size-4" />}
                  </button>
                  <span className={`mr-1.5 rounded-full px-2 py-0.5 text-[11px] font-semibold ${l.status === 'sent' ? 'bg-leaf text-leaf-ink' : l.status === 'failed' ? 'bg-danger-soft text-danger' : 'bg-cream-deep'}`}>{l.status === 'logged' ? 'not sent' : l.status}</span>
                  {l.subject} <span className="text-muted">· {l.at ? `${shortDate(l.at)} ${time(l.at)}` : ''} · to {l.to.join(', ')}</span>
                  {l.error && <span className="mt-0.5 block text-danger">{l.error}</span>}
                </li>
              ))}
            </ul>
          </div>
        )}
        {data.last_sent && <p className="text-[12.5px] text-muted">Last email sent {shortDate(data.last_sent.at)} {time(data.last_sent.at)}: “{data.last_sent.subject}”{data.last_sent.via === 'log' ? ' (not really sent: email is not set up)' : ''}</p>}
      </div>
    </Card>
  )
}

/**
 * The email service: Gmail and Outlook trust big senders (Brevo, Mailgun,
 * SendGrid, Zoho) far more than a shared web host's mail server, so mail
 * sent through one lands in the inbox, not in spam. The emails still come
 * from the same addresses; if the service refuses, the mailbox sends it.
 */
function RelayBox({ data, onSaved }: { data: MailSettings; onSaved: () => Promise<unknown> | void }) {
  const [f, setF] = useState<RelayInput>({ relay_host: data.relay_host, relay_port: data.relay_port || 587, relay_encryption: data.relay_encryption || 'tls', relay_username: data.relay_username, relay_password: '' })
  const [open, setOpen] = useState(data.relay_ready)
  const [busy, setBusy] = useState<string | null>(null)
  const [result, setResult] = useState<{ ok: boolean; text: string; server?: string | null } | null>(null)
  const [show, setShow] = useState(false)
  const [locked, setLocked] = useState(true)

  async function run(key: string, fn: () => Promise<{ ok: boolean; text: string; server?: string | null }>) {
    setBusy(key); setResult(null)
    try { setResult(await fn()); await onSaved() } catch (e) { setResult({ ok: false, text: msg(e) }) } finally { setBusy(null) }
  }
  const save = () => run('save', async () => {
    await system.updateMail(f.relay_password ? f : { ...f, relay_password: undefined })
    const r = await system.checkMail('relay')
    setF((x) => ({ ...x, relay_password: '' }))
    return { ok: r.check.ok, text: r.check.ok ? `Saved. ${r.check.message}` : `Saved, but: ${r.check.message}`, server: r.check.server }
  })
  const off = async () => {
    if (!await ask.confirm({ title: 'Stop using the email service?', body: 'Emails go out from your mailboxes\' own server again. Its login and key are forgotten.', confirmLabel: 'Yes, stop', tone: 'danger' })) return
    void run('off', async () => { await system.updateMail({ relay_off: true }); setF({ relay_host: '', relay_port: 587, relay_encryption: 'tls', relay_username: '', relay_password: '' }); setOpen(false); return { ok: true, text: 'Email service turned off.' } })
  }
  const preset = (host: string, port = 587) => setF((x) => ({ ...x, relay_host: host, relay_port: port, relay_encryption: port === 465 ? 'ssl' : 'tls' }))
  const box = 'h-11 w-full rounded-full bg-card px-4 outline-none focus:ring-2 focus:ring-ink'

  return (
    <div className="rounded-2xl bg-cream p-3">
      <div className="flex items-start justify-between gap-2">
        <span>
          <span className="block text-[14px] font-semibold">Email service (keeps email out of spam)</span>
          <span className="block text-[12.5px] text-muted">{data.relay_ready ? `On: every email goes through ${data.relay_host}.` : 'Off: emails go from your web host’s mail server.'}</span>
        </span>
        {!open && <button type="button" onClick={() => setOpen(true)} className="h-9 shrink-0 rounded-full bg-sun px-3 text-[13px] font-medium">Set up</button>}
      </div>
      {open && (
        <div className="mt-2 flex flex-col gap-2">
          <p className="text-[12.5px] text-ink-soft">
            Make a free account with an email service (Brevo: 300 emails a day free), add your domain there and the DNS records it shows (cPanel → Zone Editor), then copy its <b>SMTP server, login and key</b> here.
          </p>
          <div className="flex flex-wrap gap-1.5">
            {([['Brevo', 'smtp-relay.brevo.com'], ['Mailgun', 'smtp.mailgun.org'], ['SendGrid', 'smtp.sendgrid.net'], ['Zoho', 'smtp.zoho.com']] as const).map(([name, host]) => (
              <button key={host} type="button" onClick={() => preset(host)}
                className={`h-8 rounded-full px-3 text-[12.5px] font-medium ${f.relay_host === host ? 'bg-inverse text-white' : 'bg-card'}`}>{name}</button>
            ))}
          </div>
          <input value={f.relay_host} onChange={(e) => setF({ ...f, relay_host: e.target.value.trim() })} placeholder="SMTP server, e.g. smtp-relay.brevo.com" aria-label="Email service SMTP server"
            autoCapitalize="none" autoCorrect="off" spellCheck={false} autoComplete="off" className={box} />
          <div className="grid grid-cols-2 gap-2">
            <input value={String(f.relay_port)} inputMode="numeric" onChange={(e) => setF({ ...f, relay_port: Number(e.target.value.replace(/\D/g, '')) || 0 })} aria-label="Email service port" className={box} />
            <div className="flex h-11 gap-1 rounded-full bg-card p-1">
              {(['tls', 'ssl'] as const).map((v) => (
                <button key={v} type="button" onClick={() => setF({ ...f, relay_encryption: v, relay_port: v === 'ssl' ? 465 : 587 })}
                  className={`flex-1 rounded-full text-[13px] font-medium ${f.relay_encryption === v ? 'bg-inverse text-white' : ''}`}>{v.toUpperCase()}</button>
              ))}
            </div>
          </div>
          <input value={f.relay_username} onChange={(e) => setF({ ...f, relay_username: e.target.value.trim() })} placeholder="SMTP login (from the service)" aria-label="Email service SMTP login"
            autoCapitalize="none" autoCorrect="off" spellCheck={false} autoComplete="off" name="relay-login" data-1p-ignore data-lpignore="true" className={box} />
          <div className="relative">
            <input value={f.relay_password} onChange={(e) => setF({ ...f, relay_password: e.target.value })} type={show ? 'text' : 'password'} aria-label="Email service SMTP key"
              readOnly={locked} onFocus={() => setLocked(false)} autoComplete="new-password" name="relay-secret" data-1p-ignore data-lpignore="true" autoCapitalize="none" autoCorrect="off" spellCheck={false}
              placeholder={data.relay_password_set ? '•••••••• key saved — type to change' : 'SMTP key (or password)'} className={`${box} pr-11 font-mono text-[14px]`} />
            <button type="button" onClick={() => setShow((v) => !v)} aria-label={show ? 'Hide key' : 'Show key'} className="absolute top-1/2 right-2 grid size-8 -translate-y-1/2 place-items-center rounded-full text-muted">
              {show ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
            </button>
          </div>
          <div className="grid grid-cols-2 gap-2">
            <button type="button" onClick={() => void save()} disabled={busy !== null || !f.relay_host || !f.relay_username || (!f.relay_password && !data.relay_password_set)}
              className="flex h-10 items-center justify-center gap-1.5 rounded-full bg-inverse text-[13px] font-medium text-white disabled:opacity-60">
              {busy === 'save' ? <Loader2 className="size-4 animate-spin" /> : <KeyRound className="size-4" />} Save and check
            </button>
            {data.relay_ready || data.relay_host
              ? <button type="button" onClick={() => void off()} disabled={busy !== null} className="h-10 rounded-full border border-line text-[13px] font-medium disabled:opacity-60">Turn off</button>
              : <button type="button" onClick={() => setOpen(false)} className="h-10 rounded-full border border-line text-[13px] font-medium">Not now</button>}
          </div>
          <p className="text-[12px] text-muted">The service must allow your sending addresses ({[data.account_address, data.info_address].filter(Boolean).join(', ') || 'your mailboxes'}): verify the domain in it. If the service refuses an email, the mailbox sends it instead.</p>
        </div>
      )}
      {result && (
        <p role="status" className={`mt-2 rounded-xl px-3 py-2 text-[12.5px] ${result.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>
          {result.text}{!result.ok && result.server && <span className="mt-1 block font-mono text-[11px] opacity-80">Server said: {result.server}</span>}
        </p>
      )}
    </div>
  )
}

function Mailbox({ title, hint, address, password, isSet, onAddress, onPassword, fromServer, result, checking, onCheck, disabled }: {
  title: string; hint: string; address: string; password: string; isSet: boolean; onAddress: (v: string) => void; onPassword: (v: string) => void
  fromServer?: boolean; result?: MailCheck; checking?: boolean; onCheck?: () => void; disabled?: boolean
}) {
  const [show, setShow] = useState(false)
  // The browser must not fill in the user's own saved sign-in password here:
  // it does not fill a read-only box, so the box opens when it is tapped.
  const [locked, setLocked] = useState(true)
  return (
    <div className="rounded-2xl bg-cream p-3">
      <p className="text-[14px] font-semibold">{title}</p>
      <p className="text-[12.5px] text-muted">{hint}</p>
      <input value={address} onChange={(e) => onAddress(e.target.value.trim())} type="email" placeholder="name@yourdomain.com" aria-label={`${title} address`}
        autoComplete="off" name={`mailbox-address-${title}`} data-1p-ignore data-lpignore="true" autoCapitalize="none" autoCorrect="off" spellCheck={false} inputMode="email"
        className="mt-2 h-11 w-full rounded-full bg-card px-4 outline-none focus:ring-2 focus:ring-ink" />
      <div className="relative mt-2">
        {/* Phones must not change a pasted password: no capitals, no autocorrect. */}
        <input value={password} onChange={(e) => onPassword(e.target.value)} type={show ? 'text' : 'password'} autoComplete="new-password" aria-label={`${title} password`}
          readOnly={locked} onFocus={() => setLocked(false)} name={`mailbox-secret-${title}`} data-1p-ignore data-lpignore="true"
          autoCapitalize="none" autoCorrect="off" spellCheck={false}
          placeholder={isSet ? `•••••••• saved${fromServer ? ' on the server' : ''} — type to change` : 'Mailbox password'}
          className="h-11 w-full rounded-full bg-card pr-11 pl-4 font-mono text-[14px] outline-none focus:ring-2 focus:ring-ink" />
        <button type="button" onClick={() => setShow((v) => !v)} aria-label={show ? 'Hide password' : 'Show password'} className="absolute top-1/2 right-2 grid size-8 -translate-y-1/2 place-items-center rounded-full text-muted">
          {show ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
        </button>
      </div>
      {onCheck && (
        <button type="button" onClick={onCheck} disabled={disabled || !address}
          className="mt-2 flex h-9 items-center gap-1.5 rounded-full bg-card px-3 text-[13px] font-medium disabled:opacity-60">
          {checking ? <Loader2 className="size-4 animate-spin" /> : <KeyRound className="size-4" />} Check sign-in
        </button>
      )}
      {result && (
        <p role="status" className={`mt-2 rounded-xl px-3 py-2 text-[12.5px] ${result.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>
          {result.message}{!result.ok && result.server && <span className="mt-1 block font-mono text-[11px] opacity-80">Server said: {result.server}</span>}
        </p>
      )}
    </div>
  )
}

function Toggle({ on, onChange }: { on: boolean; onChange: (v: boolean) => void }) {
  return (
    <button type="button" role="switch" aria-checked={on} onClick={() => onChange(!on)}
      className={`relative h-7 w-12 shrink-0 rounded-full transition ${on ? 'bg-leaf-ink' : 'bg-line'}`}>
      <span className={`absolute top-0.5 size-6 rounded-full bg-card shadow transition-all ${on ? 'left-[22px]' : 'left-0.5'}`} />
    </button>
  )
}
export { Toggle }

/* ---------------------- Categories for every shop ---------------------- */

/**
 * The developer's ready-made categories: every new shop starts with them,
 * and shop owners see the missing ones as one-tap suggestions. "Add to every
 * shop" puts one into every shop now (shops that already have that name keep
 * theirs). A shop's own categories are never renamed or removed from here.
 */
export function StarterCategoriesCard() {
  const { data, setData } = useApi(() => system.starterCategories(), [])
  const [name, setName] = useState('')
  const [icon, setIcon] = useState('📦')
  const [busy, setBusy] = useState<string | null>(null)
  const [note, setNote] = useState<{ ok: boolean; text: string } | null>(null)
  if (!data) return null

  async function run(key: string, fn: () => Promise<StarterCategoryList & { added_to?: number }>, ok: (r: StarterCategoryList & { added_to?: number }) => string) {
    setBusy(key); setNote(null)
    try { const r = await fn(); setData(r); setNote({ ok: true, text: ok(r) }) } catch (e) { setNote({ ok: false, text: msg(e) }) } finally { setBusy(null) }
  }
  const items = data.items
  const clean = name.trim().replace(/\s+/g, ' ')
  const exists = items.some((c) => c.name.toLowerCase() === clean.toLowerCase())

  const addToList = () => run('add', () => system.saveStarterCategories([...items, { name: clean, icon, colour: 'sand' }]), () => `${clean} added: new shops start with it.`)
    .then(() => { setName(''); setIcon('📦') })
  const pushAll = async (c: { name: string; icon: string; colour?: string }) => {
    if (!await ask.confirm({ title: `Add ${c.name} to every shop?`, body: `Every shop that does not have a category called “${c.name}” gets it now (${data.shops} shop${data.shops === 1 ? '' : 's'}). Shops that already have it keep theirs.`, confirmLabel: 'Yes, add' })) return
    await run('push-' + c.name, () => system.pushCategory(c), (r) => `${c.name} was added to ${r.added_to ?? 0} shop${r.added_to === 1 ? '' : 's'}.`)
    if (c.name === clean) { setName(''); setIcon('📦') }
  }
  const remove = async (c: { name: string }) => {
    if (!await ask.confirm({ title: `Take ${c.name} off the list?`, body: 'New shops will not start with it. Shops that already have it keep it.', confirmLabel: 'Yes, take off' })) return
    await run('del-' + c.name, () => system.saveStarterCategories(items.filter((x) => x.name !== c.name)), () => `${c.name} taken off the list.`)
  }

  return (
    <Card title="Categories for every shop" icon={<Store className="size-5" />} note="New shops start with these. Owners see the ones they miss as suggestions and can add their own.">
      <ul className="flex flex-col gap-1.5">
        {items.map((c) => (
          <li key={c.name} className="flex items-center gap-2 rounded-2xl bg-cream-deep p-2">
            <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-card text-xl" aria-hidden>{c.icon}</span>
            <span className="min-w-0 flex-1 truncate text-[14px] font-medium">{c.name}</span>
            <button type="button" disabled={busy !== null} onClick={() => void pushAll(c)}
              className="flex h-8 shrink-0 items-center gap-1 rounded-full bg-card px-2.5 text-[12px] font-medium disabled:opacity-60">
              {busy === 'push-' + c.name ? <Loader2 className="size-3.5 animate-spin" /> : <Send className="size-3.5" />} Every shop
            </button>
            <button type="button" disabled={busy !== null} aria-label={`Take ${c.name} off the list`} onClick={() => void remove(c)}
              className="grid size-8 shrink-0 place-items-center rounded-full text-muted disabled:opacity-60"><X className="size-4" /></button>
          </li>
        ))}
        {items.length === 0 && <li className="text-[13px] text-muted">No ready-made categories: new shops start empty.</li>}
      </ul>
      <div className="mt-3 rounded-2xl bg-cream-deep p-3">
        <p className="text-[13px] font-semibold">New category</p>
        <input value={name} onChange={(e) => setName(e.target.value)} maxLength={80} placeholder="e.g. Sobolo & juices" aria-label="New category name"
          className="mt-2 h-11 w-full rounded-full bg-card px-4 outline-none focus:ring-2 focus:ring-ink" />
        <div className="mt-2 flex flex-wrap gap-1.5" role="radiogroup" aria-label="Icon">
          {data.icons.map((i) => (
            <button key={i} type="button" role="radio" aria-checked={icon === i} aria-label={`Icon ${i}`} onClick={() => setIcon(i)}
              className={`grid size-9 place-items-center rounded-full text-lg ${icon === i ? 'bg-inverse' : 'bg-card'}`}>{i}</button>
          ))}
        </div>
        {exists && clean && <p className="mt-2 text-[12.5px] text-muted">{clean} is already on the list.</p>}
        <div className="mt-2 grid grid-cols-2 gap-2">
          <button type="button" disabled={busy !== null || clean.length < 2 || exists} onClick={() => void addToList()}
            className="h-11 rounded-full bg-card text-[13.5px] font-medium disabled:opacity-50">New shops only</button>
          <button type="button" disabled={busy !== null || clean.length < 2} onClick={() => void pushAll({ name: clean, icon })}
            className="h-11 rounded-full bg-inverse text-[13.5px] font-medium text-white disabled:opacity-50">Add to every shop</button>
        </div>
      </div>
      {note && <p role="status" className={`mt-3 rounded-2xl px-3 py-2 text-[13.5px] ${note.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>{note.text}</p>}
    </Card>
  )
}

/* ---------------------------- Email people ---------------------------- */

export type EmailPerson = { id: number; name: string; email: string; email_verified?: boolean; is_active: boolean }

/**
 * The developer emails everyone, or only the people they tick. Each person
 * gets their own copy; only confirmed emails get it, and "Everyone" leaves
 * out people who turned off "News from ShopStock". Also in the app: every
 * chosen person sees it under the bell.
 */
export function EmailPeopleCard({ people }: { people: EmailPerson[] }) {
  const [audience, setAudience] = useState<'all' | 'chosen'>('all')
  const [chosen, setChosen] = useState<Set<number>>(new Set())
  const [find, setFind] = useState('')
  const [subject, setSubject] = useState('')
  const [body, setBody] = useState('')
  const [inApp, setInApp] = useState(true)
  const [busy, setBusy] = useState(false)
  const [asking, setAsking] = useState(false)
  const [note, setNote] = useState<{ ok: boolean; text: string } | null>(null)

  const active = people.filter((p) => p.is_active)
  const confirmed = active.filter((p) => p.email_verified)
  const shown = active.filter((p) => `${p.name} ${p.email}`.toLowerCase().includes(find.trim().toLowerCase()))
  const picked = active.filter((p) => chosen.has(p.id))
  const reach = audience === 'all' ? confirmed.length : picked.filter((p) => p.email_verified).length
  const ready = subject.trim().length >= 3 && body.trim().length >= 5 && (audience === 'all' || picked.length > 0)

  function toggle(id: number) {
    setChosen((c) => { const n = new Set(c); if (n.has(id)) n.delete(id); else n.add(id); return n })
  }

  async function send() {
    setAsking(false); setBusy(true); setNote(null)
    try {
      const r = await system.emails({ audience, user_ids: audience === 'chosen' ? picked.map((p) => p.id) : undefined, subject: subject.trim(), body: body.trim(), in_app: inApp })
      const parts = [`Emailing ${r.emailed} ${r.emailed === 1 ? 'person' : 'people'} now (each gets their own copy).`]
      if (r.in_app) parts.push(`In the app for ${r.in_app}.`)
      if (r.unconfirmed) parts.push(`${r.unconfirmed} not emailed: email not confirmed${r.unconfirmed_names.length ? ` (${r.unconfirmed_names.join(', ')}${r.unconfirmed > r.unconfirmed_names.length ? '…' : ''})` : ''}.`)
      if (r.opted_out) parts.push(`${r.opted_out} turned these emails off.`)
      if (r.missing) parts.push(`${r.missing} blocked or removed.`)
      parts.push('See Email → Recent emails for each one.')
      setNote({ ok: true, text: parts.join(' ') })
      setSubject(''); setBody(''); setChosen(new Set())
    } catch (e) { setNote({ ok: false, text: msg(e) }) } finally { setBusy(false) }
  }

  const tab = (v: 'all' | 'chosen', label: string) => (
    <button type="button" role="tab" aria-selected={audience === v} onClick={() => setAudience(v)}
      className={`h-10 flex-1 rounded-full text-[14px] font-medium ${audience === v ? 'bg-inverse text-white' : 'text-ink-soft'}`}>{label}</button>
  )

  return (
    <Card title="Email people" icon={<Megaphone className="size-5" />} note="To everyone or to the people you choose. Only confirmed emails get it.">
      <div className="flex flex-col gap-2">
        <div role="tablist" aria-label="Send to" className="flex gap-1 rounded-full bg-cream-deep p-1">
          {tab('all', `Everyone (${confirmed.length})`)}
          {tab('chosen', picked.length ? `Chosen (${picked.length})` : 'Choose people')}
        </div>
        {audience === 'all' && (
          <p className="px-1 text-[12.5px] text-muted">
            {confirmed.length} of {active.length} have confirmed their email. People who turned off “News from ShopStock” are left out.
          </p>
        )}
        {audience === 'chosen' && (
          <div className="rounded-[20px] bg-cream-deep p-2">
            <input value={find} onChange={(e) => setFind(e.target.value)} placeholder="Find a name or email" aria-label="Find a person"
              className="h-10 w-full rounded-full bg-card px-4 text-[14px] outline-none focus:ring-2 focus:ring-ink" />
            <div className="mt-1 flex justify-between px-2 py-1 text-[12.5px]">
              <button type="button" className="font-medium underline underline-offset-4" onClick={() => setChosen(new Set(shown.filter((p) => p.email_verified).map((p) => p.id)))}>Choose all confirmed</button>
              {chosen.size > 0 && <button type="button" className="text-muted underline underline-offset-4" onClick={() => setChosen(new Set())}>Clear</button>}
            </div>
            <ul className="flex max-h-72 flex-col gap-1 overflow-y-auto">
              {shown.map((p) => (
                <li key={p.id}>
                  <label className="flex items-center gap-3 rounded-2xl bg-card px-3 py-2.5">
                    <input type="checkbox" className="size-5 shrink-0 accent-ink" checked={chosen.has(p.id)} onChange={() => toggle(p.id)} />
                    <span className="min-w-0 flex-1">
                      <span className="block truncate text-[14px] font-medium">{p.name}</span>
                      <span className="block truncate text-[12px] text-muted">{p.email}</span>
                    </span>
                    {!p.email_verified && <span className="shrink-0 rounded-full bg-cream-deep px-2 py-0.5 text-[11px] text-muted">App only</span>}
                  </label>
                </li>
              ))}
              {shown.length === 0 && <li className="px-3 py-2 text-[13px] text-muted">Nobody matches.</li>}
            </ul>
          </div>
        )}
        <input value={subject} onChange={(e) => setSubject(e.target.value)} maxLength={120} placeholder="Subject, e.g. New: send reports by email" aria-label="Subject"
          className="h-11 rounded-full bg-cream-deep px-4 outline-none focus:bg-card focus:ring-2 focus:ring-ink" />
        <textarea value={body} onChange={(e) => setBody(e.target.value)} rows={5} maxLength={4000} aria-label="Message"
          placeholder={'Your message. Each person is greeted by name.\n\nLeave an empty line between paragraphs.'}
          className="rounded-[20px] bg-cream-deep p-4 outline-none focus:bg-card focus:ring-2 focus:ring-ink" />
        <label className="flex items-center justify-between gap-3 rounded-2xl bg-cream-deep px-4 py-3 text-[14px]">
          <span>
            <span className="block font-medium">Also in the app</span>
            <span className="block text-[12.5px] text-muted">Under the bell, for everyone chosen, confirmed email or not.</span>
          </span>
          <input type="checkbox" className="size-5 accent-ink" checked={inApp} onChange={(e) => setInApp(e.target.checked)} />
        </label>
        <button type="button" onClick={() => setAsking(true)} disabled={busy || !ready}
          className="flex h-12 items-center justify-center gap-2 rounded-full bg-inverse font-medium text-white disabled:opacity-50">
          {busy ? <Loader2 className="size-4 animate-spin" /> : <Send className="size-4" />} {audience === 'all' ? 'Email everyone' : `Email ${picked.length || ''} chosen`.replace('  ', ' ')}
        </button>
        {note && <p role="status" className={`rounded-2xl px-3 py-2 text-[13.5px] ${note.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>{note.text}</p>}
      </div>
      <ConfirmSheet open={asking} onCancel={() => setAsking(false)} onConfirm={() => void send()}
        title={reach === 0 ? 'Send in the app only?' : `Email ${reach} ${reach === 1 ? 'person' : 'people'}?`}
        confirmLabel={reach === 0 ? 'Yes, send' : 'Yes, send email'}>
        <p className="text-[15px]"><b>{subject.trim()}</b></p>
        <p className="mt-1 text-[14px] text-ink-soft">
          {reach > 0 ? `Goes to ${reach} confirmed email${reach === 1 ? '' : 's'}, one copy each` : 'Goes by email to nobody (no confirmed emails)'}{inApp ? ', and shows in the app' : ''}. An email cannot be taken back.
        </p>
      </ConfirmSheet>
    </Card>
  )
}

/* ------------------------------- Devices ------------------------------- */

/** emailVerified: known from the user list; unknown (undefined) from the device list. */
export type MessageTarget = { userId: number; userName: string; device: DeviceSummary | null; emailVerified?: boolean; email?: string }

/**
 * Every phone and tablet the app runs on, grouped by person: its code
 * (D-0007), make and model, installed or in the browser, last seen. Send a
 * message to a person (all their devices) or to one device.
 */
export function DevicesCard() {
  const { data, reload } = useApi(() => system.devices(), [])
  const [to, setTo] = useState<MessageTarget | null>(null)
  const [busy, setBusy] = useState<number | null>(null)
  if (!data) return null
  const devices = data.data
  const people = new Map<number, { name: string; code: string; devices: DeviceSummary[] }>()
  for (const d of devices) {
    if (d.user_id === null) continue
    const p = people.get(d.user_id) ?? { name: d.user_name ?? 'Unknown', code: d.user_code ?? '', devices: [] }
    p.devices.push(d)
    people.set(d.user_id, p)
  }

  async function forget(d: DeviceSummary) {
    if (!await ask.confirm({ title: `Forget ${d.code}?`, body: `${d.label}\n\nIf it is used again, it registers as a new device.`, confirmLabel: 'Yes, forget' })) return
    setBusy(d.id)
    try { await system.removeDevice(d.id); reload() } finally { setBusy(null) }
  }

  return (
    <Card title="Devices" icon={<Smartphone className="size-5" />} note={`${devices.length} device${devices.length === 1 ? '' : 's'} · ${Number(data.meta.installed ?? 0)} installed on the home screen`}>
      {people.size === 0 && <p className="text-[14px] text-muted">No devices yet. Each phone appears here after it signs in with this version.</p>}
      <div className="flex flex-col gap-3">
        {[...people.entries()].map(([userId, p]) => (
          <div key={userId} className="rounded-[20px] bg-cream-deep p-3">
            <div className="flex items-center justify-between gap-2">
              <span className="min-w-0">
                <span className="block truncate font-semibold">{p.name}</span>
                <span className="text-[12px] text-muted">{p.code} · {p.devices.length} device{p.devices.length === 1 ? '' : 's'}</span>
              </span>
              <button type="button" onClick={() => setTo({ userId, userName: p.name, device: null })}
                className="flex h-9 shrink-0 items-center gap-1.5 rounded-full bg-inverse px-3 text-[13px] font-medium text-white">
                <MessageSquareText className="size-4" /> Message
              </button>
            </div>
            <ul className="mt-2 flex flex-col gap-1.5">
              {p.devices.map((d) => {
                const Icon = d.type === 'tablet' ? Tablet : d.type === 'desktop' ? Laptop : Smartphone
                return (
                  <li key={d.id} className="flex items-center gap-2.5 rounded-2xl bg-card p-2.5">
                    <span className="grid size-9 shrink-0 place-items-center rounded-full bg-cream-deep"><Icon className="size-4" /></span>
                    <span className="min-w-0 flex-1 text-[12.5px]">
                      <span className="line-clamp-2 block text-[13.5px] font-medium leading-snug"><b>{d.code}</b> · {d.label}</span>
                      <span className="block text-muted">
                        {d.installed ? 'Installed app' : 'In the browser'}{d.app_version ? ` · v${d.app_version}` : ''}{d.last_seen_at ? ` · seen ${shortDate(d.last_seen_at)} ${time(d.last_seen_at)}` : ''}
                      </span>
                    </span>
                    <button type="button" aria-label={`Message ${d.code}`} onClick={() => setTo({ userId, userName: p.name, device: d })}
                      className="grid size-9 shrink-0 place-items-center rounded-full bg-sun"><MessageSquareText className="size-4" /></button>
                    <button type="button" aria-label={`Forget ${d.code}`} disabled={busy === d.id} onClick={() => void forget(d)}
                      className="grid size-9 shrink-0 place-items-center rounded-full bg-cream-deep text-muted"><X className="size-4" /></button>
                  </li>
                )
              })}
            </ul>
          </div>
        ))}
      </div>
      <MessageSheet target={to} onClose={() => setTo(null)} />
    </Card>
  )
}

export function MessageSheet({ target, onClose }: { target: MessageTarget | null; onClose: () => void }) {
  const [title, setTitle] = useState('')
  const [body, setBody] = useState('')
  const [byEmail, setByEmail] = useState(false)
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<{ ok: boolean; text: string } | null>(null)
  useEffect(() => { if (target) { setTitle(''); setBody(''); setNote(null); setByEmail(false) } }, [target])
  const canEmail = target?.emailVerified !== false

  async function send() {
    if (!target) return
    setBusy(true); setNote(null)
    try {
      const r = await system.message({ user_id: target.userId, device_id: target.device?.id ?? null, title: title.trim(), body: body.trim() || undefined, email: byEmail && canEmail })
      setNote({ ok: true, text: `Sent to ${r.to}. In the app it shows at once if it is open, otherwise when it is next opened.` })
      setTitle(''); setBody('')
    } catch (e) { setNote({ ok: false, text: msg(e) }) } finally { setBusy(false) }
  }

  return (
    <BottomSheet open={target !== null} onClose={onClose} title="Send a message">
      {target && (
        <div className="flex flex-col gap-2 pb-2">
          <p className="rounded-2xl bg-cream-deep px-3 py-2 text-[14px]">
            To: <b>{target.userName}</b> {target.device ? <>· only <b>{target.device.code}</b> ({target.device.label})</> : '· all their devices'}
          </p>
          <input value={title} onChange={(e) => setTitle(e.target.value)} maxLength={120} placeholder={byEmail ? 'Subject, e.g. Your shop is ready' : 'Title, e.g. Please update the app'} aria-label="Message title"
            className="h-12 rounded-full bg-card px-4 outline-none focus:ring-2 focus:ring-ink" />
          <textarea value={body} onChange={(e) => setBody(e.target.value)} rows={byEmail ? 6 : 3} maxLength={byEmail ? 3000 : 300} aria-label="Message"
            placeholder={byEmail ? 'Message. Leave an empty line between paragraphs.' : 'Message (optional)'} className="rounded-[20px] bg-card p-4 outline-none focus:ring-2 focus:ring-ink" />
          <label className={`flex items-center justify-between gap-3 rounded-2xl bg-cream-deep px-4 py-3 text-[14px] ${canEmail ? '' : 'opacity-60'}`}>
            <span>
              <span className="flex items-center gap-1.5 font-medium"><Mail className="size-4" /> Also send by email</span>
              <span className="block text-[12.5px] text-muted">
                {canEmail ? (target.email ? `To ${target.email}. ` : '') + 'Only to a confirmed email. The app shows the first 300 characters.' : 'They have not confirmed their email yet.'}
              </span>
            </span>
            <input type="checkbox" className="size-5 accent-ink" checked={byEmail && canEmail} disabled={!canEmail} onChange={(e) => setByEmail(e.target.checked)} />
          </label>
          <button type="button" onClick={() => void send()} disabled={busy || title.trim().length < 2}
            className="flex h-12 items-center justify-center gap-2 rounded-full bg-inverse font-medium text-white disabled:opacity-50">
            {busy ? <Loader2 className="size-4 animate-spin" /> : <Send className="size-4" />} Send
          </button>
          {note && <p role="status" className={`rounded-2xl px-3 py-2 text-[13.5px] ${note.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>{note.text}</p>}
        </div>
      )}
    </BottomSheet>
  )
}

/* ----------------------------- App updates ----------------------------- */

/**
 * Upload the update zip and every phone updates itself: the server sees the
 * new version on the first visit and tells everyone live. Here the developer
 * sees who is up to date, can send the update again, or refresh every screen.
 */
export function AppUpdatesCard() {
  const { data, reload, setData } = useApi(() => system.release(), [])
  const [notes, setNotes] = useState<string | null>(null)
  const [busy, setBusy] = useState<'auto' | 'notes' | 'push' | 'refresh' | null>(null)
  const [note, setNote] = useState<{ ok: boolean; text: string } | null>(null)

  async function act(kind: NonNullable<typeof busy>, run: () => Promise<string | void>) {
    setBusy(kind); setNote(null)
    try { const text = await run(); if (text) setNote({ ok: true, text }) } catch (e) { setNote({ ok: false, text: msg(e) }) } finally { setBusy(null) }
  }
  if (!data) return null
  const r: ReleaseInfo = data
  const upToDate = r.users.filter((u) => u.latest).length
  const text = notes ?? r.notes ?? ''

  return (
    <Card title="App updates" icon={<Rocket className="size-5" />} note="Upload the update zip: every phone gets the new version by itself">
      <div className="grid grid-cols-2 gap-2 text-[13px]">
        <div className="rounded-2xl bg-cream-deep p-3">
          <p className="text-muted">On the server</p>
          <p className="font-semibold tabular-nums">{r.server ? versionLabel(r.server) : 'Not found'}</p>
        </div>
        <div className="rounded-2xl bg-cream-deep p-3">
          <p className="text-muted">Up to date</p>
          <p className="font-semibold tabular-nums">{upToDate} of {r.users.length} people</p>
        </div>
      </div>
      {!r.server && <p className="mt-2 text-[12.5px] text-muted">The version file is added by the build. This phone runs {versionLabel(CURRENT)}.</p>}

      <label className="mt-3 flex items-center justify-between gap-3 rounded-2xl bg-cream-deep px-4 py-3 text-[14px]">
        <span>
          <span className="block font-medium">Update phones automatically</span>
          <span className="block text-[12.5px] text-muted">Counts down 10 s, never during a sale or a form. Off: people tap Update now.</span>
        </span>
        <Toggle on={r.auto_update} onChange={(v) => void act('auto', async () => { setData(await system.updateRelease({ auto_update: v })); return v ? 'Phones now update by themselves.' : 'Phones now ask first.' })} />
      </label>

      <p className="mt-3 text-[13px] font-semibold">What's new (shown with the next update)</p>
      <textarea value={text} onChange={(e) => setNotes(e.target.value)} rows={2} maxLength={300} aria-label="What's new"
        placeholder="e.g. New: credit sales. Sign out is now next to refresh."
        className="mt-1 w-full rounded-[18px] bg-cream-deep p-3 text-[14px] outline-none focus:bg-card focus:ring-2 focus:ring-ink" />
      {notes !== null && notes !== (r.notes ?? '') && (
        <button type="button" disabled={busy !== null} onClick={() => void act('notes', async () => { setData(await system.updateRelease({ notes: notes.trim() || null })); setNotes(null); return 'Saved.' })}
          className="mt-1 h-10 rounded-full bg-cream-deep px-4 text-[13.5px] font-medium">{busy === 'notes' ? 'Saving…' : 'Save text'}</button>
      )}

      <div className="mt-3 grid grid-cols-2 gap-2">
        <button type="button" disabled={busy !== null || !r.server} onClick={() => void act('push', async () => { const x = await system.pushUpdate(text.trim() || undefined); return `Sent: every open app checks now and updates to ${x.version}.` })}
          className="flex h-12 items-center justify-center gap-2 rounded-full bg-inverse text-[14px] font-medium text-white disabled:opacity-50">
          {busy === 'push' ? <Loader2 className="size-4 animate-spin" /> : <Rocket className="size-4" />} Update everyone
        </button>
        <button type="button" disabled={busy !== null} onClick={() => void act('refresh', async () => { await system.refreshEveryone(); return 'Every open app is reloading its figures.' })}
          className="flex h-12 items-center justify-center gap-2 rounded-full bg-sun text-[14px] font-medium disabled:opacity-50">
          {busy === 'refresh' ? <Loader2 className="size-4 animate-spin" /> : <RefreshCw className="size-4" />} Refresh all screens
        </button>
      </div>
      {note && <p role="status" className={`mt-2 rounded-2xl px-3 py-2 text-[13.5px] ${note.ok ? 'bg-leaf text-leaf-ink' : 'bg-danger-soft text-danger'}`}>{note.text}</p>}

      <div className="mt-3 flex items-center justify-between">
        <p className="text-[13px] font-semibold">Each person's app</p>
        <button type="button" onClick={reload} className="text-[13px] font-medium text-ink-soft underline underline-offset-4">Check again</button>
      </div>
      <ul className="mt-1 divide-y divide-line">
        {r.users.map((u) => (
          <li key={u.id} className="flex items-center justify-between gap-2 py-2 text-[13px]">
            <span className="min-w-0">
              <span className="block truncate font-medium">{u.name}</span>
              <span className="block text-muted">{u.version ? `${u.version}${u.seen_at ? ` · seen ${shortDate(u.seen_at)} ${time(u.seen_at)}` : ''}` : 'Not opened since this feature'}</span>
            </span>
            {u.latest
              ? <span className="flex shrink-0 items-center gap-1 rounded-full bg-leaf px-2.5 py-1 text-[12px] font-medium text-leaf-ink"><CheckCircle2 className="size-3.5" /> Latest</span>
              : <span className="flex shrink-0 items-center gap-1 rounded-full bg-sun px-2.5 py-1 text-[12px] font-medium"><Clock className="size-3.5" /> {u.version ? 'Older' : 'Unknown'}</span>}
          </li>
        ))}
      </ul>
    </Card>
  )
}

/* ------------------------------ Backups ------------------------------- */

export function BackupList({ backups }: { backups: { name: string; size: number; created_at: string; offsite: boolean }[] }) {
  const [busy, setBusy] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  if (backups.length === 0) return null
  return (
    <div className="mt-3">
      <p className="text-[13px] font-semibold">Backups on the server</p>
      <ul className="mt-1 divide-y divide-line">
        {backups.map((b) => (
          <li key={b.name} className="flex items-center justify-between gap-2 py-2 text-[13px]">
            <span className="min-w-0">
              <span className="block">{shortDate(b.created_at)} {time(b.created_at)}</span>
              <span className="block text-muted">{(b.size / 1024 / 1024).toFixed(1)} MB{b.offsite ? ' · copied off the server' : ''}</span>
            </span>
            <button type="button" disabled={busy !== null} aria-label={`Download backup ${b.name}`}
              onClick={async () => { setBusy(b.name); setError(null); try { await system.downloadBackup(b.name) } catch (e) { setError(msg(e)) } finally { setBusy(null) } }}
              className="flex h-9 shrink-0 items-center gap-1.5 rounded-full bg-cream-deep px-3 font-medium">
              {busy === b.name ? <Loader2 className="size-4 animate-spin" /> : <Download className="size-4" />} Download
            </button>
          </li>
        ))}
      </ul>
      <p className="mt-1 text-[12px] text-muted">Backups are locked with the BACKUP_KEY. Keep a copy somewhere safe.</p>
      {error && <p className="text-[12.5px] text-danger">{error}</p>}
    </div>
  )
}

/* ---------------------------- Danger zone ----------------------------- */

const DANGER: { action: DangerAction; title: string; text: string }[] = [
  { action: 'zero_stock', title: 'Set all stock to 0', text: 'Products, prices and sales stay. Every product shows 0 in stock (recorded as a stock count).' },
  { action: 'clear_sales', title: 'Clear all sales', text: 'Removes every sale and return. Stock is not given back.' },
  { action: 'delete_products', title: 'Delete all products', text: 'Removes every product with its stock, deliveries and sales. Categories stay.' },
  { action: 'empty_all', title: 'Empty the whole shop', text: 'Removes products, categories, stock, deliveries, sales and notifications. You can also remove the shop’s users.' },
]

export function DangerZoneCard({ onDone }: { onDone?: () => void }) {
  const [pick, setPick] = useState<(typeof DANGER)[number] | null>(null)
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [users, setUsers] = useState(false)
  const [noBackup, setNoBackup] = useState(false)
  const [backupFailed, setBackupFailed] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [done, setDone] = useState<string | null>(null)

  function open(d: (typeof DANGER)[number]) { setPick(d); setPassword(''); setConfirm(''); setUsers(false); setNoBackup(false); setBackupFailed(false); setError(null); setDone(null) }

  async function run() {
    if (!pick) return
    setBusy(true); setError(null)
    try {
      const r = await system.danger({ action: pick.action, password, confirm, include_users: pick.action === 'empty_all' ? users : undefined, without_backup: noBackup || undefined })
      setDone(`${pick.title}: done. Backup: ${r.backup}.`)
      onDone?.()
    } catch (e) {
      if (e instanceof ApiError && e.code === 'BACKUP_FAILED') setBackupFailed(true)
      setError(msg(e))
    } finally { setBusy(false) }
  }

  return (
    <Card title="Danger zone" icon={<AlertTriangle className="size-5 text-danger" />} note="For a fresh start or to fix a shop. A backup is always made first." tone="bg-card ring-2 ring-danger/40">
      <ul className="flex flex-col gap-2">
        {DANGER.map((d) => (
          <li key={d.action}>
            <button type="button" onClick={() => open(d)} className="tap flex w-full items-start gap-3 rounded-2xl bg-danger-soft/60 p-3 text-left">
              <Trash2 className="mt-0.5 size-5 shrink-0 text-danger" />
              <span><span className="block font-semibold text-danger">{d.title}</span><span className="block text-[12.5px] text-ink-soft">{d.text}</span></span>
            </button>
          </li>
        ))}
      </ul>

      <BottomSheet open={pick !== null} onClose={() => setPick(null)} title={pick?.title ?? ''}>
        {done ? (
          <div className="flex flex-col items-center gap-3 py-3 text-center">
            <CheckCircle2 className="size-14 animate-pop text-leaf-ink" strokeWidth={1.5} />
            <p className="text-[15px]">{done}</p>
            <button type="button" onClick={() => setPick(null)} className="h-12 w-full rounded-full bg-inverse font-medium text-white">Close</button>
          </div>
        ) : pick && (
          <div className="flex flex-col gap-3">
            <p className="rounded-2xl bg-danger-soft px-4 py-3 text-[14px] text-danger">{pick.text} This cannot be undone in the app — only by restoring the backup.</p>
            {pick.action === 'empty_all' && (
              <label className="flex items-center justify-between gap-3 rounded-2xl bg-cream-deep px-4 py-3 text-[14px]">
                Also remove the shop’s users (you stay)
                <Toggle on={users} onChange={setUsers} />
              </label>
            )}
            <Field label="Your password" type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" />
            <Field label="Type CLEAR to confirm" value={confirm} onChange={(e) => setConfirm(e.target.value)} autoCapitalize="characters" />
            {error && <p role="alert" className="text-[14px] text-danger">{error}</p>}
            {backupFailed && (
              <label className="flex items-center justify-between gap-3 rounded-2xl bg-danger-soft px-4 py-3 text-[14px] text-danger">
                Continue without a backup (cannot be undone)
                <Toggle on={noBackup} onChange={setNoBackup} />
              </label>
            )}
            <button type="button" onClick={() => void run()} disabled={busy || confirm !== 'CLEAR' || password.length === 0}
              className="flex h-14 items-center justify-center gap-2 rounded-full bg-danger text-[16px] font-semibold text-white disabled:opacity-40">
              {busy && <Loader2 className="size-5 animate-spin" />} {busy ? 'Backing up, then clearing…' : pick.title}
            </button>
          </div>
        )}
      </BottomSheet>
    </Card>
  )
}
