import { useEffect, useState } from 'react'
import {
  Alert, Button, Group, Modal, NumberInput, Select, Stack, Text, TextInput,
} from '@mantine/core'
import { DateTimePicker } from '@mantine/dates'
import { IconAlertTriangle, IconInfoCircle } from '@tabler/icons-react'
import ZoomPocService from '../../../services/zoomPoc.service'

const BLANK = { title: '', start_at: null, duration_minutes: 30, instructor_user_id: null }

/**
 * Schedule a class and assign it to somebody.
 *
 * ── ⚠️ THE INSTRUCTOR FIELD IS REQUIRED, AND IT IS THE POINT OF THIS DIALOG
 *
 * Whoever is scheduling is usually not the person teaching — an administrator
 * books, an instructor teaches. Defaulting the assignment to the caller would
 * quietly hand the SCHEDULER the only Start button on the class, which is the
 * one thing this screen must not do.
 *
 * The dropdown lists people holding the instructor role. None of them owns a
 * Zoom licence; that is the whole argument for the pool, and it is why the
 * field says "who is teaching" rather than "which room".
 *
 * ── THE ZOOM MEETING IS CREATED WHEN THIS DIALOG IS SUBMITTED
 *
 * Not at start time. A missing scope, an inactive app or a Zoom outage
 * therefore surfaces HERE — hours or days before the class — as "this could not
 * be scheduled", rather than in front of waiting learners.
 */
export function ScheduleClassModal({ opened, onClose, onScheduled }) {
  const [form, setForm] = useState(BLANK)
  const [instructors, setInstructors] = useState([])
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)

  useEffect(() => {
    if (!opened) return

    setForm(BLANK)
    setError(null)

    ZoomPocService.listInstructors()
      .then(setInstructors)
      .catch((e) => setError(e.message))
  }, [opened])

  async function submit() {
    if (!form.title || !form.start_at || !form.instructor_user_id) {
      setError('A title, a start time and an instructor are all required.')
      return
    }

    setBusy(true)
    setError(null)

    try {
      await ZoomPocService.scheduleMeeting({
        title: form.title,
        start_at: form.start_at.toISOString(),
        duration_minutes: form.duration_minutes,
        instructor_user_id: form.instructor_user_id,
      })

      onScheduled()
      onClose()
    } catch (e) {
      /*
       * 409 is the over-booking guard refusing because every licence is taken
       * for that window — the allocator working, not a fault. Shown inline
       * rather than as a toast: it is an instruction to pick another time, and
       * a message that vanishes is the wrong shape for that.
       */
      setError(e.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal opened={opened} onClose={onClose} title="Schedule a digital classroom" size="lg">
      <Stack gap="md">
        {error && (
          <Alert color="red" icon={<IconAlertTriangle size={16} />} variant="light">
            {error}
          </Alert>
        )}

        <TextInput
          label="Class title" placeholder="Avionics Theory" required
          value={form.title}
          onChange={(e) => setForm({ ...form, title: e.currentTarget.value })}
        />

        <Select
          label="Instructor"
          description="The person who will teach it — and the only one who will be able to start it."
          placeholder={instructors.length ? 'Choose an instructor' : 'No instructors found'}
          required searchable
          data={instructors.map((i) => ({ value: i.id, label: `${i.name} — ${i.email}` }))}
          value={form.instructor_user_id}
          onChange={(v) => setForm({ ...form, instructor_user_id: v })}
        />

        <Group grow align="flex-start">
          <DateTimePicker
            label="Starts" placeholder="Pick a date and time" required
            value={form.start_at}
            onChange={(v) => setForm({ ...form, start_at: v })}
          />
          <NumberInput
            label="Duration (minutes)" min={5} max={480} required
            value={form.duration_minutes}
            onChange={(v) => setForm({ ...form, duration_minutes: Number(v) || 30 })}
          />
        </Group>

        <Alert color="yellow" variant="light" icon={<IconInfoCircle size={16} />}>
          <Text size="xs">
            The pool accounts are Basic, so Zoom cuts every meeting at <strong>40 minutes</strong>.
            Keep demo classes short — production uses licensed accounts.
          </Text>
        </Alert>

        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>Cancel</Button>
          <Button loading={busy} onClick={submit}>Schedule class</Button>
        </Group>
      </Stack>
    </Modal>
  )
}
