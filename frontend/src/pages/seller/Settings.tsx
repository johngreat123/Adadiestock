import { useEffect, useState } from 'react'
import { AccountCard } from '../../components/AccountCard'
import { Field } from '../../components/Field'
import { TopBar } from '../../components/TopBar'
import { ErrorCard, Skeleton } from '../../components/ui'
import { useApi } from '../../hooks/useApi'
import { rememberShopName } from '../../hooks/useShopName'
import { ApiError } from '../../services/api'
import { admin } from '../../services/shop'

/** Business settings (owner). */
export default function Settings() {
  const { data, error, reload } = useApi(() => admin.settings(), [])
  const [name, setName] = useState('')
  const [saveError, setSaveError] = useState<ApiError | null>(null)
  const [saved, setSaved] = useState(false)

  useEffect(() => {
    if (!data) return
    setName(data.business_name)
  }, [data])

  async function save() {
    setSaveError(null)
    setSaved(false)
    try {
      const updated = await admin.updateSettings({ business_name: name })
      rememberShopName(updated.business_name)
      setSaved(true)
      await reload()
    } catch (e) {
      setSaveError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Could not save.'))
    }
  }

  return (
    <>
      <TopBar title="Settings" />
      <div className="flex flex-col gap-4 px-5 pb-10">
        {error && <ErrorCard message={error.message} onRetry={() => void reload()} />}
        {!data && !error && <Skeleton className="h-64" />}
        {data && (
          <>
            <Field label="Shop name (on receipts)" value={name} onChange={(e) => setName(e.target.value)} error={saveError?.field('business_name')} />

            {saveError && Object.keys(saveError.errors).length === 0 && <p role="alert" className="rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{saveError.message}</p>}
            {saved && <p role="status" className="rounded-[18px] bg-leaf px-4 py-3 text-[14px] text-leaf-ink">Settings saved.</p>}
            <button type="button" onClick={() => void save()} className="h-14 rounded-full bg-inverse text-[17px] font-medium text-white">Save settings</button>
          </>
        )}
        <AccountCard />
      </div>
    </>
  )
}
