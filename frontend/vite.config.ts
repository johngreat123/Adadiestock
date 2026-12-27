import basicSsl from '@vitejs/plugin-basic-ssl'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'
import { VitePWA } from 'vite-plugin-pwa'
import { readdirSync } from 'node:fs'
import { resolve } from 'node:path'
import pkg from './package.json' with { type: 'json' }

// Extra pages: any other .html file here (e.g. tools.html) is built as its own
// page at /tools/, outside the app: not cached for offline, no service worker.
const PAGES = readdirSync(import.meta.dirname).filter((f) => f.endsWith('.html') && f !== 'index.html').map((f) => f.slice(0, -5))
const pageRoute = (url: string) => PAGES.find((p) => url === `/${p}` || url.startsWith(`/${p}/`) || url.startsWith(`/${p}?`))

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
  build: {
    rollupOptions: {
      input: Object.fromEntries([['main', resolve(import.meta.dirname, 'index.html')], ...PAGES.map((p) => [p, resolve(import.meta.dirname, `${p}.html`)])]),
    },
  },
  plugins: [
    {
      // In development, /<page>/anything opens <page>.html (like the server does).
      name: 'shopstock-extra-pages',
      configureServer(server) {
        server.middlewares.use((req, _res, next) => {
          const page = req.url ? pageRoute(req.url.split('#')[0]) : undefined
          if (page && !req.url!.includes('.')) req.url = `/${page}.html`
          next()
        })
      },
    },
    {
      // The built pages may run only their own script files: an injected
      // <script>, a script from another site, a foreign form or <base> tag is
      // refused by the browser, even where the server's headers are missing
      // (e.g. a page the offline app serves from its cache). Build only: the
      // dev server needs inline scripts for hot reload.
      name: 'shopstock-page-policy',
      apply: 'build',
      transformIndexHtml: {
        order: 'post',
        handler(html, ctx) {
          // Extra pages (not the app itself) may also show map tiles.
          const extra = !ctx.filename.endsWith('index.html')
          const policy = [
            "default-src 'self'", "script-src 'self'", "style-src 'self' 'unsafe-inline'",
            extra ? "img-src 'self' data: blob: https://tile.openstreetmap.org" : "img-src 'self' data: blob:",
            "font-src 'self'", "connect-src 'self'", "media-src 'self' blob:", "worker-src 'self'", "manifest-src 'self'",
            "frame-src 'none'", "object-src 'none'", extra ? "base-uri 'none'" : "base-uri 'self'", "form-action 'self'",
          ].join('; ')
          return html.replace(/<head>/i, `<head>\n    <meta http-equiv="Content-Security-Policy" content="${policy}" />`)
        },
      },
    },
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
        navigateFallbackDenylist: [/^\/api\//, /^\/storage\//, /^\/guide\//, ...PAGES.map((p) => new RegExp(`^/${p}(/|$)`))],
        // The user guide (/guide/) is a separate page with many pictures: not part of the app shell.
        globIgnores: ['guide/**', ...PAGES.map((p) => `${p}.html`), ...PAGES.map((p) => `assets/${p}-*`)],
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
