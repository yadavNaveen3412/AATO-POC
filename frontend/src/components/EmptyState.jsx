import { Button, Stack, Text } from '@mantine/core'
import { Inbox } from 'lucide-react'

/**
 * EmptyState
 *
 * Shown when a list or table has no data to display.
 *
 * Props:
 *   icon        {ReactNode}  Custom icon (default: Inbox)
 *   title       {string}     Heading text
 *   description {string}     Subtext
 *   action      {ReactNode}  Optional CTA button
 *
 * Usage:
 *   <EmptyState
 *     title="No courses yet"
 *     description="Create your first course to get started."
 *     action={<Button onClick={open}>Create Course</Button>}
 *   />
 */
export function EmptyState({ icon, title, description, action }) {
  return (
    <Stack
      align="center"
      justify="center"
      gap="sm"
      py={64}
      style={{ width: '100%' }}
    >
      <div
        style={{
          width: 52,
          height: 52,
          borderRadius: 12,
          background: '#f1f5f9',
          display: 'flex',
          alignItems: 'center',
          justifyContent: 'center',
          color: '#94a3b8',
        }}
      >
        {icon ?? <Inbox size={24} strokeWidth={1.5} />}
      </div>

      <Stack gap={4} align="center">
        <Text fw={600} size="sm" c="dark.6">
          {title ?? 'Nothing here yet'}
        </Text>
        {description && (
          <Text size="sm" c="dimmed" ta="center" maw={320}>
            {description}
          </Text>
        )}
      </Stack>

      {action && <div style={{ marginTop: 4 }}>{action}</div>}
    </Stack>
  )
}