import { useCallback, useEffect, useRef, useState } from 'react'
import { Badge, Button, Card, Group, Loader, Stack, Text, Tooltip } from '@mantine/core'
import { IconExternalLink, IconCalendarOff } from '@tabler/icons-react'
import ZoomPocService from '../../services/zoomPoc.service'
import { formatDuration, formatWhen } from './meetingFormat'

/*
| The learner's entire application: the classes they may attend, and a door into
| the one that is open.
|
| ⚠️ NOTE WHAT IS NOT HERE. No host account, no Zoom meeting number, no schedule
| controls. Which organisational licence a class runs on is an implementation
| detail of the pool, and the whole point of the pool is that the person
| attending never needs to know — least of all when it changes underneath them
| on re-allocation.
*/

/** How often an open door is re-checked. */
const JOIN_POLL_MS = 15000

/** How often the list itself is re-read, so a door opens without a refresh. */
const LIST_POLL_MS = 60000

export default function LearnerMeetingsPage() {
  const [meetings, setMeetings] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  const load = useCallback(async () => {
    try {
      setMeetings(await ZoomPocService.listMyMeetings())
      setError(null)
    } catch (e) {
      setError(e.message)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    load()

    /*
    | The gate opens on a clock, not on an event. Without this the learner sits
    | on a page whose Join button will never go live until they refresh — which
    | is the one thing you cannot ask somebody to do at the moment a class
    | starts.
    */
    const timer = setInterval(load, LIST_POLL_MS)

    return () => clearInterval(timer)
  }, [load])

  if (loading) {
    return <Group justify="center" py="xl"><Loader size="sm" /></Group>
  }

  if (error) {
    return <Text c="red" size="sm">{error}</Text>
  }

  return (
    <Stack gap="lg">
      <div>
        <Text fw={700} size="xl">My classes</Text>
        <Text size="sm" c="dimmed">
          Join opens shortly before a class starts.
        </Text>
      </div>

      {meetings.length === 0 && (
        <Card withBorder radius="md" padding="xl">
          <Stack align="center" gap="xs">
            <IconCalendarOff size={28} color="var(--mantine-color-gray-5)" />
            <Text size="sm" c="dimmed">You have no classes scheduled.</Text>
          </Stack>
        </Card>
      )}

      {meetings.map((m) => <ClassCard key={m.id} meeting={m} />)}
    </Stack>
  )
}

function ClassCard({ meeting }) {
  return (
    <Card withBorder radius="md" padding="lg">
      <Group justify="space-between" align="flex-start" wrap="nowrap">
        <div style={{ minWidth: 0 }}>
          <Group gap="xs" mb={4}>
            <Text fw={600}>{meeting.title}</Text>
            {meeting.join_state === 'joinable' && (
              <Badge color="green" variant="light" size="sm">Open now</Badge>
            )}
          </Group>

          <Text size="sm" c="dimmed">
            {formatWhen(meeting.start_at)} · {formatDuration(meeting.duration_minutes)}
          </Text>

          <Text size="sm" c="dimmed">
            {meeting.instructor_name}
            {meeting.course ? ` · ${meeting.course}` : ''}
          </Text>
        </div>

        <JoinButton meeting={meeting} />
      </Group>
    </Card>
  )
}

/**
 * The door.
 *
 * ⚠️ RE-FETCHES WHILE OPEN, NEVER CACHES. Re-allocation on overrun moves a class
 * to a different pool licence, which creates a new Zoom meeting and deletes the
 * old one — so a link fetched five minutes ago can point at a meeting that no
 * longer exists. Polling replaces it within a tick, and the learner never learns
 * any of this happened.
 */
function JoinButton({ meeting }) {
  const [state, setState] = useState(meeting.join_state)
  const [joinUrl, setJoinUrl] = useState(null)
  const [reason, setReason] = useState(null)
  const timer = useRef(null)

  useEffect(() => {
    let cancelled = false

    async function refresh() {
      try {
        const data = await ZoomPocService.getJoinUrl(meeting.id)
        if (cancelled) return
        setState(data.state)
        setJoinUrl(data.join_url)
        setReason(null)
      } catch (e) {
        if (cancelled) return
        setState(e.response?.data?.state ?? 'not_yet')
        setJoinUrl(null)
        setReason(e.response?.data?.message ?? e.message)
      }
    }

    refresh()
    timer.current = setInterval(refresh, JOIN_POLL_MS)

    return () => {
      cancelled = true
      clearInterval(timer.current)
    }
  }, [meeting.id])

  if (state !== 'joinable' || !joinUrl) {
    return (
      <Tooltip label={reason ?? 'Not open yet'} withArrow multiline w={240}>
        <Button variant="default" disabled style={{ flexShrink: 0 }}>
          {state === 'finished' ? 'Finished' : 'Join'}
        </Button>
      </Tooltip>
    )
  }

  return (
    <Button
      color="green"
      component="a" href={joinUrl} target="_blank" rel="noreferrer"
      leftSection={<IconExternalLink size={15} />}
      style={{ flexShrink: 0 }}
    >
      Join
    </Button>
  )
}
