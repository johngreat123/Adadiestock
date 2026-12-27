import { forgetRegistration, registerDevice } from './lib/device'
import { api } from './services/api'
import { useEffect } from 'react'
import { applyLayout } from './lib/layout'
import { BrowserRouter } from 'react-router-dom'
import { DeviceGate } from './components/DeviceGate'
import { MaintenanceGate } from './components/Maintenance'
import { ShopGate } from './components/ShopGate'
import { InstallPrompt } from './components/InstallPrompt'
import { ShareAppSheet } from './components/ShareAppSheet'
import { EmailSheet } from './components/EmailSheet'
import { AskDialog } from './components/AskDialog'
import { UpdatePrompt } from './components/UpdatePrompt'
import { NotificationToast } from './components/Notifications'
import { useNotifications } from './store/useNotifications'
import { AppRoutes } from './routes/AppRoutes'
import { refreshCatalogue, startSync, syncNow } from './services/syncManager'
import { useAuthStore } from './store/useAuthStore'

let syncStarted = false

export default function App() {
  const role = useAuthStore((s) => s.user?.role)

  // Keep offline sales syncing and a fresh product copy on the phone.
  useEffect(() => {
    if (!role) return
    if (!syncStarted) {
      syncStarted = true
      startSync()
    } else {
      void syncNow()
    }
    void refreshCatalogue().catch(() => undefined)
  }, [role])

  // Live notifications while signed in (stopped at sign-out).
  const ready = useAuthStore((s) => !!s.user && !s.user.must_change_password)
  useEffect(() => {
    if (!ready) return
    useNotifications.getState().start()
    // This device: its id, what kind it is, installed or not (the developer sees it).
    void registerDevice((info) => api.post<{ code: string }>('/devices/register', info))
    return () => { useNotifications.getState().stop(); forgetRegistration() }
  }, [ready])

  // The shop's look & layout (set by the developer) follows the account.
  const layout = useAuthStore((s) => s.user?.layout)
  useEffect(() => { if (layout) applyLayout(layout) }, [layout])

  // Pick up changes the developer made (access, tabs, blocked account)
  // whenever the app is opened again.
  useEffect(() => {
    if (!role) return
    const refresh = () => { if (document.visibilityState === 'visible') void useAuthStore.getState().refreshMe().catch(() => undefined) }
    refresh()
    document.addEventListener('visibilitychange', refresh)
    return () => document.removeEventListener('visibilitychange', refresh)
  }, [role])

  return (
    <DeviceGate>
      <MaintenanceGate>
        <ShopGate>
          <BrowserRouter>
            <AppRoutes />
            {ready && <NotificationToast />}
          </BrowserRouter>
        </ShopGate>
      </MaintenanceGate>
      <InstallPrompt />
      <UpdatePrompt />
      <ShareAppSheet />
      <EmailSheet />
      <AskDialog />
    </DeviceGate>
  )
}
