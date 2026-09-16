import { Navigate, Outlet } from 'react-router-dom'
import { Center, Loader } from '@mantine/core'
import { useAuth } from '../hooks/useAuth'
import { ROUTES } from '../constants/routes'
import { isLearner } from '../utils/role.utils'

/**
 * Guards the learner portal.
 *
 * ⚠️ isLearner HERE, isStaff IN ProtectedRoute — NOT ONE FLAG AND ITS INVERSE.
 * A user can legitimately hold both kinds of role, and the two guards answer
 * different questions: "may this person use the learner portal" (yes, their own
 * classes are theirs) and "which shell should they land in" (staff, because the
 * learner portal has no route back out). A single boolean used both ways
 * bounces a dual-role user between the two shells forever.
 */
export function LearnerRoute() {
  const { user, isAuthenticated, isLoading } = useAuth()

  if (isLoading) {
    return (
      <Center style={{ height: '100vh' }}>
        <Loader size="md" color="blue" />
      </Center>
    )
  }

  if (!isAuthenticated) {
    return <Navigate to={ROUTES.LOGIN} replace />
  }

  // Staff who wandered in. The backend would 403 them anyway; this is the tidier half.
  if (!isLearner(user)) {
    return <Navigate to={ROUTES.DASHBOARD} replace />
  }

  return <Outlet />
}
