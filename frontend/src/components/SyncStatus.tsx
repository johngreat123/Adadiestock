import { CloudOff, RefreshCw, TriangleAlert, Wifi } from 'lucide-react'
import { Link } from 'react-router-dom'
import { syncNow, useSyncStore } from '../services/syncManager'

/** Online / Offline / "X pending" pill (shown on the POS). Tap to open Sync & conflicts. */
export function SyncStatus() {
  const { online, pending, conflicts, syncing } = useSyncStore()

  const [label, tone, Icon] = conflicts > 0
    ? [`${conflicts} to check`, 'bg-danger text-white', TriangleAlert]
    : !online
      ? [pending ? `Offline · ${pending}` : 'Offline', 'bg-inverse text-white', CloudOff]
      : pending
        ? [`${pending} pending`, 'bg-sun text-ink', RefreshCw]
        : ['Online', 'bg-leaf text-leaf-ink', Wifi]

  return (
    <Link to="/sync" onClick={() => online && void syncNow()} aria-label={`Sync status: ${label}`}
      className={`flex h-11 items-center gap-1.5 rounded-full px-3.5 text-[12.5px] font-semibold shadow-soft ${tone}`}>
      <Icon className={`size-4 ${syncing ? 'animate-spin' : ''}`} strokeWidth={2.25} /> {label}
    </Link>
  )
}
