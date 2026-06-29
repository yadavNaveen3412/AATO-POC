import { Alert, Button, Group, Text } from '@mantine/core'
import { AlertCircle, RefreshCw } from 'lucide-react'

/**
 * ErrorAlert
 *
 * Displays a friendly inline error message when a query fails.
 * Optionally shows a retry button.
 *
 * Props:
 *   message  {string}    Error message to display
 *   onRetry  {function}  If provided, shows a "Try again" button
 *   title    {string}    Alert title (default: "Something went wrong")
 *
 * Usage:
 *   if (isError) return <ErrorAlert message={error.message} onRetry={refetch} />
 */
export function ErrorAlert({
  message,
  onRetry,
  title = 'Something went wrong',
}) {
  return (
    <Alert
      icon={<AlertCircle size={16} />}
      title={title}
      color="red"
      variant="light"
      radius="md"
    >
      <Text size="sm" c="dimmed" mb={onRetry ? 'sm' : 0}>
        {message ?? 'An unexpected error occurred. Please try again.'}
      </Text>
      {onRetry && (
        <Group>
          <Button
            size="xs"
            variant="light"
            color="red"
            leftSection={<RefreshCw size={12} />}
            onClick={onRetry}
          >
            Try again
          </Button>
        </Group>
      )}
    </Alert>
  )
}