import { useCallback, useEffect, useState } from 'react'

/**
 * Seconds left before something may be done again (e.g. "send a new code").
 * start(30) counts 30, 29 … 0; `left` is 0 when it is allowed.
 */
export function useCountdown(): { left: number; start: (seconds: number) => void } {
  const [until, setUntil] = useState(0)
  const [now, setNow] = useState(() => Date.now())

  useEffect(() => {
    if (until <= Date.now()) return
    const t = setInterval(() => setNow(Date.now()), 250)
    return () => clearInterval(t)
  }, [until])

  const start = useCallback((seconds: number) => {
    setUntil(Date.now() + Math.max(0, seconds) * 1000)
    setNow(Date.now())
  }, [])

  return { left: Math.max(0, Math.ceil((until - now) / 1000)), start }
}
