import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { Center, Loader } from '@mantine/core'
import { useAuth } from '../hooks/useAuth'
import { ROUTES } from '../constants/routes'

/**
 * Wraps any route that requires authentication.
 * While the auth state is loading (checking token on mount), shows a full-screen spinner.
 * If not authenticated, redirects to /login preserving the intended destination.
 */
export function ProtectedRoute() {
  const { isAuthenticated, isLoading } = useAuth()
  const location = useLocation()

  if (isLoading) {
    return (
      <Center style={{ height: '100vh' }}>
        <Loader size="md" color="blue" />
      </Center>
    )
  }

  if (!isAuthenticated) {
    return <Navigate to={ROUTES.LOGIN} state={{ from: location }} replace />
  }

  return <Outlet />
}