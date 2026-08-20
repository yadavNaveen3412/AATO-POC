import {
  Accordion,
  Alert,
  Badge,
  Center,
  Group,
  Loader,
  Progress,
  SimpleGrid,
  Stack,
  Table,
  Text,
  Tooltip,
} from "@mantine/core";
import {
  IconAlertTriangle,
  IconCheck,
  IconInfoCircle,
  IconX,
} from "@tabler/icons-react";
import { useSessionEngagement } from "../../hooks/useContentPackages";

/**
 * What the learner did, block by block.
 *
 * The summary answers what the attempt amounts to. This answers what they
 * actually touched: which blocks they opened, which they never did, what they
 * did with each question along the way, how many times they went back, and
 * roughly how long each part held them.
 *
 * "Roughly" is load-bearing and is said on the screen rather than only here.
 * Articulate reports no dwell time; the durations are the gaps between one
 * report and the next, so they are a lower bound on attention and an upper
 * bound on nothing — a tab left open on a page counts every minute of lunch.
 */
export default function EngagementPanel({ packageId, sessionId }) {
  const { data, isLoading, error } = useSessionEngagement(packageId, sessionId);

  if (isLoading) {
    return (
      <Center py="xl">
        <Loader size="sm" />
      </Center>
    );
  }

  if (error || !data) {
    return (
      <Alert color="red" variant="light">
        Could not load the block-by-block record for this attempt.
      </Alert>
    );
  }

  const { totals, lessons, revisits, questions, available, timeline_available: hasTimeline } = data;

  return (
    <Stack gap="md">
      <SimpleGrid cols={{ base: 2, sm: 5 }} spacing="lg">
        <Stat
          label="Lessons started"
          value={`${totals.lessons_started} of ${totals.lessons}`}
          tone={totals.lessons_not_started ? "orange" : undefined}
          hint="The reliable coverage figure. Rise keeps a percentage for each lesson that counts every block in it, including the ones it never records individually."
        />
        <Stat
          label="Tracked blocks reached"
          value={`${totals.viewed} of ${totals.tracked}`}
          hint={
            totals.blocks
              ? `Out of ${totals.blocks} blocks in the course, only ${totals.tracked} report their own state — knowledge checks, videos, interactives. A paragraph of text is never mentioned in the resume document, so it can be neither confirmed nor denied.`
              : "Blocks that report their own state."
          }
        />
        <Stat
          label="Questions answered"
          value={totals.questions_answered}
          hint="Graded questions come from the statements the content sent; the short in-page checks come from the resume document, which is the only place they exist."
        />
        <Stat
          label="Times launched"
          value={revisits.sessions}
          hint={`This is launch ${revisits.this_session_number} of ${revisits.sessions}.`}
        />
        <Stat
          label="Separate attempts"
          value={revisits.attempts}
          hint="Sittings that began a fresh attempt rather than resuming an unfinished one."
        />
      </SimpleGrid>

      {!available && (
        <Alert variant="light" color="orange" icon={<IconAlertTriangle size={16} />}>
          The course structure could not be read from this package
          {data.authoring_tool ? ` (published from ${data.authoring_tool})` : ""}, so
          there is no total to measure against. Everything below is what the
          learner touched — it cannot say what they missed. Re-uploading the
          package reads the structure at ingest.
        </Alert>
      )}

      {/*
        Said plainly, because the obvious reading of a blank tick column is
        that the learner skipped everything — which is what this screen wrongly
        implied before. Rise does not record a paragraph or an image at all.
      */}
      {available && (
        <Alert variant="light" color="gray" icon={<IconInfoCircle size={16} />}>
          Rise records per-block state only for blocks that have any — knowledge
          checks, videos, interactives. Text and images are never mentioned in
          the resume document, so they are shown as <strong>not tracked</strong>{" "}
          rather than as not opened. How much of a lesson was actually seen is
          the percentage on the lesson itself, which counts every block.
        </Alert>
      )}

      {!hasTimeline && (
        <Alert variant="light" color="gray" icon={<IconInfoCircle size={16} />}>
          No timeline was recorded for this attempt, so the per-block durations
          are blank. The timeline is built by comparing each resume document
          against the one before it, which needs a format this LMS can decode —
          currently Articulate Rise. Attempts recorded before this was added have
          none either.
        </Alert>
      )}

      <Accordion variant="separated" chevronPosition="left" multiple>
        {lessons.map((lesson) => (
          <Accordion.Item key={lesson.index} value={String(lesson.index)}>
            <Accordion.Control>
              <LessonHeader lesson={lesson} />
            </Accordion.Control>
            <Accordion.Panel>
              <BlockTable blocks={lesson.blocks} />
            </Accordion.Panel>
          </Accordion.Item>
        ))}
      </Accordion>

      <Questions questions={questions} />
    </Stack>
  );
}

/* ------------------------------------------------------------------ pieces */

function LessonHeader({ lesson }) {
  /*
    The percentage comes from Rise, not from counting ticks. Rise computes it
    over every block in the lesson, including the ones it never stores state
    for — so it is the only figure here that reflects the whole lesson.
  */
  const percent = lesson.percent_viewed ?? lesson.percent ?? (lesson.started ? 0 : 0);

  return (
    <Stack gap={4} style={{ flex: 1 }}>
      <Group justify="space-between" wrap="nowrap">
        <Text size="sm" fw={600}>
          {lesson.title ?? `Lesson ${lesson.index + 1}`}
        </Text>
        <Group gap={6} wrap="nowrap">
          {lesson.type === "quiz" && (
            <Badge size="xs" variant="light" color="grape">quiz</Badge>
          )}
          {/*
            Rise counts a retake against the lesson, not against the question,
            so this is "how many times they sat it" and belongs at this level.
          */}
          {lesson.retry_attempts > 0 && (
            <Tooltip label={`Retaken ${lesson.retry_attempts} time(s)`} withArrow>
              <Badge size="xs" variant="light" color="orange">
                {lesson.retry_attempts}× retaken
              </Badge>
            </Tooltip>
          )}
          {lesson.score !== null && lesson.score !== undefined && (
            <Badge
              size="xs"
              variant="light"
              color={lesson.passed === false ? "red" : "green"}
            >
              {Math.round(lesson.score)}%
              {lesson.passing_score ? ` of ${Math.round(lesson.passing_score)}%` : ""}
            </Badge>
          )}
          {!lesson.started && (
            <Badge size="xs" variant="light" color="orange">not opened</Badge>
          )}
          <Tooltip
            label={`${lesson.blocks_viewed} of ${lesson.blocks_tracked} trackable blocks reached${lesson.blocks_total ? ` — ${lesson.blocks_total} blocks in total` : ""}`}
            withArrow
          >
            <Text size="xs" c="dimmed">
              {lesson.blocks_viewed}/{lesson.blocks_tracked}
            </Text>
          </Tooltip>
          {lesson.seconds !== null && (
            <Text size="xs" c="dimmed">{clock(lesson.seconds)}</Text>
          )}
        </Group>
      </Group>
      <Progress
        value={percent}
        size="sm"
        color={percent === 100 ? "green" : lesson.started ? "blue" : "gray"}
      />
    </Stack>
  );
}

function BlockTable({ blocks }) {
  if (!blocks.length) {
    return <Text size="sm" c="dimmed">Nothing is recorded for this lesson.</Text>;
  }

  return (
    <Table striped highlightOnHover fz="xs" withTableBorder>
      <Table.Thead>
        <Table.Tr>
          <Table.Th w={40}>#</Table.Th>
          <Table.Th>Block</Table.Th>
          <Table.Th w={100}>Reached</Table.Th>
          <Table.Th w={80}>Time</Table.Th>
          <Table.Th>What the learner did</Table.Th>
        </Table.Tr>
      </Table.Thead>
      <Table.Tbody>
        {blocks.map((block) => (
          <Table.Tr key={block.index}>
            <Table.Td c="dimmed">{block.index + 1}</Table.Td>
            <Table.Td>
              <Group gap={6} wrap="nowrap">
                <Text size="xs">{block.title ?? block.label ?? "—"}</Text>
                {block.is_question && (
                  <Badge size="xs" variant="light" color="grape">question</Badge>
                )}
              </Group>
              {block.title && block.label && block.title !== block.label && (
                <Text size="10px" c="dimmed">{block.label}</Text>
              )}
            </Table.Td>
            <Table.Td>
              {/*
                Three states, not two. "Not tracked" is the common one and is
                not a finding about the learner: Rise simply does not record
                whether a paragraph was read.
              */}
              {block.viewed ? (
                <IconCheck size={14} color="var(--mantine-color-green-6)" />
              ) : block.tracked ? (
                <Tooltip label="This block reports its state, and says the learner never reached it." withArrow>
                  <IconX size={14} color="var(--mantine-color-red-6)" />
                </Tooltip>
              ) : (
                <Tooltip
                  label="Rise does not record this kind of block, so whether it was read is unknown either way."
                  withArrow
                  multiline
                  w={240}
                >
                  <Text size="10px" c="dimmed">not tracked</Text>
                </Tooltip>
              )}
            </Table.Td>
            <Table.Td c="dimmed">
              {block.seconds === null ? "—" : clock(block.seconds)}
            </Table.Td>
            <Table.Td>
              <BlockDetail block={block} />
            </Table.Td>
          </Table.Tr>
        ))}
      </Table.Tbody>
    </Table>
  );
}

/**
 * The short in-page questions are the point of this column.
 *
 * They send no statements at all, so nothing else in this application can say
 * what happened to them — only the resume document knows the learner answered
 * one, what they picked and how many goes it took.
 */
function BlockDetail({ block }) {
  const bits = [];

  if (block.answered) {
    bits.push(
      <Badge
        key="c"
        size="xs"
        variant="light"
        color={block.correct === true ? "green" : block.correct === false ? "red" : "gray"}
      >
        {block.correct === true ? "correct" : block.correct === false ? "wrong" : "answered"}
      </Badge>,
    );
  }

  if (block.retry_attempts > 0) {
    bits.push(
      <Badge key="r" size="xs" variant="light" color="orange">
        {block.retry_attempts}× retried
      </Badge>,
    );
  }

  if (block.answer_seconds !== null && block.answer_seconds !== undefined) {
    bits.push(
      <Tooltip key="as" label="Time the content measured for this answer" withArrow>
        <Badge size="xs" variant="light" color="grape">
          {clock(block.answer_seconds)} to answer
        </Badge>
      </Tooltip>,
    );
  }

  if (block.video_position) {
    bits.push(
      <Tooltip key="v" label="Furthest point reached in the video" withArrow>
        <Badge size="xs" variant="light" color="blue">
          video {clock(Math.round(block.video_position))}
        </Badge>
      </Tooltip>,
    );
  }

  if (!bits.length && !block.response) {
    return <Text size="xs" c="dimmed">—</Text>;
  }

  return (
    <Stack gap={2}>
      <Group gap={4}>{bits}</Group>
      {block.response && (
        <Text size="10px" c="dimmed" lineClamp={2}>
          answered: {block.response}
        </Text>
      )}
    </Stack>
  );
}

/** The graded questions, with the content's own measured time per answer. */
function Questions({ questions }) {
  const items = questions?.items ?? [];

  if (!items.length) {
    return (
      <Alert variant="light" color="gray" icon={<IconInfoCircle size={16} />}>
        No graded questions were reported for this attempt.
      </Alert>
    );
  }

  return (
    <Stack gap={6}>
      <Text fw={600} size="sm">Graded questions</Text>
      <Text size="xs" c="dimmed">
        The only durations here that are not inferred — cmi5 puts the time taken
        to answer on the statement itself, so this is the assessment engine's own
        figure rather than a gap between two reports.
      </Text>
      <Table striped highlightOnHover fz="xs" withTableBorder>
        <Table.Thead>
          <Table.Tr>
            <Table.Th w={40}>#</Table.Th>
            <Table.Th>Question</Table.Th>
            <Table.Th>Their answer</Table.Th>
            <Table.Th w={70}>Result</Table.Th>
            <Table.Th w={70}>Tries</Table.Th>
            <Table.Th w={70}>Time</Table.Th>
          </Table.Tr>
        </Table.Thead>
        <Table.Tbody>
          {items.map((item, index) => (
            <Table.Tr key={item.id ?? index}>
              <Table.Td c="dimmed">{item.number ?? index + 1}</Table.Td>
              <Table.Td>
                <Text size="xs">{item.title ?? item.id ?? `Question ${index + 1}`}</Text>
                {item.correct === false && item.correct_response && (
                  <Text size="10px" c="dimmed">correct answer: {item.correct_response}</Text>
                )}
              </Table.Td>
              <Table.Td c="dimmed">{item.response ?? "—"}</Table.Td>
              <Table.Td>
                {item.correct === true ? (
                  <Badge size="xs" color="green" variant="light">correct</Badge>
                ) : item.correct === false ? (
                  <Badge size="xs" color="red" variant="light">wrong</Badge>
                ) : (
                  <Badge size="xs" color="gray" variant="light">ungraded</Badge>
                )}
              </Table.Td>
              <Table.Td>
                {/*
                  How many times this one question was answered. A retaken quiz
                  sends every question again, so this is the per-question view
                  of the retake count shown against the lesson above.
                */}
                {item.attempts > 1 ? (
                  <Badge size="xs" color="orange" variant="light">{item.attempts}×</Badge>
                ) : (
                  <Text size="xs" c="dimmed">1</Text>
                )}
              </Table.Td>
              <Table.Td c="dimmed">
                {item.seconds === null || item.seconds === undefined ? "—" : clock(item.seconds)}
              </Table.Td>
            </Table.Tr>
          ))}
        </Table.Tbody>
      </Table>
    </Stack>
  );
}

function Stat({ label, value, tone, hint }) {
  const body = (
    <Stack gap={0}>
      <Text size="xs" c="dimmed">{label}</Text>
      <Text fw={700} size="lg" c={tone}>{value}</Text>
    </Stack>
  );

  return hint ? (
    <Tooltip label={hint} withArrow multiline w={250}>{body}</Tooltip>
  ) : (
    body
  );
}

function clock(seconds) {
  const total = Math.max(0, Math.round(Number(seconds) || 0));
  const m = Math.floor(total / 60);
  const s = total % 60;
  return m ? `${m}m ${s}s` : `${s}s`;
}
