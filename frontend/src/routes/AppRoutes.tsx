import { Boxes, ChartColumn, Home, MoreHorizontal, ShoppingBag } from 'lucide-react'
import type { ReactNode } from 'react'
import { Navigate, Outlet, Route, Routes } from 'react-router-dom'
import { BottomNav, type NavItem } from '../components/BottomNav'
import ChangePassword from '../pages/auth/ChangePassword'
import Login from '../pages/auth/Login'
import Join from '../pages/auth/Join'
import Register from '../pages/auth/Register'
import More from '../pages/More'
import Help from '../pages/Help'
import Leases from '../pages/seller/Leases'
import Customers, { CustomerView } from '../pages/seller/Customers'
import LeaseDetail from '../pages/seller/LeaseDetail'
import LeaseNew from '../pages/seller/LeaseNew'
import ActivityLog from '../pages/seller/ActivityLog'
import Adjustments from '../pages/seller/Adjustments'
import Categories from '../pages/seller/Categories'
import ProductSizes from '../pages/seller/ProductSizes'
import Dashboard from '../pages/seller/Dashboard'
import Items from '../pages/seller/Items'
import ProductDetail from '../pages/seller/ProductDetail'
import ProductForm from '../pages/seller/ProductForm'
import ProductImport from '../pages/seller/ProductImport'
import Products from '../pages/seller/Products'
import OfflineReceipt from '../pages/seller/OfflineReceipt'
import Receipt from '../pages/seller/Receipt'
import Reports from '../pages/seller/Reports'
import Receive from '../pages/seller/Receive'
import ReceiveDetail from '../pages/seller/ReceiveDetail'
import ReceiveNew from '../pages/seller/ReceiveNew'
import SaleDetail from '../pages/seller/SaleDetail'
import Sales from '../pages/seller/Sales'
import Settings from '../pages/seller/Settings'
import StockCount from '../pages/seller/StockCount'
import SyncCenter from '../pages/seller/SyncCenter'
import Support from '../pages/seller/Support'
import { useAuthStore } from '../store/useAuthStore'
import { TourMode } from '../components/TourMode'
import { TOUR_PERMISSIONS } from '../lib/tour'
import { useHideOnScroll } from '../lib/scrollChrome'

/** Owner (and developer for support): Home · Stock · Items · Sales · More. */
const SELLER_NAV: NavItem[] = [
  { key: 'home', to: '/', label: 'Home', icon: Home },
  { key: 'stock', to: '/receive', label: 'Stock', icon: Boxes, permission: 'goods.view' },
  { key: 'items', to: '/items', label: 'Items', icon: ShoppingBag, permission: 'sales.create' },
  { key: 'sales', to: '/sales', label: 'Sales', icon: ChartColumn, permission: 'sales.view' },
  { to: '/more', label: 'More', icon: MoreHorizontal },
]

/** Tabs this user sees: the developer can hide tabs or switch off what is behind them. */
function useVisibleNav(): NavItem[] {
  const user = useAuthStore((s) => s.user)
  const hidden = user?.hidden_tabs ?? []
  const perms = user ? user.permissions : TOUR_PERMISSIONS
  return SELLER_NAV.filter((t) => !(t.key && hidden.includes(t.key)) && (!t.permission || perms.includes(t.permission)))
}

/** A hidden tab's screen sends the user to the first tab they can use. */
function Tab({ id, children }: { id: string; children: ReactNode }) {
  const nav = useVisibleNav()
  if (nav.some((t) => t.key === id)) return children
  const first = nav.find((t) => t.key) ?? nav[nav.length - 1]!
  return <Navigate to={first.to} replace />
}

/** Signed out: a tour of the app (look, no actions). Forces the password change after a reset. */
function RequireAuth({ children }: { children: ReactNode }) {
  const user = useAuthStore((s) => s.user)
  if (!user) return <TourMode>{children}</TourMode>
  if (user.must_change_password) return <Navigate to="/change-password" replace />
  return children
}

/** Hides a screen from users without the permission (the API checks again). */
function Can({ permission, children }: { permission: string; children: ReactNode }) {
  return useAuthStore((s) => s.can(permission)) ? children : <Navigate to="/more" replace />
}

function Shell() {
  const nav = useVisibleNav()
  useHideOnScroll()
  return (
    <div className="min-h-dvh pb-28 tablet:pb-8 tablet:pl-(--rail)">
      <Outlet />
      <BottomNav items={nav} />
    </div>
  )
}

function SellerRoutes() {
  return (
    <Routes>
      <Route element={<Shell />}>
        <Route index element={<Tab id="home"><Dashboard /></Tab>} />
        <Route path="receive" element={<Tab id="stock"><Receive /></Tab>} />
        <Route path="receive/:id" element={<ReceiveDetail />} />
        <Route path="items" element={<Can permission="sales.create"><Tab id="items"><Items /></Tab></Can>} />
        <Route path="sales" element={<Tab id="sales"><Sales /></Tab>} />
        <Route path="sales/:id" element={<SaleDetail />} />
        <Route path="more" element={<More />} />
        <Route path="products" element={<Can permission="products.view"><Products /></Can>} />
        <Route path="products/:id" element={<ProductDetail />} />
        <Route path="categories" element={<Can permission="categories.manage"><Categories /></Can>} />
        <Route path="adjustments" element={<Can permission="stock.adjust"><Adjustments /></Can>} />
        <Route path="sync" element={<SyncCenter />} />
        <Route path="credit-sales" element={<Can permission="sales.view"><Leases /></Can>} />
        <Route path="customers" element={<Can permission="sales.view"><Customers /></Can>} />
        <Route path="customers/view" element={<Can permission="sales.view"><CustomerView /></Can>} />
        <Route path="credit-sales/:id" element={<Can permission="sales.view"><LeaseDetail /></Can>} />
        <Route path="reports" element={<Can permission="reports.view"><Reports /></Can>} />
        <Route path="activity" element={<Can permission="activity.view"><ActivityLog /></Can>} />
        <Route path="support" element={<Can permission="system.admin"><Support /></Can>} />
        <Route path="settings" element={<Can permission="settings.manage"><Settings /></Can>} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Route>
      {/* Full-screen flows without the bottom bar */}
      <Route path="credit-sales/new" element={<Can permission="sales.create"><LeaseNew /></Can>} />
      <Route path="receive/new" element={<Can permission="goods.receive"><ReceiveNew /></Can>} />
      <Route path="products/new" element={<Can permission="products.manage"><ProductForm /></Can>} />
      <Route path="products/new-sizes" element={<Can permission="products.manage"><ProductSizes /></Can>} />
      <Route path="products/import" element={<Can permission="products.manage"><ProductImport /></Can>} />
      <Route path="stock-count" element={<Can permission="stock.adjust"><StockCount /></Can>} />
      <Route path="products/:id/edit" element={<Can permission="products.manage"><ProductForm /></Can>} />
      <Route path="sales/:id/receipt" element={<Receipt />} />
      <Route path="sales/offline/:key" element={<OfflineReceipt />} />
    </Routes>
  )
}


export function AppRoutes() {
  const user = useAuthStore((s) => s.user)

  return (
    <Routes>
      <Route path="/join/:code" element={<Join />} />
      <Route path="/register" element={user ? <Navigate to="/" replace /> : <Register />} />
      <Route path="/setup" element={<Navigate to="/register" replace />} />
      <Route path="/help" element={<Help />} />
      <Route path="/login" element={user && !user.must_change_password ? <Navigate to="/" replace /> : <Login />} />
      <Route path="/change-password" element={user ? <ChangePassword /> : <Navigate to="/login" replace />} />
      <Route path="/*" element={<RequireAuth><SellerRoutes /></RequireAuth>} />
    </Routes>
  )
}
