import { useEffect, useState } from "react";
import {
  Anchor,
  Badge,
  Center,
  Drawer,
  Group,
  Loader,
  Table,
  Text,
  Tooltip,
} from "@mantine/core";
import { IconAlertTriangle, IconChevronLeft } from "@tabler/icons-react";
import { usePackageSessions } from "../../hooks/useContentPackages";
import SessionReport from "./SessionReport";

/**
 * The training record for one package version: every attempt, and then any one
 * of them in full.
 *
 * Completion and pass/fail are separate columns because cmi5 keeps them
 * separate — "finished the material but failed the assessment" is a real state,
 * and collapsing it into one badge is what makes SCORM 1.2 records hard to
 * defend. The result column additionally marks where our own finding differs
 * from what the content claimed, because that is the row somebody will be asked
 * about.
 */
export default function PackageSessionsDrawer({ pkg, onClose }) {
  const { data: sessions = [], isLoading } = usePackageSessions(pkg?.id);
  const [openSession, setOpenSession] = useState(null);

  // A different version means a different set of attempts.
  useEffect(() => setOpenSession(null), [pkg?.id]);

  const title = pkg ? `Attempts — version ${pkg.version_number}` : "";

  return (
    <Drawer
      opened={Boolean(pkg)}
      onClose={onClose}
      position="right"
      size={openSession ? "70%" : "xl"}
      title={
        openSession ? (
          <Group gap={4}>
            <Anchor size="sm" onClick={() => setOpenSession(null)}>
              <Group gap={2}>
                <IconChevronLeft size={14} />
                {title}
              </Group>
            </Anchor>
            <Text size="sm" c="dimmed">
              / {openSession.user?.name ?? "attempt"}
            </Text>
          </Group>
        ) : (
          title
        )
      }
    >
      {openSession ? (
        <SessionReport packageId={pkg.id} sessionId={openSession.id} />
      ) : isLoading ? (
        <Center py="xl">
          <Loader size="sm" />
        </Center>
      ) : sessions.length === 0 ? (
        <Text size="sm" c="dimmed">
          Nobody has launched this version yet.
        </Text>
      ) : (
        <Table striped highlightOnHover fz="sm">
          <Table.Thead>
            <Table.Tr>
              <Table.Th>Learner</Table.Th>
              <Table.Th>Started</Table.Th>
              <Table.Th>Completion</Table.Th>
              <Table.Th>Result</Table.Th>
              <Table.Th>Score</Table.Th>
              <Table.Th>Questions</Table.Th>
              <Table.Th>Duration</Table.Th>
              <Table.Th>Satisfied</Table.Th>
            </Table.Tr>
          </Table.Thead>
          <Table.Tbody>
            {sessions.map((session) => (
              <Table.Tr
                key={session.id}
                style={{ cursor: "pointer" }}
                onClick={() => setOpenSession(session)}
              >
                <Table.Td>
                  <Anchor size="sm">{session.user?.name ?? "—"}</Anchor>
                </Table.Td>

                <Table.Td>{new Date(session.launched_at).toLocaleString()}</Table.Td>

                <Table.Td>
                  <Badge
                    size="sm"
                    variant="light"
                    color={session.completion === "completed" ? "green" : "gray"}
                  >
                    {session.completion}
                  </Badge>
                </Table.Td>

                <Table.Td>
                  <Group gap={4} wrap="nowrap">
                    <Badge size="sm" color={SUCCESS_COLOR[session.success] ?? "gray"}>
                      {session.success}
                    </Badge>
                    {session.au_success !== "unknown" &&
                      session.au_success !== session.success && (
                        <Tooltip
                          multiline
                          w={280}
                          withArrow
                          label={session.success_note}
                        >
                          <IconAlertTriangle
                            size={14}
                            color="var(--mantine-color-orange-6)"
                          />
                        </Tooltip>
                      )}
                  </Group>
                </Table.Td>

                <Table.Td>
                  <Group gap={4} wrap="nowrap">
                    <Text size="sm">
                      {session.score_scaled === null
                        ? "—"
                        : `${Math.round(session.score_scaled * 100)}%`}
                    </Text>
                    {session.score_source === "derived" && (
                      <Tooltip
                        multiline
                        w={280}
                        withArrow
                        label="Worked out from the recorded answers because the content sent no score of its own."
                      >
                        <Badge size="xs" variant="outline" color="blue">
                          derived
                        </Badge>
                      </Tooltip>
                    )}
                  </Group>
                </Table.Td>

                <Table.Td>
                  {session.questions?.answered
                    ? `${session.questions.correct}/${session.questions.answered}`
                    : "—"}
                </Table.Td>

                <Table.Td>
                  <Duration duration={session.duration} />
                </Table.Td>

                <Table.Td>
                  {session.satisfied ? (
                    <Tooltip
                      label={`moveOn met at ${new Date(session.satisfied_at).toLocaleString()}`}
                      withArrow
                    >
                      <Badge size="sm" color="green">
                        yes
                      </Badge>
                    </Tooltip>
                  ) : (
                    <Badge size="sm" variant="outline" color="gray">
                      no
                    </Badge>
                  )}
                </Table.Td>
              </Table.Tr>
            ))}
          </Table.Tbody>
        </Table>
      )}
    </Drawer>
  );
}

const SUCCESS_COLOR = { passed: "green", failed: "red", unknown: "gray" };

function formatDuration(seconds) {
  if (seconds === null || seconds === undefined) return "—";
  if (seconds === 0) return "0s";

  const h = Math.floor(seconds / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const s = seconds % 60;

  return h > 0 ? `${h}h ${m}m` : m > 0 ? `${m}m ${s}s` : `${s}s`;
}

/**
 * How long the learner was in the course.
 *
 * Two different numbers wearing one label, so which one is on screen is said
 * rather than left to be assumed. cmi5 attaches a duration only to completed,
 * passed, failed and terminated — a learner who closes the tab part way
 * through sends none of them, and the content's figure is then simply absent.
 * Showing that as `0s` beside a course they are a third of the way through
 * would be the table asserting something untrue, so the LMS's own observation
 * stands in, marked with a tilde because it is a lower bound and not a
 * measurement.
 */
function Duration({ duration }) {
  if (!duration || duration.seconds === null) {
    return (
      <Tooltip
        withArrow
        multiline
        w={280}
        label="The content reported no duration and the attempt shows no activity to measure — usually a launch that was closed immediately."
      >
        <Text size="sm" c="dimmed">
          —
        </Text>
      </Tooltip>
    );
  }

  const observed = duration.source === "observed";

  return (
    <Tooltip
      withArrow
      multiline
      w={300}
      label={
        observed
          ? "Observed by this LMS: launch to the last sign of life from the content. The attempt was never completed or terminated, so the content never reported a duration of its own. A lower bound — the learner may have sat longer without the package saying so."
          : "Reported by the content's own timer. It keeps counting while the learner switches tabs, so it is elapsed time rather than attention."
      }
    >
      <Text size="sm" c={observed ? "dimmed" : undefined}>
        {observed ? "~" : ""}
        {formatDuration(duration.seconds)}
      </Text>
    </Tooltip>
  );
}
