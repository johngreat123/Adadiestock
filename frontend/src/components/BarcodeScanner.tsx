import { Camera, X } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'

interface DetectedBarcode { rawValue: string }
interface BarcodeDetectorLike { detect: (source: CanvasImageSource) => Promise<DetectedBarcode[]> }
type BarcodeDetectorCtor = new (opts?: { formats?: string[] }) => BarcodeDetectorLike

/** Camera scanning needs HTTPS (secure context) and the browser's BarcodeDetector (Chrome on Android). */
export function cameraScanSupported(): boolean {
  return window.isSecureContext && 'BarcodeDetector' in window && !!navigator.mediaDevices?.getUserMedia
}

/**
 * Full-width camera view that reads EAN/UPC/Code-128 barcodes and returns the
 * first code it sees. Falls back to typing when the phone can't scan.
 */
export function BarcodeScanner({ onCode, onClose }: { onCode: (code: string) => void; onClose: () => void }) {
  const video = useRef<HTMLVideoElement>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    let stream: MediaStream | null = null
    let timer: number | undefined
    let stopped = false
    const Detector = (window as unknown as { BarcodeDetector: BarcodeDetectorCtor }).BarcodeDetector
    const detector = new Detector({ formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'qr_code'] })

    async function start() {
      try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
        if (!video.current || stopped) return
        video.current.srcObject = stream
        await video.current.play()
        const tick = async () => {
          if (stopped || !video.current) return
          try {
            const codes = await detector.detect(video.current)
            if (codes[0]?.rawValue) {
              navigator.vibrate?.(60)
              onCode(codes[0].rawValue)
              return
            }
          } catch { /* frame not ready */ }
          timer = window.setTimeout(() => void tick(), 180)
        }
        void tick()
      } catch {
        setError('Camera not available. Allow camera access, or type the barcode.')
      }
    }
    void start()

    return () => {
      stopped = true
      window.clearTimeout(timer)
      stream?.getTracks().forEach((t) => t.stop())
    }
  }, [onCode])

  return (
    <div className="relative overflow-hidden rounded-(--radius-card) bg-black">
      <video ref={video} playsInline muted className="aspect-[4/3] w-full object-cover" />
      {/* Aiming frame */}
      <div className="pointer-events-none absolute inset-x-8 top-1/2 h-24 -translate-y-1/2 rounded-[18px] border-2 border-sun shadow-[0_0_0_999px_rgb(28_28_28/0.35)]" aria-hidden />
      <p className="absolute inset-x-0 bottom-3 flex items-center justify-center gap-1.5 text-[13px] font-medium text-white"><Camera className="size-4" /> Point at the barcode</p>
      <button type="button" onClick={onClose} aria-label="Stop camera" className="absolute right-3 top-3 grid size-10 place-items-center rounded-full bg-card/90"><X className="size-5" /></button>
      {error && <p role="alert" className="absolute inset-x-3 top-3 rounded-[14px] bg-danger-soft px-3 py-2 text-[13px] text-danger">{error}</p>}
    </div>
  )
}
