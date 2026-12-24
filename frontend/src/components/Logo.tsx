/** The ShopStock mark: a shopping bag with rising bars (stock and sales). Same as the app icon. */
export function Logo({ className = 'size-9' }: { className?: string }) {
  return (
    <svg viewBox="0 0 32 32" className={className} aria-hidden fill="none">
      <path d="M12 9.5V8a4 4 0 0 1 8 0v1.5" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" />
      <path d="M7.6 9h16.8a1.4 1.4 0 0 1 1.4 1.3l1.1 15.2a2.2 2.2 0 0 1-2.2 2.4H7.3a2.2 2.2 0 0 1-2.2-2.4l1.1-15.2A1.4 1.4 0 0 1 7.6 9z" fill="currentColor" />
      <rect x="10.4" y="19" width="2.8" height="5" rx="0.9" fill="var(--color-cream)" />
      <rect x="14.6" y="16.4" width="2.8" height="7.6" rx="0.9" fill="var(--color-cream)" />
      <rect x="18.8" y="13.6" width="2.8" height="10.4" rx="0.9" fill="#F7E06B" />
    </svg>
  )
}
