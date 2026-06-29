import { Center, Loader, Stack, Text } from '@mantine/core'

/**
 * LoadingSpinner
 *
 * A centered loading indicator.
 * Use for full-page loads or section placeholders while data is fetching.
 *
 * Props:
 *   label   {string}   Optional label below the spinner
 *   height  {number|string}  Container height (default: '100%')
 *   size    {"xs"|"sm"|"md"|"lg"|"xl"}  Mantine loader size (default: "md")
 *
 * Usage:
 *   // Full-area spinner
 *   <LoadingSpinner />
 *
 *   // Section spinner with label
 *   <LoadingSpinner label="Loading roles..." height={200} />
 */
export function LoadingSpinner({ label, height = '100%', size = 'md' }) {
  return (
    <Center style={{ height, minHeight: 120 }}>
      <Stack align="center" gap="xs">
        <Loader size={size} color="blue" />
        {label && (
          <Text size="xs" c="dimmed">
            {label}
          </Text>
        )}
      </Stack>
    </Center>
  )
}