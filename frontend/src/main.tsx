import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import '@fontsource-variable/inter'
import App from './App'
import './index.css'
import { listenForInstall } from './lib/install'
import { startOrientationPolicy } from './lib/orientation'

// Catch the browser's install offer early (it can fire before React mounts).
listenForInstall()
// Installed phone app stays upright; tablets turn freely (never blocks rendering).
startOrientationPolicy()

const root = document.getElementById('root')
if (!root) throw new Error('Missing #root element')

createRoot(root).render(
  <StrictMode>
    <App />
  </StrictMode>,
)
