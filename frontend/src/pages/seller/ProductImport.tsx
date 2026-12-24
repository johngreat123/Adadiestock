import { CircleAlert, CircleCheck, Download, FileUp, Loader2, TriangleAlert } from 'lucide-react'
import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { TopBar } from '../../components/TopBar'
import { ApiError } from '../../services/api'
import { admin, type ImportPreview } from '../../services/shop'
import { useAuthStore } from '../../store/useAuthStore'

/**
 * Bulk import: download template → upload CSV → preview with errors → confirm.
 * Only valid rows are imported; stock still comes in through Receive goods.
 */
export default function ProductImport() {
  const token = useAuthStore((s) => s.token)
  const fileRef = useRef<HTMLInputElement>(null)
  const [preview, setPreview] = useState<ImportPreview | null>(null)
  const [result, setResult] = useState<{ imported: number; skipped: number } | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  async function downloadTemplate() {
    // Authenticated download (the API needs the bearer token).
    const res = await fetch('/api/v1/products/import/template', { headers: { Authorization: `Bearer ${token}` } })
    const url = URL.createObjectURL(await res.blob())
    const a = document.createElement('a')
    a.href = url
    a.download = 'shopstock-products-template.csv'
    a.click()
    URL.revokeObjectURL(url)
  }

  async function upload(file: File) {
    setBusy(true)
    setError(null)
    setResult(null)
    try {
      setPreview(await admin.importPreview(file))
    } catch (e) {
      setError(e instanceof ApiError ? (e.field('file') ?? e.message) : 'Upload failed.')
    } finally {
      setBusy(false)
    }
  }

  async function confirm() {
    if (!preview) return
    setBusy(true)
    try {
      setResult(await admin.importConfirm(preview.token))
      setPreview(null)
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Import failed.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <TopBar title="Import products" />
      <div className="px-5 pb-32">
        <ol className="flex flex-col gap-2.5">
          <li className="flex items-center gap-3 rounded-[22px] bg-card p-4 shadow-soft">
            <span className="grid size-9 place-items-center rounded-full bg-sun font-semibold">1</span>
            <span className="flex-1 font-medium">Download the template</span>
            <button type="button" onClick={() => void downloadTemplate()} className="flex h-10 items-center gap-1.5 rounded-full bg-cream-deep px-4 text-[13px] font-medium"><Download className="size-4" /> CSV</button>
          </li>
          <li className="flex items-center gap-3 rounded-[22px] bg-card p-4 shadow-soft">
            <span className="grid size-9 place-items-center rounded-full bg-sun font-semibold">2</span>
            <span className="flex-1"><span className="block font-medium">Fill it in</span><span className="text-[13px] text-muted">Category must match a name in ShopStock. Pieces per box and box price are optional.</span></span>
          </li>
          <li className="flex items-center gap-3 rounded-[22px] bg-card p-4 shadow-soft">
            <span className="grid size-9 place-items-center rounded-full bg-sun font-semibold">3</span>
            <span className="flex-1 font-medium">Upload and check</span>
            <button type="button" disabled={busy} onClick={() => fileRef.current?.click()} className="flex h-10 items-center gap-1.5 rounded-full bg-inverse px-4 text-[13px] font-medium text-white">
              {busy ? <Loader2 className="size-4 animate-spin" /> : <FileUp className="size-4" />} Upload
            </button>
          </li>
        </ol>
        <input ref={fileRef} type="file" accept=".csv,text/csv" className="hidden" onChange={(e) => { const f = e.target.files?.[0]; if (f) void upload(f); e.target.value = '' }} />

        {error && <p role="alert" className="mt-4 rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error}</p>}

        {result && (
          <div className="mt-4 rounded-(--radius-card) bg-leaf p-5 text-leaf-ink">
            <p className="flex items-center gap-2 text-[18px] font-semibold"><CircleCheck className="size-6" /> {result.imported} products imported</p>
            {result.skipped > 0 && <p className="mt-1 text-[14px]">{result.skipped} rows with errors were skipped.</p>}
            <Link to="/products" className="mt-3 inline-flex h-11 items-center rounded-full bg-card px-5 font-medium text-ink">View products</Link>
          </div>
        )}

        {preview && (
          <>
            <div className="mt-5 grid grid-cols-2 gap-2">
              <div className="rounded-[20px] bg-leaf p-4 text-leaf-ink"><p className="text-[26px] font-semibold">{preview.valid}</p><p className="text-[13px]">ready to import</p></div>
              <div className={`rounded-[20px] p-4 ${preview.invalid ? 'bg-danger-soft text-danger' : 'bg-card text-muted shadow-soft'}`}><p className="text-[26px] font-semibold">{preview.invalid}</p><p className="text-[13px]">with errors (skipped)</p></div>
            </div>
            <ul className="mt-3 flex flex-col gap-2">
              {preview.rows.map((r) => (
                <li key={r.line} className={`rounded-[20px] p-4 ${r.errors.length ? 'bg-danger-soft/50 ring-1 ring-danger/40' : 'bg-card shadow-soft'}`}>
                  <div className="flex items-start justify-between gap-2">
                    <p className="font-medium">{r.name ?? '(no name)'} <span className="text-[13px] font-normal text-muted">{[r.brand, r.size].filter(Boolean).join(' · ')}</span></p>
                    <span className="shrink-0 text-[12px] text-muted">Row {r.line}</span>
                  </div>
                  <p className="text-[13px] text-muted">{r.category} · GHS {r.selling_price}/pc{r.box_price ? ` · GHS ${r.box_price}/box of ${r.units_per_box}` : ''}</p>
                  {r.errors.map((m) => <p key={m} className="mt-1 flex items-start gap-1.5 text-[13px] text-danger"><CircleAlert className="mt-0.5 size-3.5 shrink-0" /> {m}</p>)}
                  {r.warnings.map((m) => <p key={m} className="mt-1 flex items-start gap-1.5 text-[13px] text-warn-ink"><TriangleAlert className="mt-0.5 size-3.5 shrink-0" /> {m}</p>)}
                </li>
              ))}
            </ul>
          </>
        )}
      </div>
      {preview && preview.valid > 0 && (
        <div className="safe-bottom fixed inset-x-0 bottom-0 z-30 mx-auto max-w-(--app-w) bg-gradient-to-t from-cream via-cream to-cream/0 px-5 pt-6">
          <button type="button" disabled={busy} onClick={() => void confirm()} className="h-14 w-full rounded-full bg-inverse text-[17px] font-medium text-white disabled:opacity-60">
            {busy ? 'Importing…' : `Import ${preview.valid} product${preview.valid > 1 ? 's' : ''}`}
          </button>
        </div>
      )}
    </>
  )
}
