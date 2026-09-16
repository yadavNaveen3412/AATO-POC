import { Badge, Button, Card, Group, Stack, Text, Tooltip } from '@mantine/core'
import { IconPlayerPlay } from '@tabler/icons-react'
import { MeetingStatusBadge } from './MeetingStatusBadge'
import { formatDuration, formatElapsed, formatWhen } from '../meetingFormat'

/**
 * A class that is running, or whose door has opened.
 *
 * ── CARDS, NOT ROWS, AND THE REASON IS THE JOB
 *
 * This is the one tab where somebody ACTS rather than scans. There are one or
 * two of these, the action is large, and the thing that matters — "this is
 * yours, press it" — should not be a 24-pixel control at the end of a row.
 *
 * ── ⚠️ THE START BUTTON IS THE WHOLE POC, AND IT BELONGS TO EXACTLY ONE PERSON
 *
 * `canStart` is true only for the instructor the class was assigned to. Not the
 * administrator who scheduled it, not whoever owns the Zoom account it runs on,
 * not anybody else holding a staff role. Everyone else sees the class and no
 * button — which is the visible half of a rule that startTicket() re-checks
 * server-side, because a hidden control is not an authorisation rule.
 *
 * ── THE BUTTON STAYS PRESSABLE AFTER THE TAB OPENS
 *
 * Deliberately. A fresh press mints a fresh ticket and a fresh ZAK, which
 * recovers both an expired credential and a pool account that had not finished
 * its previous class. It is the recovery path for every failure on this page,
 * and it costs one API call.
 */
export function LiveMeetingCard({ meeting, now, onStart, isStarting }) {
  const elapsed = formatElapsed(meeting.actual_start_at, now)

  return (
    <Card withBorder radius="md" padding="lg">
      <Group justify="space-between" align="flex-start" wrap="nowrap" gap="lg">
        <Stack gap={6} style={{ minWidth: 0 }}>
          <Group gap="xs">
            <Text fw={600}>{meeting.title}</Text>
            <MeetingStatusBadge status={meeting.status} />
          </Group>

          <Text size="sm" c="dimmed">
            {formatWhen(meeting.start_at)} · {formatDuration(meeting.duration_minutes)}
            {elapsed ? ` · ${elapsed}` : ''}
          </Text>

          <Group gap="xs">
            <Text size="sm">{meeting.instructor_name}</Text>
            {meeting.can_start && <Text size="sm" c="blue.6">(you)</Text>}

            {/*
              Side by side on purpose. Two different people — the one teaching,
              and the licence it runs on — is the entire economic argument.
            */}
            <Text size="sm" c="dimmed">on</Text>
            <Badge variant="light" color="grape" size="sm">
              {meeting.host_account_label}
            </Badge>
          </Group>
        </Stack>

        {meeting.can_start ? (
          <Tooltip label="Opens Zoom in a new tab, as host" withArrow>
            <Button
              color="green"
              leftSection={<IconPlayerPlay size={16} />}
              loading={isStarting}
              onClick={() => onStart(meeting)}
              style={{ flexShrink: 0 }}
            >
              Start as host
            </Button>
          </Tooltip>
        ) : (
          /*
           * Not a disabled button. There is nothing here for this viewer to do
           * and no state in which there would be — saying whose class it is
           * answers the question a greyed-out control would only raise.
           */
          <Text size="xs" c="dimmed" ta="right" style={{ flexShrink: 0, maxWidth: 150 }}>
            Only {meeting.instructor_name} can start this class
          </Text>
        )}
      </Group>
    </Card>
  )
}
