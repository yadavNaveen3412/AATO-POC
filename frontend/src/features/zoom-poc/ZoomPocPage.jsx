import { useCallback, useEffect, useState } from 'react'
import {
  Alert, Badge, Button, Card, Group, Loader, Stack, Tabs, Text,
} from '@mantine/core'
import { useDisclosure } from '@mantine/hooks'
import { notifications } from '@mantine/notifications'
import { IconPlus, IconVideo, IconAlertTriangle } from '@tabler/icons-react'
import ZoomPocService from '../../services/zoomPoc.service'
import { MeetingsTable } from './components/MeetingsTable'
import { LiveMeetingCard } from './components/LiveMeetingCard'
import { ScheduleClassModal } from './components/ScheduleClassModal'

/*
| Digital classrooms — Upcoming, Live now, Past.
|
| ── ONE ENDPOINT, THREE FILTERS
|
| The tabs are the same register under ?scope=. Three separate lists could
| disagree with each other about where a class belongs; one list under a filter
| cannot.
|
| ── ⚠️ WHICH TAB A CLASS IS ON IS THE SERVER'S ANSWER, NEVER THIS BROWSER'S
|
| The model's scopes decide it: a class is Live because the credential was handed
| over, OR because its door has opened — within the learner gate of its start and
| not past its end. Nothing here compares a time with now() to decide placement,
| because doing so would disagree with the server the moment the two clocks
| differed, and the server's is the clock the learner's join gate uses too.
|
| ── ⚠️ THE LEARNER IS NOT HERE
|
| Every route behind this page is gated on `staff`. A learner reaches their own
| classes through their own portal at /learner, which shares no endpoint and no
| component with this screen — and which has no way to schedule anything.
*/

const TABS = [
  {
    scope: 'upcoming',
    label: 'Upcoming',
    empty: 'Nothing scheduled. Classes appear here as soon as they are created.',
  },
  {
    scope: 'live',
    label: 'Live now',
    empty: 'No class is open. A class appears here shortly before it starts.',
  },
  {
    scope: 'past',
    label: 'Past',
    empty: 'No classes have finished yet.',
  },
]

export default function ZoomPocPage() {
  const [scope, setScope] = useState('upcoming')
  const [items, setItems] = useState([])
  const [liveCount, setLiveCount] = useState(0)

  /* Sent by the server, never assumed — it is the same gate the learner's Join uses. */
  const [gateMinutes, setGateMinutes] = useState(10)
  const [loading, setLoading] = useState(true)
  const [startingId, setStartingId] = useState(null)
  const [popupBlocked, setPopupBlocked] = useState(false)
  const [scheduleOpen, { open: openSchedule, close: closeSchedule }] = useDisclosure(false)

  /*
   * A TICKING CLOCK, FOR THE ELAPSED COUNTER AND NOTHING ELSE. Which tab a class
   * sits on is the server's decision; this only makes "45 min elapsed" count up
   * on the Live card. One minute is the resolution that figure is printed at.
   */
  const [now, setNow] = useState(() => new Date())

  useEffect(() => {
    const tick = setInterval(() => setNow(new Date()), 60_000)

    return () => clearInterval(tick)
  }, [])

  const load = useCallback(async (which) => {
    setLoading(true)

    try {
      const data = await ZoomPocService.listMeetings(which)
      setItems(data.items)
      setLiveCount(data.live_count)
      setGateMinutes(data.gate_minutes)
    } catch (e) {
      notifications.show({ color: 'red', title: 'Could not load classes', message: e.message })
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { load(scope) }, [load, scope])

  /*
   * A door opens on a clock, not on an event. Without a poll, a class scheduled
   * for five minutes' time never moves onto Live until somebody refreshes —
   * which is the one thing you cannot ask of an instructor at the moment their
   * class is due to start.
   */
  useEffect(() => {
    const timer = setInterval(() => load(scope), 30_000)

    return () => clearInterval(timer)
  }, [load, scope])

  /**
   * The hand-off.
   *
   * ⚠️ THE TAB IS OPENED BEFORE THE REQUEST, AND THAT ORDER MATTERS. A
   * window.open() after an await is no longer attributable to the click, and
   * every popup blocker stops it. Opened first, navigated once the ticket lands.
   *
   * ⚠️ AND IT IS A NEW TAB, NOT THIS ONE. AATO stays open behind it, so a failed
   * hand-off is a tab switch rather than a renavigation — and the button below
   * stays pressable, because pressing it again is the recovery path for an
   * expired credential and for a pool account that had not finished its last
   * class.
   */
  async function start(meeting) {
    setStartingId(meeting.id)
    setPopupBlocked(false)

    const tab = window.open('', '_blank')

    try {
      const { url } = await ZoomPocService.getStartTicket(meeting.id)

      if (!tab || tab.closed) {
        setPopupBlocked(true)
        return
      }

      tab.location.href = url

      // Give the redirect a moment to stamp the class live before re-reading.
      setTimeout(() => load(scope), 2000)
    } catch (e) {
      tab?.close()

      notifications.show({
        color: 'red',
        title: 'Could not start the class',
        message: e.message,
        autoClose: 10000,
      })
    } finally {
      setStartingId(null)
    }
  }

  const active = TABS.find((t) => t.scope === scope)

  return (
    <Stack gap="lg">
      <Group justify="space-between" align="flex-start">
        <Group gap={10}>
          <IconVideo size={22} color="var(--accent-blue)" />
          <div>
            <Text fw={700} size="lg" lh={1.2}>Digital Classrooms</Text>
            <Text size="xs" c="dimmed">
              Instructors host on a shared organisational licence they do not own.
            </Text>
          </div>
        </Group>

        <Button leftSection={<IconPlus size={15} />} onClick={openSchedule}>
          Schedule a class
        </Button>
      </Group>

      {popupBlocked && (
        /*
         * Reported inline rather than as a toast: this is an instruction the
         * reader has to go and act on, and a message that vanishes is the wrong
         * shape for that.
         */
        <Alert color="yellow" variant="light" icon={<IconAlertTriangle size={16} />}
               withCloseButton onClose={() => setPopupBlocked(false)}>
          Your browser blocked the new tab. Allow pop-ups for this site, then press Start again.
        </Alert>
      )}

      <Tabs value={scope} onChange={setScope}>
        <Tabs.List>
          {TABS.map((t) => (
            <Tabs.Tab
              key={t.scope} value={t.scope}
              rightSection={
                t.scope === 'live' && liveCount > 0
                  ? <Badge size="xs" color="green" circle>{liveCount}</Badge>
                  : null
              }
            >
              {t.label}
            </Tabs.Tab>
          ))}
        </Tabs.List>
      </Tabs>

      {loading ? (
        <Group justify="center" py="xl"><Loader size="sm" /></Group>
      ) : items.length === 0 ? (
        <Card withBorder radius="md" padding="xl">
          <Text size="sm" c="dimmed" ta="center">{active.empty}</Text>
        </Card>
      ) : scope === 'live' ? (
        <Stack gap="sm">
          {items.map((m) => (
            <LiveMeetingCard
              key={m.id} meeting={m} now={now}
              onStart={start} isStarting={startingId === m.id}
            />
          ))}
        </Stack>
      ) : (
        <Card withBorder radius="md" padding={0}>
          <MeetingsTable meetings={items} variant={scope} gateMinutes={gateMinutes} />
        </Card>
      )}

      <ScheduleClassModal
        opened={scheduleOpen}
        onClose={closeSchedule}
        onScheduled={() => load(scope)}
      />
    </Stack>
  )
}
