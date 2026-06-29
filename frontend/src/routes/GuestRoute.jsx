import { Navigate, Outlet } from 'react-router-dom'
import { Center, Loader } from '@mantine/core'
import { useAuth } from '../hooks/useAuth'
import { ROUTES } from '../constants/routes'

/**
 * Wraps guest-only routes (e.g. Login).
 * If the user is already authenticated, redirects them to the dashboard.
 * Shows a spinner while the initial auth check is in progress.
 */
export function GuestRoute() {
  const { isAuthenticated, isLoading } = useAuth()

  if (isLoading) {
    return (
      <Center style={{ height: '100vh' }}>
        <Loader size="md" color="blue" />
      </Center>
    )
  }

  if (isAuthenticated) {
    return <Navigate to={ROUTES.DASHBOARD} replace />
  }

  return <Outlet />
}