import { useCallback, useEffect, useRef, useState } from 'react'
import { onLive, onRefresh } from '../lib/refresh'
import { ApiError } from '../services/api'

interface ApiState<T> {
  data: T | undefined
  error: ApiError | null
  loading: boolean
  reload: () => Promise<void>
  /** Replace the data with a fresh copy (e.g. the server's answer after saving). */
  setData: (value: T) => void
}

/**
 * Load data for a screen. Re-runs when `deps` change; ignores responses that
 * arrive after a newer request started (fast typing in search boxes).
 */
export function useApi<T>(load: () => Promise<T>, deps: unknown[] = []): ApiState<T> {
  const [data, setData] = useState<T>()
  const [error, setError] = useState<ApiError | null>(null)
  const [loading, setLoading] = useState(true)
  const requestId = useRef(0)

  // eslint-disable-next-line react-hooks/exhaustive-deps
  const run = useCallback(load, deps)

  const reload = useCallback(async (quiet = false) => {
    const id = ++requestId.current
    if (!quiet) {
      setLoading(true)
      setError(null)
    }
    try {
      const result = await run()
      if (id === requestId.current) { setData(result); if (quiet) setError(null) }
    } catch (e) {
      if (id === requestId.current && !quiet) setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Something went wrong.'))
    } finally {
      if (id === requestId.current) setLoading(false)
    }
  }, [run])

  useEffect(() => {
    void reload()
  }, [reload])

  // The refresh button reloads every screen's data in place.
  useEffect(() => onRefresh(() => void reload()), [reload])
  // A live event from the shop: reload quietly in place.
  useEffect(() => onLive(() => void reload(true)), [reload])

  return { data, error, loading, reload: () => reload(), setData }
}

/** Debounce a fast-changing value (search input). */
export function useDebounced<T>(value: T, ms = 250): T {
  const [debounced, setDebounced] = useState(value)
  useEffect(() => {
    const t = setTimeout(() => setDebounced(value), ms)
    return () => clearTimeout(t)
  }, [value, ms])
  return debounced
}
