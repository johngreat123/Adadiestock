import { api } from './api'

export type Role = 'developer' | 'seller'

export interface Me {
  id: number
  name: string
  email: string
  phone: string | null
  role: Role
  role_label: string
  is_active: boolean
  is_locked: boolean
  must_change_password: boolean
  last_login_at: string | null
  permissions: string[]
  /** Bottom tabs the developer has hidden for the shop manager. */
  hidden_tabs?: string[]
  layout?: import('../lib/layout').Layout
  /** Set by support: the app shows a "back soon" screen instead of working. */
  maintenance?: { message: string; until: string | null } | null
  /** Their own shop (each person has one; nobody sees another's). Null until they create it. */
  shop?: ShopInfo | null
  /** No shop yet: the app asks them to create one. */
  needs_shop?: boolean
  /** Email confirmed with a 6-digit code: needed to email data, export it or close the account. */
  email_verified?: boolean
}

export interface ShopInfo { id: number; name: string; hidden: boolean; hidden_reason: string | null }

export interface EmailCodeSent { verified: boolean; sent_to?: string; minutes?: number; resend_in: number; local_code?: string }

export interface LoginResult {
  token: string
  expires_at: string | null
  user: Me
}

export interface RegisterInput {
  shop: string
  name: string
  email: string
  phone: string
  password: string
  password_confirmation: string
  /** Hidden trap field: people leave it empty, bots fill it. */
  website?: string
  /** The encrypted code from a share link, when they came through one. */
  invite?: string
}

/** First person: signed in at once. Later sign-ups wait for approval. */
export type RegisterResult = (LoginResult & { pending: false }) | { pending: true; name: string }

export interface SignupStatus {
  open: boolean
  /** No shop yet: this person creates it (asks for the shop name). */
  first: boolean
  ready: boolean
  /** Only the server checks that failed. */
  requirements: { label: string; ok: boolean }[]
}

export const authService = {
  login: (email: string, password: string) =>
    api.post<LoginResult>('/auth/login', { login: email, password, device_name: deviceName() }),
  /** First-time owner sign-up (open until the owner has registered). */
  register: (data: RegisterInput) => api.post<RegisterResult>('/setup', data),
  signupStatus: () => api.get<SignupStatus>('/setup'),
  me: () => api.get<Me>('/auth/me'),
  forgot: (login: string) => api.post<{ sent: boolean; minutes: number; resend_in?: number }>('/auth/forgot', { login }),
  /** Create my own shop (once). */
  createShop: (name: string) => api.post<{ user: Me }>('/shop', { name }),
  /** Email me a 6-digit code to confirm my email (one each 30 seconds). */
  sendEmailCode: () => api.post<EmailCodeSent>('/me/email/code'),
  verifyEmail: (code: string) => api.post<{ user: Me }>('/me/email/verify', { code }),
  /** Close my account for good (my shop goes with it). */
  closeAccount: (password: string) => api.delete<{ closed: boolean }>('/me', { password, confirm: 'DELETE' }),
  reset: (login: string, code: string, password: string, password_confirmation: string) =>
    api.post<{ reset: boolean }>('/auth/reset', { login, code, password, password_confirmation }),
  logout: () => api.post<null>('/auth/logout'),
  changePassword: (current_password: string, password: string, password_confirmation: string) =>
    api.post<Me>('/auth/change-password', { current_password, password, password_confirmation }),
}

/** A readable label for the token list, e.g. "iPhone · Safari". */
function deviceName(): string {
  const ua = navigator.userAgent
  const device = /iPhone|iPad|Android|Macintosh|Windows/.exec(ua)?.[0] ?? 'Device'
  const browser = /Edg|Chrome|Firefox|Safari/.exec(ua)?.[0] ?? 'Browser'
  return `${device} · ${browser === 'Edg' ? 'Edge' : browser}`
}
