import {
  Alert,
  Badge,
  Card,
  Center,
  Group,
  Loader,
  Progress,
  SimpleGrid,
  Stack,
  Table,
  Tabs,
  Text,
  Timeline,
  Tooltip,
} from "@mantine/core";
import {
  IconAlertTriangle,
  IconCheck,
  IconInfoCircle,
  IconX,
} from "@tabler/icons-react";
import { useSessionReport } from "../../hooks/useContentPackages";
import AttemptOverviewPanel from "./AttemptOverviewPanel";
import EngagementPanel from "./EngagementPanel";
import RawFeed from "./RawFeed";

/**
 * One attempt, in full.
 *
 * Everything shown is derived on the server from the statements the content
 * sent. Where the record disagrees with what the content claimed, both are
 * shown and the reason is named — an auditor's first question about a pass is
 * how it was arrived at, and "the content said so" is only an answer if it is
 * written down as one.
 */
export default function SessionReport({ packageId, sessionId }) {
  const { data, isLoading, error } = useSessionReport(packageId, sessionId);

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
        Could not load this attempt.
      </Alert>
    );
  }

  const { result, timing, questions, progress, timeline, evidence } = data;

  return (
    <Tabs defaultValue="summary">
      <Tabs.List mb="md">
        <Tabs.Tab value="summary">Summary</Tabs.Tab>
        {/*
          The attempt at reading level, and the same for both authoring tools:
          finished or not, where the time went, how often they came back, and
          what they put for each question.
        */}
        <Tabs.Tab value="overview">Progress &amp; answers</Tabs.Tab>
        {/*
          Kept a click away rather than hidden. What the attempt amounts to is
          the answer most of the time; what the package actually sent is the
          answer when the first one looks wrong.
        */}
        {/*
          Block by block. Its own tab rather than part of the summary because
          it is long — a hundred and twenty rows for a course this size — and
          because it answers a different question: not what the attempt amounts
          to, but what the learner actually touched.
        */}
        <Tabs.Tab value="engagement">Block by block</Tabs.Tab>
        <Tabs.Tab value="raw">Everything the package sent</Tabs.Tab>
      </Tabs.List>

      <Tabs.Panel value="overview">
        <AttemptOverviewPanel packageId={packageId} sessionId={sessionId} />
      </Tabs.Panel>

      <Tabs.Panel value="engagement">
        <EngagementPanel packageId={packageId} sessionId={sessionId} />
      </Tabs.Panel>

      <Tabs.Panel value="raw">
        <RawFeed packageId={packageId} sessionId={sessionId} />
      </Tabs.Panel>

      <Tabs.Panel value="summary">
        <Stack gap="lg">
          <Verdict result={result} pkg={data.package} />

          <SimpleGrid cols={{ base: 2, sm: 4 }} spacing="sm">
            <Stat label="Started" value={dateTime(timing.launched_at)} />
            <Stat
              label="Finished"
              value={
                timing.terminated_at
                  ? dateTime(timing.terminated_at)
                  : `still open · last seen ${dateTime(timing.last_activity_at)}`
              }
            />
            {/*
              cmi5 puts a duration on completed, passed, failed and terminated
              and on nothing else, so an attempt the learner walked away from
              reports none. "0s" would read as "sat there for no time" next to
              a Position section saying they are a third of the way through, so
              the absence is named instead.
            */}
            <Stat
              label="Reported by content"
              value={
                timing.reported_seconds > 0
                  ? duration(timing.reported_seconds)
                  : "not reported"
              }
              hint={
                timing.reported_seconds > 0
                  ? "The authoring tool's own timer. It keeps counting while the learner switches tabs, so it is elapsed time, not attention."
                  : "The content only reports a duration when it completes or terminates. This attempt did neither — the learner left it open or closed the tab — so there is no figure of its own to show."
              }
            />
            <Stat
              label="Time in the course"
              value={duration(timing.elapsed_seconds)}
              hint="Launch to the last sign of life from the content — any call it made, not only the statements it sent. Measured from timestamps this LMS wrote, and a lower bound: the learner may have sat longer without the package saying so."
            />
          </SimpleGrid>

          <Position progress={progress} pkg={data.package} />

          <Questions questions={questions} />

          <div>
            <SectionTitle>What the content reported</SectionTitle>
            <Text size="xs" c="dimmed" mb="sm">
              {evidence.statement_count} statements, kept verbatim. Every figure
              above is derived from these and can be re-derived from them.
            </Text>

            <Timeline active={timeline.length} bulletSize={14} lineWidth={2}>
              {timeline.map((entry) => (
                <Timeline.Item
                  key={entry.id}
                  title={<Text size="sm" fw={600}>{entry.verb}</Text>}
                >
                  {entry.detail && (
                    <Text size="xs" c="dimmed">
                      {entry.detail}
                    </Text>
                  )}
                  <Text size="xs" c="dimmed">
                    {dateTime(entry.at)}
                  </Text>
                </Timeline.Item>
              ))}
              </Timeline>
              </div>
        </Stack>
      </Tabs.Panel>
    </Tabs>
  );
}

/** The verdict, and how it was reached. */
function Verdict({ result, pkg }) {
  const disputed = result.success_source === "lms" && result.au_success !== "unknown"
    && result.au_success !== result.success;

  return (
    <Card withBorder radius="md" padding="md">
      <Group justify="space-between" align="flex-start" wrap="nowrap">
        <Group gap="lg">
          <Field label="Completion">
            <Badge
              variant="light"
              color={result.completion === "completed" ? "green" : "gray"}
            >
              {result.completion}
            </Badge>
          </Field>

          <Field label="Result">
            <Badge color={SUCCESS_COLOR[result.success] ?? "gray"}>
              {result.success}
            </Badge>
          </Field>

          <Field label="Score">
            <Group gap={6} wrap="nowrap">
              <Text size="sm" fw={600}>
                {result.score_scaled === null
                  ? "not reported"
                  : `${Math.round(result.score_scaled * 100)}%`}
                {result.score_raw !== null && result.score_max !== null && (
                  <Text span size="xs" c="dimmed">
                    {" "}
                    ({result.score_raw} of {result.score_max})
                  </Text>
                )}
              </Text>
              {result.score_source === "derived" && (
                <Tooltip
                  multiline
                  w={300}
                  withArrow
                  label="The content sent no score, so this was worked out from the question statements it did send. It is this LMS's arithmetic, not the assessment engine's grading — it can differ over partial credit, retry rules and questions never reached."
                >
                  <Badge size="xs" variant="outline" color="blue">
                    derived
                  </Badge>
                </Tooltip>
              )}
            </Group>
          </Field>

          <Field label="Pass mark">
            <Text size="sm" fw={600}>
              {pkg?.effective_mastery_score == null
                ? "none set"
                : `${Math.round(pkg.effective_mastery_score * 100)}%`}
            </Text>
          </Field>

          <Field label={`moveOn · ${pkg?.move_on?.replace(/_/g, " ") ?? "—"}`}>
            <Badge variant={result.satisfied ? "filled" : "outline"} color={result.satisfied ? "green" : "gray"}>
              {result.satisfied ? "satisfied" : "not satisfied"}
            </Badge>
          </Field>
        </Group>
      </Group>

      {result.success_note && (
        <Alert
          mt="md"
          variant="light"
          color={disputed ? "orange" : "gray"}
          icon={disputed ? <IconAlertTriangle size={16} /> : <IconInfoCircle size={16} />}
        >
          <Text size="sm">{result.success_note}</Text>
          {disputed && (
            <Text size="xs" c="dimmed" mt={4}>
              The content reported <strong>{result.au_success}</strong>. That claim is
              kept on the record; the pass mark decides what the record says.
            </Text>
          )}
        </Alert>
      )}
    </Card>
  );
}

/** Where the learner got to. */
function Position({ progress, pkg }) {
  const unread = progress.source !== "read";

  /*
    The resume decoder understands Articulate Rise's format and only that one:
    the LZW envelope it reads is built by Rise's own lms-interface.js, not by
    the Rustici driver underneath it. Storyline writes something else into the
    same state document.

    So for a non-Rise package "could not be read" would be a false accusation —
    it reads as corruption when the truth is that we do not decode that format.
    Saying which it is costs a sentence and stops someone hunting a bug that
    is not there.
  */
  /*
    Storyline is decoded now — by its own decoder, since its resume format
    shares nothing with Rise's. So "we do not read this format" is only true
    for a third tool, and claiming it for Storyline would send someone hunting
    a limitation that no longer exists.
  */
  const foreignFormat =
    progress.source === "unreadable" &&
    pkg?.authoring_tool !== "rise" &&
    pkg?.authoring_tool !== "storyline";

  return (
    <div>
      <SectionTitle>Position</SectionTitle>

      {unread && (
        <Alert
          variant="light"
          color={progress.source === "unreadable" ? "orange" : "gray"}
          icon={<IconInfoCircle size={16} />}
          mb="sm"
        >
          {progress.source !== "unreadable"
            ? "The content has not saved any resume state for this attempt, so how far the learner got is unknown."
            : foreignFormat
              ? `The content saved ${progress.bytes} bytes of resume state in a format this LMS does not decode${pkg?.authoring_tool ? ` — this one was published from ${pkg.authoring_tool}` : ""}. Articulate Rise and Storyline are both read; anything else is not. The rest of this page is unaffected, since it comes from the statements rather than from this document.`
              : `The content saved ${progress.bytes} bytes of resume state that could not be read, so how far the learner got is unknown. It is not a record of a learner who did nothing.`}
        </Alert>
      )}

      <Group justify="space-between" mb={6}>
        <Text size="sm">
          {progress.current?.title ? (
            <>
              Currently on <strong>{progress.current.title}</strong>
            </>
          ) : (
            "Position not reported"
          )}
        </Text>
        {progress.percent !== null && (
          <Text size="sm" fw={600}>
            {progress.percent}% of the course
          </Text>
        )}
      </Group>

      {progress.percent !== null && (
        <Progress value={progress.percent} size="sm" radius="xl" mb="sm" />
      )}

      {progress.lessons.length > 0 && (
        <Table fz="sm" verticalSpacing={6}>
          <Table.Tbody>
            {progress.lessons.map((lesson, index) => (
              <Table.Tr key={lesson.id ?? index}>
                <Table.Td style={{ width: 28 }}>
                  <Text size="xs" c="dimmed">
                    {index + 1}
                  </Text>
                </Table.Td>
                <Table.Td>
                  <Text size="sm" fw={lesson.current ? 600 : 400}>
                    {lesson.title ?? lesson.id}
                    {lesson.current && (
                      <Badge size="xs" ml={8} variant="light">
                        here
                      </Badge>
                    )}
                  </Text>
                  <LessonDetail lesson={lesson} />
                </Table.Td>
                <Table.Td style={{ width: 150 }}>
                  <LessonStatus lesson={lesson} />
                </Table.Td>
              </Table.Tr>
            ))}
          </Table.Tbody>
        </Table>
      )}
    </div>
  );
}

/**
 * What the content recorded about one lesson beyond its headline state.
 *
 * All of it comes out of the resume document, so all of it is absent for a
 * lesson the learner never opened — nothing here is shown as a zero, because a
 * zero would be a measurement and this is a silence.
 */
function LessonDetail({ lesson }) {
  const facts = [];

  if (lesson.percent_viewed !== null && lesson.percent_viewed !== lesson.percent) {
    facts.push(`${lesson.percent_viewed}% seen`);
  }

  if (lesson.blocks_viewed > 0) {
    facts.push(
      `${lesson.blocks_viewed} block${lesson.blocks_viewed === 1 ? "" : "s"} viewed`,
    );
  }

  if (lesson.video_position !== null) {
    facts.push(`video at ${clock(lesson.video_position)}`);
  }

  if (lesson.score !== null) {
    facts.push(
      lesson.passing_score !== null
        ? `scored ${Math.round(lesson.score)}% against ${Math.round(lesson.passing_score)}%`
        : `scored ${Math.round(lesson.score)}%`,
    );
  }

  if (facts.length === 0) return null;

  return (
    <Group gap={6} wrap="nowrap">
      <Text size="xs" c="dimmed">
        {facts.join(" · ")}
      </Text>
      {lesson.passed === false && (
        <Badge size="xs" color="red" variant="light">
          not passed
        </Badge>
      )}
    </Group>
  );
}

/**
 * A lesson's state, which is four things and not two.
 *
 * "not started" is a claim about the learner. It is only made when the content
 * saved resume state that we read successfully and that lesson was absent from
 * it — never as the default rendering of missing data.
 */
function LessonStatus({ lesson }) {
  if (lesson.status === "unknown") {
    return (
      <Text size="xs" c="dimmed">
        unknown
      </Text>
    );
  }

  if (lesson.status === "complete") {
    return (
      <Group gap={4} wrap="nowrap">
        <IconCheck size={13} color="var(--mantine-color-green-6)" />
        <Text size="xs" c="dimmed">
          complete
        </Text>
      </Group>
    );
  }

  if (lesson.status === "in_progress") {
    return lesson.percent !== null ? (
      <Group gap={6} wrap="nowrap">
        <Progress value={lesson.percent} size="xs" radius="xl" style={{ flex: 1 }} />
        <Text size="xs" c="dimmed">
          {lesson.percent}%
        </Text>
      </Group>
    ) : (
      <Text size="xs" c="dimmed">
        started
      </Text>
    );
  }

  return (
    <Text size="xs" c="dimmed">
      not started
    </Text>
  );
}

/** Every question, and what was answered. */
function Questions({ questions }) {
  if (questions.answered === 0) {
    return (
      <div>
        <SectionTitle>Questions</SectionTitle>
        <Text size="sm" c="dimmed">
          The content reported no question-level results for this attempt. Rise
          and Storyline both send them when the package contains a graded quiz;
          none arriving usually means the content has no graded questions.
        </Text>
      </div>
    );
  }

  return (
    <div>
      <Group justify="space-between" mb={6}>
        <SectionTitle mb={0}>Questions</SectionTitle>
        <Text size="sm" fw={600}>
          {questions.correct} of {questions.graded} correct
          {questions.graded > 0 && (
            <Text span size="sm" c="dimmed">
              {" "}· {Math.round((questions.correct / questions.graded) * 100)}%
            </Text>
          )}
          {questions.answered > questions.graded && (
            <Text span size="sm" c="dimmed">
              {" "}
              ({questions.answered - questions.graded} ungraded)
            </Text>
          )}
        </Text>
      </Group>

      <Table fz="sm" verticalSpacing={6} highlightOnHover>
        <Table.Thead>
          <Table.Tr>
            <Table.Th style={{ width: 34 }} />
            <Table.Th>Question</Table.Th>
            <Table.Th style={{ width: 200 }}>Answered</Table.Th>
            <Table.Th style={{ width: 80 }}>Time</Table.Th>
          </Table.Tr>
        </Table.Thead>
        <Table.Tbody>
          {questions.items.map((item) => (
            <Table.Tr key={item.id}>
              <Table.Td>
                {item.correct === true ? (
                  <IconCheck size={16} color="var(--mantine-color-green-6)" />
                ) : item.correct === false ? (
                  <IconX size={16} color="var(--mantine-color-red-6)" />
                ) : (
                  <Text size="xs" c="dimmed">—</Text>
                )}
              </Table.Td>
              <Table.Td>
                <Text size="sm">{item.title}</Text>
                {item.attempts > 1 && (
                  <Text size="xs" c="dimmed">
                    {item.attempts} attempts — the last one is shown
                  </Text>
                )}
              </Table.Td>
              <Table.Td>
                <Text size="sm">{item.response ?? "—"}</Text>
                {item.correct === false && item.correct_response && (
                  <Text size="xs" c="dimmed">
                    correct: {item.correct_response}
                  </Text>
                )}
              </Table.Td>
              <Table.Td>
                <Text size="sm" c="dimmed">{duration(item.seconds)}</Text>
              </Table.Td>
            </Table.Tr>
          ))}
        </Table.Tbody>
      </Table>
    </div>
  );
}

const SUCCESS_COLOR = { passed: "green", failed: "red", unknown: "gray" };

function SectionTitle({ children, mb = 8 }) {
  return (
    <Text fw={600} size="sm" mb={mb}>
      {children}
    </Text>
  );
}

function Field({ label, children }) {
  return (
    <div>
      <Text size="xs" c="dimmed" mb={4}>
        {label}
      </Text>
      {children}
    </div>
  );
}

function Stat({ label, value, hint }) {
  const body = (
    <div>
      <Text size="xs" c="dimmed">
        {label}
      </Text>
      <Text size="sm" fw={600}>
        {value}
      </Text>
    </div>
  );

  return hint ? (
    <Tooltip label={hint} multiline w={280} withArrow>
      {body}
    </Tooltip>
  ) : (
    body
  );
}

/** Seconds into a video, as a position rather than a duration. */
function clock(seconds) {
  const m = Math.floor(seconds / 60);
  const rest = Math.floor(seconds % 60);

  return `${m}:${String(rest).padStart(2, "0")}`;
}

function dateTime(value) {
  return value ? new Date(value).toLocaleString() : "—";
}

function duration(seconds) {
  if (seconds === null || seconds === undefined) return "—";
  if (seconds === 0) return "0s";

  const h = Math.floor(seconds / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const s = seconds % 60;

  return h > 0 ? `${h}h ${m}m` : m > 0 ? `${m}m ${s}s` : `${s}s`;
}
