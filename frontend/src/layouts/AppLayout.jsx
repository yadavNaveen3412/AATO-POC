import { Outlet } from 'react-router-dom'
import { Sidebar } from './Sidebar'
import { TopHeader } from './TopHeader'

/**
 * AppLayout
 *
 * The main authenticated shell:
 *
 *  ┌──────────────┬───────────────────────────────────────┐
 *  │              │  TopHeader                            │
 *  │   Sidebar    ├───────────────────────────────────────┤
 *  │              │                                       │
 *  │              │  <Outlet /> (page content)            │
 *  │              │                                       │
 *  └──────────────┴───────────────────────────────────────┘
 *
 * Sidebar is fixed-width (248px) and full-height.
 * Content area scrolls independently.
 */
export function AppLayout() {
  return (
    <div className="app-shell">
      <Sidebar />

      <div className="main-area">
        <TopHeader />

        <main className="page-content fade-in">
          <Outlet />
        </main>
      </div>
    </div>
  )
}