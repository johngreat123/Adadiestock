import type { ReactNode } from 'react'

/** The top of a main screen that stays put while the content under it scrolls. */
export function FixedHead({ children }: { children: ReactNode }) {
  return <div className="chrome-top sticky top-0 z-20 bg-cream/95 pb-3 backdrop-blur-md">{children}</div>
}
