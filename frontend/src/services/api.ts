import { PUBLIC_API, tourAnswer, useTour } from '../lib/tour'
import { deviceId } from '../lib/device'
import { CURRENT } from '../lib/version'
/**
 * Thin fetch wrapper for the ShopStock API (/api/v1).
 * Unwraps the { success, data, meta } envelope and turns error envelopes into
 * ApiError, so screens can show field errors and switch on error codes.
 */

const BASE_URL = '/api/v1'

export type FieldErrors = Record<string, string[]>

export class ApiError extends Error {
  readonly status: number
  readonly code: string
  readonly errors: FieldErrors

  constructor(status: number, code: string, message: string, errors: FieldErrors = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.code = code
    this.errors = errors
  }

  /** First message for a field, for showing under an input. */
  field(name: string): string | undefined {
    return this.errors[name]?.[0]
  }
}

interface SuccessEnvelope<T> {
  success: true
  data: T
  meta: Record<string, unknown>
}

interface ErrorEnvelope {
  success: false
  message: string
  code: string
  errors: FieldErrors
}

let authToken: string | null = null

/** For the live notifications stream (fetch with the same sign-in token). */
export const apiBase = BASE_URL
export const currentToken = (): string | null => authToken
let onUnauthenticated: (() => void) | null = null

export function setAuthToken(token: string | null): void {
  authToken = token
}

/** Called once by the auth store so a 401 anywhere logs the user out. */
let onConnectivity: ((reachable: boolean) => void) | null = null

/** Told after every request whether the server answered (real connectivity, not just Wi-Fi on). */
export function setConnectivityHandler(handler: (reachable: boolean) => void): void {
  onConnectivity = handler
}

let onMaintenance: ((message: string, until: string | null) => void) | null = null

/** Told when the server says the shop is closed for maintenance. */
export function setMaintenanceHandler(handler: (message: string, until: string | null) => void): void {
  onMaintenance = handler
}

/** Told when the server says this person has no shop yet, or their shop was hidden. */
let onShopChanged: (() => void) | null = null
export function setShopHandler(handler: () => void): void {
  onShopChanged = handler
}

export function setUnauthenticatedHandler(handler: () => void): void {
  onUnauthenticated = handler
}

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'

export interface WithMeta<T> {
  data: T
  meta: Record<string, unknown>
}

async function send<T>(method: Method, path: string, body?: unknown, retried = false): Promise<WithMeta<T>> {
  // Not signed in: the tour answers from sample figures; nothing reaches the server.
  if (!authToken && !PUBLIC_API.test(path)) {
    if (method !== 'GET') {
      useTour.getState().ask()
      throw new ApiError(401, 'SIGN_IN_REQUIRED', 'Sign in or create an account to use ShopStock.')
    }
    const sample = await tourAnswer(path)
    if (!sample) throw new ApiError(401, 'SIGN_IN_REQUIRED', 'Sign in to see this.')
    return { data: sample.data as T, meta: sample.meta }
  }

  const isForm = body instanceof FormData
  // The version of the app on this phone (the developer sees who is up to date).
  const headers: Record<string, string> = { Accept: 'application/json', 'X-App-Build': CURRENT.built, 'X-App-Version': CURRENT.version, 'X-Device-Id': deviceId() }
  if (body !== undefined && !isForm) headers['Content-Type'] = 'application/json'
  if (authToken) headers.Authorization = `Bearer ${authToken}`

  let response: Response
  try {
    response = await fetch(`${BASE_URL}${path}`, {
      method,
      headers,
      body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
    })
  } catch {
    onConnectivity?.(false)
    throw new ApiError(0, 'NETWORK_ERROR', 'No connection. Check your internet and try again.')
  }
  const json = (await response.json().catch(() => null)) as SuccessEnvelope<T> | ErrorEnvelope | null
  // A service-worker or proxy "offline" reply has no JSON envelope; a real answer always does.
  // Maintenance is a real answer: the server is there, just closed for now.
  const closed = json?.success === false && json.code === 'MAINTENANCE'
  onConnectivity?.(closed || (response.status !== 503 && response.status !== 504))
  if (closed) onMaintenance?.(json.message, json.errors.until?.[0] || null)

  // The server just brought its database up to date after an upload: ask once more.
  if (!retried && json && json.success === false && json.code === 'DATABASE_UPDATED') {
    return send<T>(method, path, body, true)
  }

  if (!response.ok || json === null || json.success === false) {
    const error = json && json.success === false
      ? new ApiError(response.status, json.code, json.message, json.errors)
      : new ApiError(response.status, 'SERVER_ERROR', 'Something went wrong. Please try again.')
    if (error.status === 401 && authToken) onUnauthenticated?.()
    if (error.code === 'SHOP_REQUIRED' || error.code === 'SHOP_HIDDEN') onShopChanged?.()
    throw error
  }

  return { data: json.data, meta: json.meta }
}

async function request<T>(method: Method, path: string, body?: unknown): Promise<T> {
  return (await send<T>(method, path, body)).data
}

export const api = {
  get: <T>(path: string) => request<T>('GET', path),
  post: <T>(path: string, body?: unknown) => request<T>('POST', path, body ?? {}),
  put: <T>(path: string, body?: unknown) => request<T>('PUT', path, body ?? {}),
  patch: <T>(path: string, body?: unknown) => request<T>('PATCH', path, body ?? {}),
  delete: <T>(path: string, body?: unknown) => request<T>('DELETE', path, body),
  /** GET returning both data and meta (pagination, totals). */
  list: <T>(path: string) => send<T>('GET', path),
  /** POST returning both data and meta. */
  postMeta: <T>(path: string, body?: unknown) => send<T>('POST', path, body ?? {}),
  /** Multipart upload (images). */
  upload: <T>(path: string, form: FormData) => request<T>('POST', path, form),
  /** Authenticated file download (PDF, CSV): saves it with the server's file name. */
  download: async (path: string, fallbackName: string): Promise<void> => {
    const file = await api.file(path, fallbackName)
    const url = URL.createObjectURL(file)
    const a = document.createElement('a')
    a.href = url
    a.download = file.name
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 10_000)
  },
  /** Authenticated file fetch, ready to share or save. */
  file: async (path: string, fallbackName: string): Promise<File> => {
    let response: Response
    try {
      response = await fetch(`${BASE_URL}${path}`, { headers: authToken ? { Authorization: `Bearer ${authToken}` } : {} })
    } catch {
      throw new ApiError(0, 'NETWORK_ERROR', 'No connection. Check your internet and try again.')
    }
    if (!response.ok) {
      const json = (await response.json().catch(() => null)) as ErrorEnvelope | null
      if (response.status === 401 && authToken) onUnauthenticated?.()
      throw new ApiError(response.status, json?.code ?? 'SERVER_ERROR', json?.message ?? 'The file could not be downloaded.')
    }
    const name = /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] ?? fallbackName
    const blob = await response.blob()
    return new File([blob], name, { type: blob.type || 'application/octet-stream' })
  },
}
