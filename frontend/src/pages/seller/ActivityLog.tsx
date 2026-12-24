import { useState } from 'react'
import { TopBar } from '../../components/TopBar'
import { ErrorCard, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { shortDate, time } from '../../lib/format'
import { admin, type ActivityEntry } from '../../services/shop'

const LABELS: Record<string, string> = {
  'auth.login': 'Signed in', 'auth.logout': 'Signed out', 'auth.login_failed': 'Wrong password', 'auth.locked': 'Account locked',
  'auth.password_changed': 'Changed password', 'user.created': 'Created a login', 'user.password_reset': 'Reset a password',
  'user.unlocked': 'Unlocked an account', 'user.deactivated': 'Disabled a login', 'user.activated': 'Enabled a login',
  'category.created': 'Added a category', 'category.updated': 'Edited a category', 'category.deleted': 'Deleted a category', 'category.reordered': 'Reordered categories',
  'product.created': 'Added a product', 'product.updated': 'Edited a product', 'product.price_changed': 'Changed a price',
  'product.archived': 'Archived a product', 'product.restored': 'Restored a product', 'product.deleted': 'Deleted a product', 'product.imported': 'Imported products',
  'goods.received': 'Added stock', 'sale.created': 'Made a sale', 'sale.returned': 'Processed a return',
  'stock.adjustment_applied': 'Adjusted stock', 'stock.counted': 'Did a stock count',
  'security.ip_blocked': 'Blocked an attacking address', 'security.ip_unblocked': 'Unblocked an address',
  'settings.updated': 'Changed settings', 'audit.verified': 'Checked the activity log', 'backup.created': 'Made a backup',
}

/** Read-only audit trail: who did what, when. */
export default function ActivityLog() {
  const [pages, setPages] = useState<ActivityEntry[][]>([])
  const [next, setNext] = useState<number | null>(null)
  const first = useApi(async () => {
    const r = await admin.activity()
    setPages([r.items])
    setNext(r.next)
    return r
  }, [])

  async function more() {
    if (!next) return
    const r = await admin.activity(next)
    setPages((p) => [...p, r.items])
    setNext(r.items.length === 50 ? r.next : null)
  }

  const items = pages.flat()

  return (
    <>
      <TopBar title="Activity" refresh />
      <div className="px-5 pb-10">
        {first.error && <ErrorCard message={first.error.message} onRetry={() => void first.reload()} />}
        {first.loading && items.length === 0 && <Skeleton className="h-96" />}
        <ul className="divide-y divide-line overflow-hidden rounded-(--radius-card) bg-card shadow-soft">
          {items.map((e) => (
            <li key={e.id} className="px-5 py-3">
              <div className="flex justify-between gap-3">
                <p className="font-medium">{LABELS[e.action] ?? e.action}</p>
                <p className="shrink-0 text-[12.5px] text-muted">{shortDate(e.created_at)} {time(e.created_at)}</p>
              </div>
              <p className="text-[13px] text-muted">{e.user ?? 'System'}{e.subject_type ? ` · ${e.subject_type} #${e.subject_id}` : ''}</p>
              {e.action === 'product.price_changed' && e.old_values && e.new_values && (
                <p className="mt-1 text-[13px]">{Object.keys(e.new_values).map((k) => `${k.replace('_', ' ')}: ${String(e.old_values?.[k] ?? '—')} → ${String(e.new_values?.[k] ?? '—')}`).join(', ')}</p>
              )}
            </li>
          ))}
        </ul>
        {next && <button type="button" onClick={() => void more()} className="mt-4 h-12 w-full rounded-full bg-card font-medium shadow-soft">Load older</button>}
        <p className="mt-4 text-center text-[12px] text-muted">Entries are chained and cannot be edited or deleted.</p>
      </div>
    </>
  )
}
