import { MapPin } from 'lucide-react'
import { useState } from 'react'
import { deviceInfo } from '../lib/device'
import { askedForLocation, currentFix, setSharingLocation, shouldAskForLocation } from '../lib/location'
import { api } from '../services/api'

/**
 * Asked once on Home: "Share where you use the app?" The person decides; the
 * phone then asks its own permission. Not now = asked again in two weeks.
 * It can be switched off any time in More.
 */
export function LocationAsk() {
  const [show, setShow] = useState(shouldAskForLocation)
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<string | null>(null)
  const [done, setDone] = useState(false)
  if (!show) return null

  function later() {
    askedForLocation()
    setShow(false)
  }

  async function share() {
    setBusy(true)
    setNote(null)
    try {
      const fix = await currentFix(15_000)
      await api.post('/devices/register', { ...(await deviceInfo()), share_location: true, ...fix })
      setSharingLocation(true)
      setDone(true)
      setTimeout(() => setShow(false), 2500)
    } catch (e) {
      askedForLocation()
      setNote(e instanceof Error ? e.message : 'Could not share it. You can try later in More.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="mb-3 rounded-(--radius-card) bg-card p-4 shadow-soft" aria-labelledby="loc-ask">
      <div className="flex items-start gap-3">
        <span className="grid size-10 shrink-0 place-items-center rounded-full bg-leaf-ink/10 text-leaf-ink"><MapPin className="size-5" /></span>
        <div className="min-w-0 flex-1">
          <h2 id="loc-ask" className="font-semibold">{done ? 'Thank you' : 'Share where you use the app?'}</h2>
          <p className="mt-0.5 text-[13.5px] text-ink-soft">
            {done
              ? 'Support can now see your town, to help you faster. Switch it off any time in More.'
              : 'Support can then see your town (for example Accra or Koforidua) and help faster when something goes wrong. Only support sees it, and you can switch it off any time in More.'}
          </p>
          {note && <p role="status" className="mt-2 text-[13px] text-ink-soft">{note}</p>}
        </div>
      </div>
      {!done && (
        <div className="mt-3 flex gap-2">
          <button type="button" onClick={() => void share()} disabled={busy} className="tap h-11 flex-1 rounded-full bg-leaf-ink font-semibold text-white disabled:opacity-60">
            {busy ? 'Finding your place…' : 'Share my location'}
          </button>
          <button type="button" onClick={later} disabled={busy} className="tap h-11 rounded-full border border-line px-4 font-medium">Not now</button>
        </div>
      )}
    </section>
  )
}
