import { useLiveQuery } from 'dexie-react-hooks'
import { ask } from '../../components/AskDialog'
import { CloudOff, RefreshCw, TriangleAlert } from 'lucide-react'
import { useState } from 'react'
import { TopBar } from '../../components/TopBar'
import { EmptyState, QtyStepper } from '../../components/ui'
import { money, shortDate, time } from '../../lib/format'
import { ApiError } from '../../services/api'
import { discardConflict, refreshCatalogue, retryConflict, syncNow, useSyncStore } from '../../services/syncManager'
import { db, type SyncConflict } from '../../store/dexieDB'

/**
 * Sync & conflicts: sales waiting to be sent, and sales the server refused
 * after syncing (usually: stock ran out meanwhile). The owner fixes the
 * quantities and retries, or explicitly discards. Nothing is dropped silently.
 */
export default function SyncCenter() {
  const { online, syncing, lastSyncAt } = useSyncStore()
  const pending = useLiveQuery(() => db.pendingSales.orderBy('created_at').toArray(), []) ?? []
  const conflicts = useLiveQuery(() => db.conflicts.orderBy('failed_at').toArray(), []) ?? []
  const catalogueAt = useLiveQuery(() => db.meta.get('catalogue_at'), [])

  return (
    <>
      <TopBar title="Sync & conflicts" refresh />
      <div className="px-5 pb-10">
        <section className={`rounded-(--radius-card) p-5 ${online ? 'bg-leaf text-leaf-ink' : 'bg-inverse text-white'}`}>
          <p className="flex items-center gap-2 text-[18px] font-semibold">
            {online ? <RefreshCw className={`size-5 ${syncing ? 'animate-spin' : ''}`} /> : <CloudOff className="size-5" />}
            {online ? (syncing ? 'Syncing…' : 'Online') : 'Offline — sales are saved on this phone'}
          </p>
          <p className="mt-1 text-[13px] opacity-80">
            {lastSyncAt ? `Last sync ${time(lastSyncAt)}` : 'Not synced yet'}
            {catalogueAt ? ` · Products saved ${shortDate(catalogueAt.value)} ${time(catalogueAt.value)}` : ''}
          </p>
          {online && (
            <button type="button" onClick={() => void syncNow().then(refreshCatalogue)} className="mt-3 h-11 rounded-full bg-card/80 px-5 font-medium text-ink">Sync now</button>
          )}
        </section>

        <h2 className="mb-2 mt-6 text-[20px] font-semibold">Waiting to send ({pending.length})</h2>
        {pending.length === 0 ? <EmptyState emoji="✅" title="Everything is sent" /> : (
          <ul className="divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
            {pending.map((s) => (
              <li key={s.key} className="flex items-center gap-3 px-5 py-3">
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-medium">{s.summary.map((i) => `${i.qty}× ${i.name}`).join(', ')}</span>
                  <span className="text-[12.5px] text-muted">{shortDate(s.created_at)} {time(s.created_at)}{s.last_error ? ` · ${s.last_error}` : ''}</span>
                </span>
                <span className="font-semibold tabular-nums">{money(s.total)}</span>
              </li>
            ))}
          </ul>
        )}

        <h2 className="mb-2 mt-6 flex items-center gap-2 text-[20px] font-semibold">
          {conflicts.length > 0 && <TriangleAlert className="size-5 text-danger" />} Needs checking ({conflicts.length})
        </h2>
        {conflicts.length === 0 ? <EmptyState emoji="👍" title="No conflicts" /> : (
          <ul className="flex flex-col gap-3">{conflicts.map((c) => <ConflictCard key={c.key} conflict={c} />)}</ul>
        )}
      </div>
    </>
  )
}

function ConflictCard({ conflict }: { conflict: SyncConflict }) {
  const [qty, setQty] = useState<Record<number, number>>(() => Object.fromEntries(conflict.payload.items.map((i) => [i.product_id, i.qty])))
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const names = Object.fromEntries(conflict.payload.items.map((i, idx) => [i.product_id, conflict.summary[idx]?.name ?? `#${i.product_id}`]))

  async function retry() {
    setBusy(true)
    setError(null)
    try {
      await retryConflict(conflict.key, conflict.payload.items.map((i) => ({ product_id: i.product_id, qty: qty[i.product_id] ?? 0 })).filter((i) => i.qty > 0))
    } catch (e) {
      setError(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'Could not send. Check the connection.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <li className="rounded-(--radius-card) bg-card p-4 shadow-soft ring-2 ring-danger/50">
      <p className="text-[13px] text-muted">Sold offline {shortDate(conflict.created_at)} {time(conflict.created_at)} · {money(conflict.total)}</p>
      <p className="mt-1 font-medium text-danger">{conflict.message}</p>
      <ul className="mt-3 flex flex-col gap-2">
        {conflict.payload.items.map((i) => {
          const msg = conflict.errors[`product_${i.product_id}`]?.[0]
          return (
            <li key={i.product_id} className="flex items-center justify-between gap-2">
              <span className="min-w-0"><span className="block truncate font-medium">{names[i.product_id]}</span>{msg && <span className="text-[12.5px] text-danger">{msg}</span>}</span>
              <QtyStepper label={`${names[i.product_id]} quantity`} value={qty[i.product_id] ?? 0} min={0} onChange={(v) => setQty((q) => ({ ...q, [i.product_id]: v }))} />
            </li>
          )
        })}
      </ul>
      {error && <p role="alert" className="mt-2 text-[13px] text-danger">{error}</p>}
      <div className="mt-3 grid grid-cols-2 gap-2">
        <button type="button" disabled={busy} onClick={() => void ask.confirm({ title: 'Discard this sale?', body: 'It is not recorded and stock does not change. This cannot be undone.', confirmLabel: 'Yes, discard', tone: 'danger' }).then((yes) => { if (yes) void discardConflict(conflict.key) })}
          className="h-11 rounded-full bg-cream-deep font-medium">Discard</button>
        <button type="button" disabled={busy} onClick={() => void retry()} className="h-11 rounded-full bg-inverse font-medium text-white">{busy ? 'Sending…' : 'Send corrected'}</button>
      </div>
    </li>
  )
}
