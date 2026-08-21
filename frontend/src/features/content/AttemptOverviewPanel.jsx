import {
  Accordion,
  Alert,
  Badge,
  Card,
  Center,
  Group,
  Loader,
  Progress,
  RingProgress,
  SimpleGrid,
  Stack,
  Text,
  ThemeIcon,
  Tooltip,
} from "@mantine/core";
import {
  IconAlertTriangle,
  IconCheck,
  IconCircleCheck,
  IconClock,
  IconMinus,
  IconRepeat,
  IconX,
} from "@tabler/icons-react";
import { useSessionOverview } from "../../hooks/useContentPackages";

/**
 * The attempt at the level a training officer asks about.
 *
 * Deliberately coarser than the block-by-block screen. Did they finish, where
 * did the time go, how often did they come back, and what did they put for each
 * question — in that order, because that is the order the questions get asked.
 *
 * One layout for both authoring tools. The unit differs underneath — Rise
 * bookmarks a lesson, Storyline bookmarks a slide — so the heading says which
 * rather than the screen implying they are the same thing.
 */
export default function AttemptOverviewPanel({ packageId, sessionId }) {
  const { data, isLoading, error } = useSessionOverview(packageId, sessionId);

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

  const {
    completion,
    units,
    granularity,
    outline_available: hasOutline,
    unplaced_questions: unplaced,
  } = data;
  const unitWord = granularity === "slide" ? "Slides" : "Lessons";

  return (
    <Stack gap="lg">
      <Headline completion={completion} />

      {!hasOutline && (
        <Alert variant="light" color="orange" icon={<IconAlertTriangle size={16} />}>
          The course structure could not be read from this package, so there is
          no list of {unitWord.toLowerCase()} to show. Re-uploading the package
          reads it at ingest.
        </Alert>
      )}

      {units.length > 0 && (
        <Stack gap={8}>
          <Group justify="space-between" align="flex-end">
            <Text fw={700} size="sm">{unitWord}</Text>
            <Text size="xs" c="dimmed">
              {units.filter((u) => u.visits > 0).length} of {units.length} visited
            </Text>
          </Group>

          <Accordion variant="separated" chevronPosition="left" multiple radius="md">
            {units.map((unit) => (
              <Accordion.Item key={unit.key} value={unit.key}>
                <Accordion.Control>
                  <UnitHeader unit={unit} />
                </Accordion.Control>
                <Accordion.Panel>
                  <UnitDetail unit={unit} />
                </Accordion.Panel>
              </Accordion.Item>
            ))}
          </Accordion>
        </Stack>
      )}

      {unplaced.length > 0 && (
        <Card withBorder radius="md" padding="lg">
          <Stack gap={4} mb="sm">
            <Text fw={700} size="sm">Other answered questions</Text>
            <Text size="xs" c="dimmed">
              Answered by the learner, but not tied to any part of the course
              structure — so they are listed here rather than dropped.
            </Text>
          </Stack>
          <QuestionList questions={unplaced} />
        </Card>
      )}
    </Stack>
  );
}

/* ---------------------------------------------------------------- headline */

function Headline({ completion }) {
  const percent = completion.percent ?? 0;
  const done = completion.complete;

  const verdict =
    completion.success === "passed"
      ? { label: "Passed", color: "green" }
      : completion.success === "failed"
        ? { label: "Failed", color: "red" }
        : { label: "No verdict yet", color: "gray" };

  return (
    <Card withBorder radius="md" padding="lg">
      <Group align="center" wrap="nowrap" gap="xl">
        <RingProgress
          size={130}
          thickness={12}
          roundCaps
          sections={[{ value: percent, color: done ? "green" : "blue" }]}
          label={
            <Center>
              <Stack gap={0} align="center">
                <Text fw={700} size="xl">{percent}%</Text>
                <Text size="10px" c="dimmed">
                  {done ? "complete" : "in progress"}
                </Text>
              </Stack>
            </Center>
          }
        />

        <Stack gap="xs" style={{ flex: 1 }}>
          <Group gap="xs">
            <ThemeIcon
              size="sm"
              radius="xl"
              variant="light"
              color={done ? "green" : "blue"}
            >
              {done ? <IconCircleCheck size={14} /> : <IconClock size={14} />}
            </ThemeIcon>
            <Text fw={700}>
              {done ? "Course completed" : `Not finished — ${percent}% through`}
            </Text>
            <Badge variant="light" color={verdict.color}>{verdict.label}</Badge>
            {completion.satisfied && (
              <Tooltip label="Meets the completion rule the author declared in the package" withArrow>
                <Badge variant="light" color="teal">counts as done</Badge>
              </Tooltip>
            )}
          </Group>

          <SimpleGrid cols={{ base: 2, sm: 4 }} spacing="lg">
            <Fact
              label="Score"
              value={
                completion.score_percent === null
                  ? "not reported"
                  : `${completion.score_percent}%`
              }
              sub={
                completion.required_percent === null
                  ? "no pass mark set"
                  : `pass mark ${completion.required_percent}%`
              }
            />
            <Fact
              label="Time in the course"
              value={
                completion.duration?.seconds === null
                  ? "—"
                  : `${completion.duration.source === "observed" ? "~" : ""}${clock(completion.duration.seconds)}`
              }
              sub={
                completion.duration?.source === "observed"
                  ? "observed by this LMS"
                  : "reported by the content"
              }
            />
            <Fact label="Started" value={stamp(completion.started_at)} />
            <Fact label="Last seen" value={stamp(completion.last_seen_at)} />
          </SimpleGrid>

          {completion.success_note && (
            <Text size="xs" c="dimmed">{completion.success_note}</Text>
          )}
        </Stack>
      </Group>
    </Card>
  );
}

function Fact({ label, value, sub }) {
  return (
    <Stack gap={0}>
      <Text size="xs" c="dimmed">{label}</Text>
      <Text fw={600} size="sm">{value}</Text>
      {sub && <Text size="10px" c="dimmed">{sub}</Text>}
    </Stack>
  );
}

/* ------------------------------------------------------------------- units */

function UnitHeader({ unit }) {
  const visited = unit.visits > 0;

  return (
    <Group justify="space-between" wrap="nowrap" style={{ flex: 1 }} gap="md">
      <Group gap="sm" wrap="nowrap" style={{ minWidth: 0 }}>
        <ThemeIcon
          size="sm"
          radius="xl"
          variant="light"
          color={unit.complete ? "green" : visited ? "blue" : "gray"}
        >
          {unit.complete ? <IconCheck size={13} /> : visited ? <IconClock size={13} /> : <IconMinus size={13} />}
        </ThemeIcon>

        <Stack gap={0} style={{ minWidth: 0 }}>
          <Text size="sm" fw={600} truncate>{unit.title}</Text>
          {unit.section && (
            <Text size="10px" c="dimmed" truncate>{unit.section}</Text>
          )}
        </Stack>

        {unit.kind === "quiz" && <Badge size="xs" variant="light" color="grape">quiz</Badge>}
        {unit.kind === "question" && <Badge size="xs" variant="light" color="grape">question</Badge>}
      </Group>

      <Group gap="lg" wrap="nowrap">
        {/*
          A quiz carries its own headline — what was scored and how many times
          it was sat. Retakes sit here rather than on each question, because a
          retake is the learner sitting the whole thing again.
        */}
        {unit.quiz && (
          <Group gap={6} wrap="nowrap">
            {unit.quiz.score_percent !== null && (
              <Badge
                size="sm"
                variant="light"
                color={unit.quiz.passed === false ? "red" : unit.quiz.passed ? "green" : "gray"}
              >
                {Math.round(unit.quiz.score_percent)}%
                {unit.quiz.passing_percent
                  ? ` of ${Math.round(unit.quiz.passing_percent)}%`
                  : ""}
              </Badge>
            )}
            <Badge size="sm" variant="light" color="gray">
              {unit.quiz.correct}/{unit.quiz.total} correct
            </Badge>
            {unit.quiz.retakes > 0 && (
              <Tooltip label="The learner sat the whole quiz again" withArrow>
                <Badge size="sm" variant="light" color="orange">
                  {unit.quiz.retakes}× retaken
                </Badge>
              </Tooltip>
            )}
          </Group>
        )}

        {unit.percent !== null && unit.percent !== undefined && (
          <Progress value={unit.percent} size="sm" w={70} color={unit.percent === 100 ? "green" : "blue"} />
        )}

        <Tooltip
          label={
            unit.seconds === null
              ? "No time recorded — the content never reported moving here."
              : "Wall-clock between arriving here and moving on, summed over every visit. Not attention: a tab left open still counts."
          }
          withArrow
          multiline
          w={250}
        >
          <Group gap={4} wrap="nowrap">
            <IconClock size={13} style={{ opacity: 0.5 }} />
            <Text size="xs" c="dimmed" w={52}>
              {unit.seconds === null ? "—" : clock(unit.seconds)}
            </Text>
          </Group>
        </Tooltip>

        <Tooltip label={visited ? `Entered ${unit.visits} time(s)` : "Never opened"} withArrow>
          <Group gap={4} wrap="nowrap">
            <IconRepeat size={13} style={{ opacity: 0.5 }} />
            <Text size="xs" c={visited ? "dimmed" : "orange"} w={28}>
              {unit.visits}
            </Text>
          </Group>
        </Tooltip>
      </Group>
    </Group>
  );
}

function UnitDetail({ unit }) {
  if (!unit.questions.length) {
    return (
      <Text size="xs" c="dimmed">
        {unit.visits > 0
          ? "No questions here."
          : "The learner never opened this, so there is nothing recorded."}
      </Text>
    );
  }

  return <QuestionList questions={unit.questions} />;
}

/**
 * Answered right, answered wrong, or not answered.
 *
 * The third is kept distinct from the second on purpose: a wrong answer is a
 * learner who tried, an unanswered question is one who did not, and colouring
 * them alike would hide the difference.
 */
function Verdict({ answered, correct, choiceRecorded = true }) {
  if (!answered) return <Badge size="xs" variant="light" color="gray">not answered</Badge>;
  if (correct === true) return <Badge size="xs" variant="light" color="green">correct</Badge>;
  if (correct === false) return <Badge size="xs" variant="light" color="red">wrong</Badge>;

  /*
    Answered, but the package never said what was chosen. Distinct from "not
    answered", which is a claim about the learner, and from "answered" with a
    known response.
  */
  return (
    <Tooltip
      label={
        choiceRecorded
          ? "Answered, but the content did not report whether it was right."
          : "Answered — the content records only that this was completed, not which option was picked."
      }
      withArrow
      multiline
      w={250}
    >
      <Badge size="xs" variant="light" color="blue">
        {choiceRecorded ? "answered" : "answered · choice not recorded"}
      </Badge>
    </Tooltip>
  );
}

/**
 * Questions, rendered the same wherever they live.
 *
 * A knowledge check buried in a chapter and a question in the final quiz are
 * the same thing to whoever is reading the record, so they get the same
 * treatment. What differs is how much evidence survives: a graded question
 * arrives as a statement carrying every option and the time taken, while a
 * knowledge check exists only in the resume document, which keeps the answer
 * but not the choices. The screen says which rather than showing an empty list.
 */
function QuestionList({ questions }) {
  return (
    <Accordion variant="contained" chevronPosition="left" multiple radius="sm">
      {questions.map((question, index) => (
        <Accordion.Item key={index} value={String(index)}>
          <Accordion.Control>
            <Group justify="space-between" wrap="nowrap" style={{ flex: 1 }} gap="md">
              <Group gap="sm" wrap="nowrap" style={{ minWidth: 0 }}>
                <Text size="xs" c="dimmed" w={18}>{index + 1}</Text>
                <Text size="sm" truncate>{question.title}</Text>
              </Group>
              <Group gap="sm" wrap="nowrap">
                {question.seconds !== null && question.seconds !== undefined && (
                  <Tooltip label="Time the content measured for this answer" withArrow>
                    <Text size="xs" c="dimmed">{clock(question.seconds)}</Text>
                  </Tooltip>
                )}
                {question.retry_attempts > 0 && (
                  <Badge size="xs" variant="light" color="orange">
                    {question.retry_attempts}× retried
                  </Badge>
                )}
                <Verdict
                  answered={question.answered}
                  correct={question.correct}
                  choiceRecorded={question.choice_recorded !== false}
                />
              </Group>
            </Group>
          </Accordion.Control>
          <Accordion.Panel>
            <Options question={question} />
          </Accordion.Panel>
        </Accordion.Item>
      ))}
    </Accordion>
  );
}

/**
 * Every option the question offered, marked up as asked:
 *
 *   chosen and correct    green
 *   chosen and wrong      red, with the right answer shown in green
 *   nothing chosen        the right answer shown in grey
 *
 * The distinction between the last two matters. A wrong answer is a learner who
 * tried; an unanswered question is one who did not, and colouring them the same
 * would hide the difference.
 */
function Options({ question }) {
  if (!question.options?.length) {
    return (
      <Stack gap={4}>
        <Text size="xs" c={question.answered ? undefined : "orange"}>
          {question.answered
            ? `Answered: ${question.response}`
            : "Not answered"}
        </Text>
        {question.correct === false && question.correct_response && (
          <Text size="xs" c="green">Correct answer: {question.correct_response}</Text>
        )}
        <Text size="10px" c="dimmed">
          This question type does not list its options, so only the response was recorded.
        </Text>
      </Stack>
    );
  }

  const unanswered = !question.answered;
  const unrecorded = question.answered && question.choice_recorded === false;

  return (
    <Stack gap={6}>
      {question.options.map((option, index) => {
        const state = unanswered
          ? option.correct
            ? "missed"
            : "idle"
          : option.chosen && option.correct
            ? "right"
            : option.chosen
              ? "wrong"
              : option.correct
                ? "answer"
                : "idle";

        const look = {
          right: { color: "green", border: "var(--mantine-color-green-5)", icon: <IconCheck size={13} /> },
          wrong: { color: "red", border: "var(--mantine-color-red-5)", icon: <IconX size={13} /> },
          answer: { color: "green", border: "var(--mantine-color-green-4)", icon: <IconCheck size={13} /> },
          missed: { color: "gray", border: "var(--mantine-color-gray-4)", icon: <IconCheck size={13} /> },
          idle: { color: undefined, border: "transparent", icon: null },
        }[state];

        return (
          <Group
            key={index}
            gap="sm"
            wrap="nowrap"
            p={6}
            style={{
              border: `1px solid ${look.border}`,
              borderRadius: 6,
              background:
                state === "right"
                  ? "var(--mantine-color-green-light)"
                  : state === "wrong"
                    ? "var(--mantine-color-red-light)"
                    : "transparent",
            }}
          >
            <ThemeIcon size="xs" radius="xl" variant="light" color={look.color ?? "gray"}>
              {look.icon ?? <IconMinus size={11} />}
            </ThemeIcon>

            <Text size="xs" style={{ flex: 1 }} c={state === "idle" ? "dimmed" : undefined}>
              {option.text}
            </Text>

            {state === "right" && <Badge size="xs" color="green" variant="light">their answer</Badge>}
            {state === "wrong" && <Badge size="xs" color="red" variant="light">their answer</Badge>}
            {state === "answer" && <Badge size="xs" color="green" variant="light">correct answer</Badge>}
            {state === "missed" && <Badge size="xs" color="gray" variant="light">correct answer</Badge>}
          </Group>
        );
      })}

      {unanswered && (
        <Text size="10px" c="dimmed">
          Nothing was selected for this question, so the correct answer is shown in grey.
        </Text>
      )}

      {/*
        The common case for a Rise in-page question. Its resume record is
        exactly {"c": 1} — completed — and carries no response, no selected
        index and no correctness flag, so which option was picked is genuinely
        not reported. Said plainly, because a reader will otherwise assume the
        blank means the learner did nothing.
      */}
      {/*
        Storyline sends no choice list, so what is shown is the answer given
        and the answer expected — never the options passed over. Said plainly,
        because a two-row list otherwise reads as a two-option question.
      */}
      {question.options_partial && (
        <Text size="10px" c="dimmed">
          The content reported the answer given and the answer expected, but not
          the other options — Storyline does not send them.
        </Text>
      )}

      {unrecorded && (
        <Text size="10px" c="dimmed">
          The learner completed this question, but Articulate records only that
          it was completed — not which option they chose. The correct answer is
          shown in green.
        </Text>
      )}
    </Stack>
  );
}

/* ----------------------------------------------------------------- helpers */

function clock(seconds) {
  const total = Math.max(0, Math.round(Number(seconds) || 0));
  const h = Math.floor(total / 3600);
  const m = Math.floor((total % 3600) / 60);
  const s = total % 60;
  if (h) return `${h}h ${m}m`;
  return m ? `${m}m ${s}s` : `${s}s`;
}

function stamp(value) {
  if (!value) return "—";
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? String(value)
    : date.toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" });
}
