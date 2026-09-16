import { lazy, Suspense } from 'react'
import { Routes, Route, Navigate } from 'react-router-dom'
import { Center, Loader } from '@mantine/core'
import { ProtectedRoute } from './ProtectedRoute'
import { LearnerRoute } from './LearnerRoute'
import { GuestRoute } from './GuestRoute'
import { AppLayout } from '../layouts/AppLayout'
import { LearnerLayout } from '../layouts/LearnerLayout'
import { ROUTES } from '../constants/routes'

// ── Lazy-loaded pages ──────────────────────────────────────────────────
// Login
const LoginPage = lazy(() => import('../features/auth/LoginPage'))

// Main pages
const DashboardPage        = lazy(() => import('../features/dashboard/DashboardPage'))
const RolesPage            = lazy(() => import('../features/roles/RolesPage'))
const PermissionMatrixPage = lazy(() => import('../features/permissions/PermissionMatrixPage'))
const UsersPage            = lazy(() => import('../features/users/UsersPage'))
const CoursesPage          = lazy(() => import('../features/courses/CoursesPage'))
const ContentPage          = lazy(() => import('../features/content/ContentPage'))
const ExamsPage            = lazy(() => import('../features/exams/ExamsPage'))
const FinancePage          = lazy(() => import('../features/finance/FinancePage'))
const WorkflowsPage        = lazy(() => import('../features/workflows/WorkflowsPage'))
const ZoomPocPage          = lazy(() => import('../features/zoom-poc/ZoomPocPage'))
const LearnerMeetingsPage  = lazy(() => import('../features/zoom-poc/LearnerMeetingsPage'))

// ── Fallback spinner shown during lazy-load ────────────────────────────
function PageLoader() {
  return (
    <Center style={{ height: '100%', minHeight: '300px' }}>
      <Loader size="md" color="blue" />
    </Center>
  )
}

// ── Router ─────────────────────────────────────────────────────────────
export function AppRouter() {
  return (
    <Suspense fallback={<PageLoader />}>
      <Routes>

        {/* ── Guest routes (redirect to dashboard if already logged in) ── */}
        <Route element={<GuestRoute />}>
          <Route path={ROUTES.LOGIN} element={<LoginPage />} />
        </Route>

        {/* ── The learner portal ────────────────────────────────────────
            A separate shell with its own guard and its own layout. Deliberately
            NOT nested inside the staff tree: a staff page added later and left
            ungated is still unreachable from here, because it is not mounted in
            this branch at all. */}
        <Route element={<LearnerRoute />}>
          <Route element={<LearnerLayout />}>
            <Route path={ROUTES.LEARNER_MEETINGS} element={<LearnerMeetingsPage />} />
          </Route>
        </Route>

        {/* ── Protected routes (redirect to login if not authenticated) ── */}
        <Route element={<ProtectedRoute />}>
          <Route element={<AppLayout />}>

            <Route path={ROUTES.DASHBOARD}         element={<DashboardPage />} />
            <Route path={ROUTES.ROLES}             element={<RolesPage />} />
            <Route path={ROUTES.PERMISSION_MATRIX} element={<PermissionMatrixPage />} />
            <Route path={ROUTES.USERS}             element={<UsersPage />} />
            <Route path={ROUTES.COURSES}           element={<CoursesPage />} />
            <Route path={ROUTES.CONTENT}           element={<ContentPage />} />
            <Route path={ROUTES.EXAMS}             element={<ExamsPage />} />
            <Route path={ROUTES.FINANCE}           element={<FinancePage />} />
            <Route path={ROUTES.WORKFLOWS}         element={<WorkflowsPage />} />
            <Route path={ROUTES.ZOOM_POC}          element={<ZoomPocPage />} />

            {/* Catch-all → dashboard */}
            <Route path="*" element={<Navigate to={ROUTES.DASHBOARD} replace />} />

          </Route>
        </Route>

      </Routes>
    </Suspense>
  )
}