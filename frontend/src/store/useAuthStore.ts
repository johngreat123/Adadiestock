import { TOUR_PERMISSIONS } from '../lib/tour'
import { create } from 'zustand'
import { persist } from 'zustand/middleware'
import { setAuthToken, setMaintenanceHandler, setShopHandler, setUnauthenticatedHandler } from '../services/api'
import { authService, type Me, type RegisterInput } from '../services/auth'

interface AuthState {
  token: string | null
  expiresAt: string | null
  user: Me | null
  login: (email: string, password: string) => Promise<Me>
  /** Returns the signed-in user, or null when the account waits for approval. */
  register: (data: RegisterInput) => Promise<Me | null>
  logout: () => Promise<void>
  refreshMe: () => Promise<void>
  setUser: (user: Me) => void
  clear: () => void
  can: (permission: string) => boolean
}

/**
 * Session state. The token is kept in localStorage so the installed PWA stays
 * signed in; it expires server-side (12 h) and is revoked on logout.
 */
export const useAuthStore = create<AuthState>()(
  persist(
    (set, get) => ({
      token: null,
      expiresAt: null,
      user: null,

      login: async (email, password) => {
        const result = await authService.login(email, password)
        setAuthToken(result.token)
        set({ token: result.token, expiresAt: result.expires_at, user: result.user })
        return result.user
      },

      register: async (data) => {
        const result = await authService.register(data)
        if (result.pending) return null
        setAuthToken(result.token)
        set({ token: result.token, expiresAt: result.expires_at, user: result.user })
        return result.user
      },

      logout: async () => {
        try {
          await authService.logout()
        } finally {
          get().clear()
        }
      },

      refreshMe: async () => {
        const user = await authService.me()
        set({ user })
      },

      setUser: (user) => set({ user }),

      clear: () => {
        setAuthToken(null)
        localStorage.removeItem('shopstock-shop-name') // the next person on this phone has their own shop
        set({ token: null, expiresAt: null, user: null })
      },

      // Not signed in: the tour may look at screens (never change anything).
      can: (permission) => { const u = get().user; return u ? u.permissions.includes(permission) : TOUR_PERMISSIONS.includes(permission) },
    }),
    {
      name: 'shopstock-auth',
      partialize: (s) => ({ token: s.token, expiresAt: s.expiresAt, user: s.user }),
      onRehydrateStorage: () => (state) => {
        if (!state?.token) return
        if (state.expiresAt && new Date(state.expiresAt) <= new Date()) {
          state.clear()
          return
        }
        setAuthToken(state.token)
      },
    },
  ),
)

setUnauthenticatedHandler(() => useAuthStore.getState().clear())
// No shop yet, or it was hidden: reload who I am so the right screen shows.
setShopHandler(() => void useAuthStore.getState().refreshMe().catch(() => undefined))
setMaintenanceHandler((message, until) => useAuthStore.setState((s) => (s.user ? { user: { ...s.user, maintenance: { message, until } } } : {})))
