/**
 * Send files and text with the phone's own share menu (WhatsApp, Gmail,
 * Telegram, Bluetooth…). Where a browser cannot share files, the file is
 * saved instead so it can be attached by hand.
 */
export type ShareResult = 'shared' | 'saved' | 'copied' | 'cancelled'

export function saveFile(file: Blob, name: string): void {
  const url = URL.createObjectURL(file)
  const a = document.createElement('a')
  a.href = url
  a.download = name
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 10_000)
}

export async function shareFile(file: File, text?: string): Promise<ShareResult> {
  const data: ShareData = { files: [file], title: file.name, ...(text ? { text } : {}) }
  if (navigator.canShare?.(data)) {
    try {
      await navigator.share(data)
      return 'shared'
    } catch (e) {
      if (e instanceof DOMException && e.name === 'AbortError') return 'cancelled'
    }
  }
  saveFile(file, file.name)
  return 'saved'
}

export async function shareText(text: string, title?: string): Promise<ShareResult> {
  if (navigator.share) {
    try {
      await navigator.share({ text, ...(title ? { title } : {}) })
      return 'shared'
    } catch (e) {
      if (e instanceof DOMException && e.name === 'AbortError') return 'cancelled'
    }
  }
  // No share menu (rare on phones): copy it instead of opening another page.
  try {
    await navigator.clipboard.writeText(text)
    return 'copied'
  } catch {
    return 'cancelled'
  }
}
