import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { Center, Loader } from '@mantine/core'
import { useAuth } from '../hooks/useAuth'
import { ROUTES } from '../constants/routes'
import { isStaff } from '../utils/role.utils'

/**
 * Wraps any route that requires authentication.
 * While the auth state is loading (checking token on mount), shows a full-screen spinner.
 * If not authenticated, redirects to /login preserving the intended destination.
 */
export function ProtectedRoute() {
  const { user, isAuthenticated, isLoading } = useAuth()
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

  /*
   * A learner who reached a staff URL — by typing it, or by a stale `from`
   * carried through login — is sent to their own portal rather than shown an
   * empty shell.
   *
   * isStaff(), not !isLearner(): somebody holding both kinds of role belongs
   * here, because the learner portal has no route back out of it.
   */
  if (!isStaff(user)) {
    return <Navigate to={ROUTES.LEARNER_MEETINGS} replace />
  }

  return <Outlet />
}