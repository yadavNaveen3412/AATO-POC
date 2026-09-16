import { Badge } from '@mantine/core'

/**
 * ⚠️ `live` IS A FACT, NOT A COMPARISON WITH THE CLOCK.
 *
 * A class carries this badge because the credential was handed over or Zoom sent
 * meeting.started. Deriving it from the scheduled window instead would show a
 * class as live that nobody turned up to, and keep showing one as scheduled that
 * the instructor began ten minutes early — which is exactly the question the
 * Live tab exists to answer.
 */
const LABEL = {
  scheduled: 'Scheduled',
  live: 'Live now',
  completed: 'Finished',
  cancelled: 'Cancelled',
}

const COLOUR = {
  scheduled: 'gray',
  live: 'green',
  completed: 'blue',
  cancelled: 'red',
}

export function MeetingStatusBadge({ status }) {
  return (
    <Badge
      color={COLOUR[status] ?? 'gray'}
      variant={status === 'live' ? 'filled' : 'light'}
      size="sm"
      style={{ flexShrink: 0 }}
      leftSection={
        status === 'live' ? (
          /*
           * A quiet pulse rather than a colour alone: "live" is the one state
           * somebody scanning the list is looking for, and colour is the first
           * thing lost to a projector, a colour-vision difference, or a printed
           * screenshot.
           */
          <span
            style={{
              display: 'inline-block', width: 6, height: 6, borderRadius: '50%',
              background: 'currentColor', animation: 'pulse 1.6s ease-in-out infinite',
            }}
          />
        ) : null
      }
    >
      {LABEL[status] ?? status}
    </Badge>
  )
}
