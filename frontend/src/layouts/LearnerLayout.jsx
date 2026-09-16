import { Outlet } from 'react-router-dom'
import { Button, Group, Text } from '@mantine/core'
import { IconLogout, IconSchool } from '@tabler/icons-react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from '../hooks/useAuth'
import { ROUTES } from '../constants/routes'

/**
 * The learner's shell.
 *
 * ⚠️ NO SIDEBAR, AND NOTHING TO NAVIGATE TO — THAT IS THE WHOLE POINT.
 *
 * This is not AppLayout with items filtered out by permission checks. It is a
 * different application: a header, a list of classes, and a way to sign out. A
 * learner cannot reach the staff screens because there is no link to them and
 * no route mounted under this shell, rather than because a guard turned them
 * away.
 *
 * The difference matters when somebody adds a staff page and forgets to gate
 * it. Under a filtered sidebar that page becomes reachable by typing its URL;
 * here it does not exist in the learner's route tree at all.
 */
export function LearnerLayout() {
  const { user, logout } = useAuth()
  const navigate = useNavigate()

  async function signOut() {
    await logout()
    navigate(ROUTES.LOGIN, { replace: true })
  }

  return (
    <div style={{ minHeight: '100vh', background: 'var(--bg-app, #f6f7f9)' }}>
      <header
        style={{
          display: 'flex', alignItems: 'center', justifyContent: 'space-between',
          padding: '0 24px', height: 60, background: '#fff',
          borderBottom: '1px solid var(--border-subtle, #e6e8ec)',
        }}
      >
        <Group gap={10}>
          <IconSchool size={20} color="var(--accent-blue)" />
          <div>
            <Text fw={700} size="sm" lh={1.2}>AATO</Text>
            <Text size="xs" c="dimmed" lh={1.2}>My classes</Text>
          </div>
        </Group>

        <Group gap="sm">
          <Text size="sm" c="dimmed">{user?.name}</Text>
          <Button
            size="xs" variant="subtle" color="gray"
            leftSection={<IconLogout size={14} />}
            onClick={signOut}
          >
            Sign out
          </Button>
        </Group>
      </header>

      <main style={{ maxWidth: 880, margin: '0 auto', padding: '32px 24px' }}>
        <Outlet />
      </main>
    </div>
  )
}
