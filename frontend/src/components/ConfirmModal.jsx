import { Button, Group, Modal, Stack, Text } from '@mantine/core'
import { AlertTriangle } from 'lucide-react'

/**
 * ConfirmModal
 *
 * A reusable confirmation dialog for destructive actions (delete, revoke, etc.).
 *
 * Props:
 *   opened      {boolean}    Controlled open state
 *   onClose     {function}   Called when modal is dismissed
 *   onConfirm   {function}   Called when user confirms the action
 *   title       {string}     Modal title  (default: "Are you sure?")
 *   message     {string}     Body text describing the action
 *   confirmLabel {string}    Confirm button label (default: "Delete")
 *   loading     {boolean}    Shows spinner on confirm button while mutation runs
 *   danger      {boolean}    If true, confirm button is red (default: true)
 *
 * Usage:
 *   <ConfirmModal
 *     opened={opened}
 *     onClose={close}
 *     onConfirm={() => deleteMutation.mutate(id)}
 *     title="Delete Course"
 *     message={`Are you sure you want to delete "${course.name}"? This cannot be undone.`}
 *     loading={deleteMutation.isPending}
 *   />
 */
export function ConfirmModal({
  opened,
  onClose,
  onConfirm,
  title = 'Are you sure?',
  message = 'This action cannot be undone.',
  confirmLabel = 'Delete',
  loading = false,
  danger = true,
}) {
  return (
    <Modal
      opened={opened}
      onClose={onClose}
      title={null}
      centered
      size="sm"
      withCloseButton={false}
      overlayProps={{ blur: 2, opacity: 0.4 }}
    >
      <Stack gap="md" p="xs">
        {/* Icon + title */}
        <Group gap="sm" align="flex-start">
          <div
            style={{
              width: 36,
              height: 36,
              borderRadius: 8,
              background: danger ? '#fee2e2' : '#fef3c7',
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
              flexShrink: 0,
            }}
          >
            <AlertTriangle
              size={18}
              color={danger ? '#dc2626' : '#d97706'}
              strokeWidth={2}
            />
          </div>
          <Stack gap={2}>
            <Text fw={600} size="sm" c="dark.8">
              {title}
            </Text>
            <Text size="sm" c="dimmed" style={{ lineHeight: 1.5 }}>
              {message}
            </Text>
          </Stack>
        </Group>

        {/* Actions */}
        <Group justify="flex-end" gap="sm" mt="xs">
          <Button variant="default" size="sm" onClick={onClose} disabled={loading}>
            Cancel
          </Button>
          <Button
            size="sm"
            color={danger ? 'red' : 'yellow'}
            onClick={onConfirm}
            loading={loading}
          >
            {confirmLabel}
          </Button>
        </Group>
      </Stack>
    </Modal>
  )
}