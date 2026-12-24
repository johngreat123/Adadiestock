import basicSsl from '@vitejs/plugin-basic-ssl'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'
import { VitePWA } from 'vite-plugin-pwa'
import pkg from './package.json' with { type: 'json' }

// Every build gets an id; the app compares it with /version.json on the
// server and offers the update when they differ.
const BUILD = { version: pkg.version, built: new Date().toISOString() }

// The Laravel API runs on :8000 (php artisan serve). In development the
// browser talks only to Vite, which forwards /api and /storage to Laravel.
//
// `npm run dev:https` → self-signed HTTPS on the LAN. Phones need HTTPS for
// installing the app, offline mode (service worker) and the camera scanner.
const https = process.env.HTTPS === '1'

export default defineConfig({
  define: {
    __APP_VERSION__: JSON.stringify(BUILD.version),
    __APP_BUILT__: JSON.stringify(BUILD.built),
  },
  plugins: [
    {
      name: 'shopstock-version-file',
      generateBundle() {
        this.emitFile({ type: 'asset', fileName: 'version.json', source: JSON.stringify(BUILD) })
      },
    },
    react(),
    tailwindcss(),
    ...(https ? [basicSsl()] : []),
    VitePWA({
      // Ask before updating (never reload in the middle of a sale): see UpdatePrompt.
      registerType: 'prompt',
      injectRegister: false,
      includeAssets: ['icons/apple-touch-icon.png', 'icons/icon-maskable-192.png', 'icons/icon-maskable-512.png', 'favicon.svg'],
      manifest: {
        name: 'ShopStock',
        short_name: 'ShopStock',
        description: 'Add stock, sell, and see what is left and what you made: on your phone or tablet, even offline.',
        lang: 'en-GH',
        start_url: '/',
        scope: '/',
        display: 'standalone',
        orientation: 'any', // phones in portrait, tablets either way
        background_color: '#F6F2E9',
        theme_color: '#F6F2E9',
        icons: [
          { src: '/icons/icon-192.png', sizes: '192x192', type: 'image/png' },
          { src: '/icons/icon-512.png', sizes: '512x512', type: 'image/png' },
          { src: '/icons/icon-maskable-192.png', sizes: '192x192', type: 'image/png', purpose: 'maskable' },
          { src: '/icons/icon-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
        ],
      },
      workbox: {
        // App shell: every built file, so the app opens with no connection.
        globPatterns: ['**/*.{js,css,html,svg,png,woff2}'],
        navigateFallback: '/index.html',
        navigateFallbackDenylist: [/^\/api\//, /^\/storage\//, /^\/guide\//],
        // The user guide (/guide/) is a separate page with many pictures: not part of the app shell.
        globIgnores: ['guide/**'],
        runtimeCaching: [
          {
            // The user guide: saved after the first visit so it opens offline too.
            urlPattern: ({ url }) => url.pathname.startsWith('/guide/'),
            handler: 'StaleWhileRevalidate',
            options: { cacheName: 'user-guide', expiration: { maxEntries: 80 } },
          },
          {
            // Product photos (signed URLs): show the last copy when offline.
            urlPattern: ({ url }) => url.pathname.startsWith('/storage/'),
            handler: 'CacheFirst',
            options: {
              cacheName: 'product-photos',
              expiration: { maxEntries: 400, maxAgeSeconds: 60 * 60 * 24 * 30 },
              cacheableResponse: { statuses: [0, 200] },
              // Ignore the changing signature/expiry so one photo = one cache entry.
              matchOptions: { ignoreSearch: true },
            },
          },
        ],
        // API data is NOT cached by the service worker: the app keeps its own
        // offline copy in IndexedDB, so money and stock are never served stale by accident.
      },
      devOptions: { enabled: https, type: 'module', navigateFallback: 'index.html' },
    }),
  ],
  server: {
    port: 5173,
    host: true, // reachable from phones on the same Wi-Fi (http(s)://<mac-ip>:5173)
    proxy: {
      '/api': { target: 'http://localhost:8000', changeOrigin: true },
      // Signed product-photo URLs from Laravel's private disk.
      '/storage': { target: 'http://localhost:8000', changeOrigin: true },
    },
  },
})
