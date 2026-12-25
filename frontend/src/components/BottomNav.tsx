import type { LucideIcon } from 'lucide-react'
import { NavLink } from 'react-router-dom'
import { Logo } from './Logo'

export interface NavItem {
  /** Tab id the developer can hide ('home', 'stock', 'items', 'sales'). */
  key?: string
  /** The tab only shows with this permission. */
  permission?: string
  to: string
  label: string
  icon: LucideIcon
}

/**
 * Phone: icon + label tabs docked to the bottom edge. Tablet: the same tabs
 * as a sidebar on the left (CSS only). The active tab sits in a yellow pill.
 */
export function BottomNav({ items }: { items: NavItem[] }) {
  return (
    <nav
      aria-label="Main"
      className="chrome-bottom fixed inset-x-0 bottom-0 z-30 mx-auto max-w-(--app-w) rounded-t-[24px] border-t border-line bg-card/95 px-2 pt-1.5 pb-[max(env(safe-area-inset-bottom),6px)] shadow-[0_-6px_24px_rgb(28_28_28/0.06)] backdrop-blur
        tablet:inset-y-0 tablet:right-auto tablet:left-0 tablet:mx-0 tablet:flex tablet:w-(--rail) tablet:flex-col tablet:items-center tablet:rounded-none tablet:border-t-0 tablet:border-r tablet:px-2 tablet:pt-[max(env(safe-area-inset-top),20px)] tablet:shadow-[6px_0_24px_rgb(28_28_28/0.05)]"
    >
      <Logo className="mb-6 hidden size-10 tablet:block" />
      <ul className="flex justify-between gap-1 tablet:w-full tablet:flex-col tablet:justify-start tablet:gap-2">
        {items.map(({ to, label, icon: Icon }) => (
          <li key={to} className="flex-1 tablet:flex-none">
            <NavLink
              to={to}
              end={to === '/'}
              className={({ isActive }) =>
                `tap flex flex-col items-center justify-center gap-1 rounded-[18px] py-2 text-[11px] font-medium transition tablet:py-3 tablet:text-[12px] ${
                  isActive ? 'bg-sun text-ink' : 'text-ink-soft'
                }`
              }
            >
              <Icon className="size-[22px]" strokeWidth={1.75} aria-hidden />
              {label}
            </NavLink>
          </li>
        ))}
      </ul>
    </nav>
  )
}
