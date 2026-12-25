import { MapPin } from 'lucide-react'
import { useState } from 'react'
import { api } from '../services/api'
import { deviceInfo } from '../lib/device'
import { currentFix, locationSupported, setSharingLocation, sharingLocation } from '../lib/location'

/**
 * More → "Share this phone's location with support". Off by default; the
 * person decides. Switching off tells the server to forget the position.
 */
export function ShareLocationRow() {
  const [on, setOn] = useState(sharingLocation())
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<string | null>(null)
  if (!locationSupported()) return null

  async function flip() {
    setBusy(true)
    setNote(null)
    try {
      const info = await deviceInfo()
      if (on) {
        await api.post('/devices/register', { ...info, share_location: false })
        setSharingLocation(false)
        setOn(false)
        setNote('Location sharing is off. Support no longer sees where this phone is.')
      } else {
        const fix = await currentFix()
        await api.post('/devices/register', { ...info, share_location: true, ...fix })
        setSharingLocation(true)
        setOn(true)
        setNote('Shared. Support can see roughly where this phone is, to help when it is lost or not working.')
      }
    } catch (e) {
      setNote(e instanceof Error ? e.message : 'Could not change it. Try again.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <li>
      <button type="button" role="switch" aria-checked={on} disabled={busy} onClick={() => void flip()} className="tap flex w-full items-center gap-3 px-5 py-4 text-left">
        <MapPin className="size-5" strokeWidth={1.75} />
        <span className="flex-1">
          <span className="block">Share this phone's location with support</span>
          <span className="block text-[12.5px] text-muted">{busy ? 'One moment…' : on ? 'On: sent when the app opens' : 'Off'}</span>
        </span>
        <span className={`relative h-7 w-12 shrink-0 rounded-full transition ${on ? 'bg-leaf-ink' : 'bg-ink/20'}`} aria-hidden>
          <span className={`absolute top-1 size-5 rounded-full bg-white shadow transition-all ${on ? 'left-6' : 'left-1'}`} />
        </span>
      </button>
      {note && <p role="status" className="px-5 pb-3 text-[12.5px] text-ink-soft">{note}</p>}
    </li>
  )
}
