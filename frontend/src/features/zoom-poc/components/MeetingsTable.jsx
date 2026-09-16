import { Badge, Button, Table, Text, Tooltip } from '@mantine/core'
import { IconPlayerPlay } from '@tabler/icons-react'
import { MeetingStatusBadge } from './MeetingStatusBadge'
import { formatDuration, formatWhen } from '../meetingFormat'

/**
 * The classroom register — Upcoming and Past.
 *
 * ── A TABLE, WHERE LIVE NOW IS CARDS, AND THE SPLIT IS NOT COSMETIC
 *
 * Upcoming and Past are things somebody SCANS: rows, looking for one course or
 * one date, comparing instructors down a column. Live Now is one or two classes
 * somebody ACTS on. Two jobs, two shapes — see LiveMeetingCard.
 *
 * ── ⚠️ THE HOST COLUMN IS THE DEMO'S PUNCHLINE
 *
 * Instructor and "Hosting on" are two different people, side by side in every
 * row, and the whole economic argument is in that gap: the class runs on a
 * licence the person teaching it does not own and has never signed into.
 *
 * ── ⚠️ START IS DISABLED HERE, NOT HIDDEN
 *
 * A class whose door has not opened cannot be started, but the assigned
 * instructor should still be able to SEE that it is theirs to start — a control
 * that appears from nowhere ten minutes before a class is harder to trust than
 * one that has been sitting there greyed out saying when it will work.
 *
 * Everyone else gets no button at all, including administrators and including
 * whoever owns the Zoom account the class runs on. `canStart` is the server's
 * answer, and pressing it is re-checked server-side regardless — a hidden
 * control is not an authorisation rule.
 */
export function MeetingsTable({ meetings, variant, gateMinutes }) {
  const isPast = variant === 'past'

  return (
    <Table highlightOnHover verticalSpacing="sm" striped="even">
      <Table.Thead>
        <Table.Tr>
          <Table.Th>Class</Table.Th>
          <Table.Th>{isPast ? 'Ran' : 'Starts'}</Table.Th>
          <Table.Th>Instructor</Table.Th>
          <Table.Th>Hosting on</Table.Th>
          <Table.Th>Status</Table.Th>
          {!isPast && <Table.Th />}
        </Table.Tr>
      </Table.Thead>

      <Table.Tbody>
        {meetings.map((m) => (
          <Table.Tr key={m.id}>
            <Table.Td>
              <Text size="sm" fw={500}>{m.title}</Text>
              {m.course && <Text size="xs" c="dimmed">{m.course}</Text>}
            </Table.Td>

            <Table.Td>
              <Text size="sm">{formatWhen(m.start_at)}</Text>
              <Text size="xs" c="dimmed">{formatDuration(m.duration_minutes)}</Text>
            </Table.Td>

            <Table.Td>
              <Text size="sm">{m.instructor_name}</Text>
              {m.can_start && <Text size="xs" c="blue.6">you</Text>}
            </Table.Td>

            <Table.Td>
              <Badge variant="light" color="grape" size="sm">{m.host_account_label}</Badge>
              <Text size="xs" c="dimmed">{m.host_account_zoom_user}</Text>
            </Table.Td>

            <Table.Td><MeetingStatusBadge status={m.status} /></Table.Td>

            {!isPast && (
              <Table.Td align="right">
                {m.can_start && (
                  <Tooltip
                    label={`Opens ${gateMinutes} minutes before the class starts`}
                    withArrow
                  >
                    {/* A span, because Mantine's Tooltip cannot hear a disabled button. */}
                    <span>
                      <Button
                        size="xs" variant="light" disabled
                        leftSection={<IconPlayerPlay size={13} />}
                      >
                        Start
                      </Button>
                    </span>
                  </Tooltip>
                )}
              </Table.Td>
            )}
          </Table.Tr>
        ))}
      </Table.Tbody>
    </Table>
  )
}
