import { createPortal } from 'react-dom'
import { Download, Loader2, Send, X } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { platform } from '../lib/install'
import { saveFile } from '../lib/share'

/**
 * Shows a PDF inside the app (pages drawn on the phone, no new tab or blank
 * page) with Send (WhatsApp, email… through the phone's share menu) and
 * Download. On iPhone, "Download" opens the share menu too, where
 * "Save to Files" keeps it without leaving the app.
 */
export function PdfSheet({ title, load, onClose }: { title: string; load: () => Promise<File>; onClose: () => void }) {
  const [file, setFile] = useState<File | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [note, setNote] = useState<string | null>(null)
  const [pages, setPages] = useState(0)
  const holder = useRef<HTMLDivElement>(null)

  // Fetch the PDF once.
  useEffect(() => {
    let live = true
    load().then((f) => { if (live) setFile(f) }, (e: unknown) => { if (live) setError(e instanceof Error ? e.message : 'The PDF could not be made.') })
    return () => { live = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  // Draw every page as an image that fits the screen width.
  useEffect(() => {
    if (!file || !holder.current) return
    let cancelled = false
    const box = holder.current
    void (async () => {
      try {
        const pdfjs = await import('pdfjs-dist')
        const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url')
        pdfjs.GlobalWorkerOptions.workerSrc = worker.default
        const doc = await pdfjs.getDocument({ data: new Uint8Array(await file.arrayBuffer()), isEvalSupported: false }).promise
        if (cancelled) return
        setPages(doc.numPages)
        box.replaceChildren()
        const width = box.clientWidth
        for (let n = 1; n <= doc.numPages && !cancelled; n++) {
          const page = await doc.getPage(n)
          const scale = (width / page.getViewport({ scale: 1 }).width) * Math.min(window.devicePixelRatio || 1, 2)
          const viewport = page.getViewport({ scale })
          const canvas = document.createElement('canvas')
          canvas.width = viewport.width
          canvas.height = viewport.height
          canvas.className = 'w-full rounded-[12px] bg-card shadow-soft'
          canvas.setAttribute('aria-label', `Page ${n}`)
          box.appendChild(canvas)
          await page.render({ canvasContext: canvas.getContext('2d')!, viewport }).promise
        }
      } catch {
        if (!cancelled) setError('The PDF could not be shown. You can still send or download it.')
      }
    })()
    return () => { cancelled = true }
  }, [file])

  async function share() {
    if (!file) return
    setNote(null)
    const data: ShareData = { files: [file], title }
    if (!navigator.canShare?.(data)) {
      setNote('This phone cannot send files from the browser. Tap Download, then attach the PDF in WhatsApp.')
      return
    }
    try {
      await navigator.share(data)
    } catch {
      /* closed the share menu */
    }
  }

  async function download() {
    if (!file) return
    // iPhone/iPad: a download would open the PDF over the app; the share menu has "Save to Files".
    if (platform() === 'ios' && navigator.canShare?.({ files: [file] })) {
      try { await navigator.share({ files: [file], title }) } catch { /* closed */ }
      return
    }
    saveFile(file, file.name)
    setNote(`Saved as ${file.name} in Downloads.`)
  }

  return createPortal((
    <div className="fixed inset-0 z-[70] mx-auto flex max-w-[720px] flex-col bg-cream" role="dialog" aria-modal="true" aria-label={title}>
      <header className="safe-top flex items-center gap-3 px-5 pb-3">
        <button type="button" onClick={onClose} aria-label="Close" className="tap grid size-11 place-items-center rounded-full bg-card shadow-soft">
          <X className="size-5" />
        </button>
        <div className="min-w-0 flex-1">
          <h2 className="truncate text-[17px] font-semibold">{title}</h2>
          <p className="text-[12.5px] text-muted">{file ? `${pages || '…'} page${pages === 1 ? '' : 's'} · PDF` : 'Making the PDF…'}</p>
        </div>
      </header>

      <div className="flex-1 overflow-y-auto overscroll-contain bg-cream-deep/60 px-4 py-4">
        {!error && (!file || pages === 0) && (
          <div className="grid h-full place-items-center text-center text-[14px] text-ink-soft">
            <span className="flex flex-col items-center gap-3"><Loader2 className="size-8 animate-spin" />{file ? 'Drawing pages…' : 'Making the PDF…'}</span>
          </div>
        )}
        {error && <p role="alert" className="rounded-[18px] bg-danger-soft px-4 py-3 text-[14px] text-danger">{error}</p>}
        <div ref={holder} className="flex flex-col gap-3" />
      </div>

      <footer className="safe-bottom border-t border-line bg-cream px-5 pt-3">
        {note && <p role="status" className="mb-2 rounded-[16px] bg-card px-4 py-2.5 text-[13.5px] shadow-soft">{note}</p>}
        <div className="grid grid-cols-2 gap-3">
          <button type="button" onClick={() => void download()} disabled={!file}
            className="flex h-14 items-center justify-center gap-2 rounded-full bg-card text-[16px] font-medium shadow-soft disabled:opacity-50">
            <Download className="size-5" /> Download
          </button>
          <button type="button" onClick={() => void share()} disabled={!file}
            className="flex h-14 items-center justify-center gap-2 rounded-full bg-[#25D366] text-[16px] font-semibold text-white disabled:opacity-50">
            <Send className="size-5" /> Send
          </button>
        </div>
        <p className="mt-2 text-center text-[12px] text-muted">Send opens WhatsApp, email and other apps.</p>
      </footer>
    </div>
  ), document.body)
}
