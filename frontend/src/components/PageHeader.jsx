import { Group, Stack, Text, Title } from '@mantine/core'

/**
 * PageHeader
 *
 * Renders a consistent page heading used at the top of every page.
 *
 * Props:
 *   title       {string}     Required — main page title
 *   description {string}     Optional — subtitle / description line
 *   actions     {ReactNode}  Optional — right-aligned action buttons
 *
 * Usage:
 *   <PageHeader
 *     title="Roles & Permissions"
 *     description="Configure roles, see who owns each workflow stage, and check role compatibility."
 *     actions={<Button>Create Role</Button>}
 *   />
 */
export function PageHeader({ title, description, actions }) {
  return (
    <Group justify="space-between" align="flex-start" mb="xl">
      <Stack gap={2}>
        <Title
          order={2}
          style={{
            fontSize: '1.35rem',
            fontWeight: 700,
            letterSpacing: '-0.02em',
            color: 'var(--text-primary)',
          }}
        >
          {title}
        </Title>
        {description && (
          <Text size="sm" c="dimmed">
            {description}
          </Text>
        )}
      </Stack>

      {actions && (
        <Group gap="sm" style={{ flexShrink: 0 }}>
          {actions}
        </Group>
      )}
    </Group>
  )
}