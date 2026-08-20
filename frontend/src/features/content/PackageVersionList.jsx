import { useEffect, useState } from "react";
import {
  ActionIcon,
  Badge,
  Button,
  Group,
  NumberInput,
  Stack,
  Switch,
  Paper,
  Table,
  Text,
  Tooltip,
} from "@mantine/core";
import {
  IconAlertTriangle,
  IconCheck,
  IconDeviceFloppy,
  IconInfoCircle,
  IconHistory,
  IconPlayerPlay,
} from "@tabler/icons-react";
import { PermissionGuard } from "../../components/PermissionGuard";
import { PERMISSIONS } from "../../constants/permissions";
import { useSetGrading } from "../../hooks/useContentPackages";

const STATUS_COLOR = {
  draft: "gray",
  active: "green",
  superseded: "orange",
};

const TOOL_LABEL = {
  storyline: "Storyline",
  rise: "Rise",
  other: "Unrecognised",
};

/**
 * Every version ever uploaded for a course.
 *
 * Superseded versions stay listed, and stay launchable-looking, because they
 * are the record of what earlier learners actually studied. Nothing here ever
 * deletes one.
 */
export default function PackageVersionList({
  packages,
  courseId,
  onApprove,
  onLaunch,
  onViewSessions,
  approvingId,
  launchingId,
}) {
  if (packages.length === 0) {
    return (
      <Paper withBorder p="xl" radius="md">
        <Text size="sm" c="dimmed" ta="center">
          No packages uploaded for this course yet.
        </Text>
      </Paper>
    );
  }

  return (
    <Paper withBorder radius="md" style={{ overflow: "hidden" }}>
      <Table highlightOnHover fz="sm" verticalSpacing="sm">
        <Table.Thead style={{ background: "#f8fafc" }}>
          <Table.Tr>
            <Table.Th style={{ width: 70 }}>Version</Table.Th>
            <Table.Th>Title</Table.Th>
            <Table.Th style={{ width: 130 }}>Authored in</Table.Th>
            <Table.Th style={{ width: 160 }}>Completion rule</Table.Th>
            <Table.Th style={{ width: 210 }}>Grading</Table.Th>
            <Table.Th style={{ width: 110 }}>Status</Table.Th>
            <Table.Th style={{ width: 170 }}>Uploaded</Table.Th>
            <Table.Th style={{ width: 220, textAlign: "right" }}>Actions</Table.Th>
          </Table.Tr>
        </Table.Thead>
        <Table.Tbody>
          {packages.map((pkg) => (
            <Table.Tr key={pkg.id}>
              <Table.Td>
                <Text fw={600}>v{pkg.version_number}</Text>
              </Table.Td>

              <Table.Td>{pkg.title}</Table.Td>

              <Table.Td>
                <Group gap={6} wrap="nowrap">
                  <Text size="sm">{TOOL_LABEL[pkg.authoring_tool] ?? "—"}</Text>
                  {pkg.authoring_tool === "rise" && (
                    <Tooltip
                      multiline
                      w={280}
                      withArrow
                      label="Rise keeps its editable source in Articulate's cloud. This package is the only artifact we hold and it cannot be regenerated."
                    >
                      <IconAlertTriangle size={14} color="var(--mantine-color-orange-6)" />
                    </Tooltip>
                  )}
                </Group>
              </Table.Td>

              <Table.Td>
                {pkg.move_on ? (
                  <Text size="sm">{pkg.move_on.replace(/_/g, " ")}</Text>
                ) : (
                  <Tooltip
                    multiline
                    w={280}
                    withArrow
                    label="The package declares no completion criterion, so completion rests on our policy rather than on the content."
                  >
                    <Text size="sm" c="orange">
                      not declared
                    </Text>
                  </Tooltip>
                )}
              </Table.Td>

              <Table.Td>
                <Grading pkg={pkg} courseId={courseId} />
              </Table.Td>

              <Table.Td>
                <Badge
                  size="sm"
                  variant={pkg.status === "active" ? "filled" : "light"}
                  color={STATUS_COLOR[pkg.status]}
                >
                  {pkg.status}
                </Badge>
              </Table.Td>

              <Table.Td>
                <Text size="xs" c="dimmed">
                  {pkg.uploader?.name ?? "—"}
                  <br />
                  {new Date(pkg.created_at).toLocaleDateString()}
                </Text>
              </Table.Td>

              <Table.Td>
                <Group gap={6} justify="flex-end" wrap="nowrap">
                  {pkg.status === "draft" && (
                    <PermissionGuard permission={PERMISSIONS.CONTENT_APPROVE}>
                      <Tooltip
                        withArrow
                        label="Approve — cannot be done by whoever uploaded it"
                      >
                        <Button
                          size="compact-sm"
                          variant="light"
                          color="green"
                          leftSection={<IconCheck size={13} />}
                          loading={approvingId === pkg.id}
                          onClick={() => onApprove(pkg)}
                        >
                          Approve
                        </Button>
                      </Tooltip>
                    </PermissionGuard>
                  )}

                  {pkg.status === "active" && (
                    <Button
                      size="compact-sm"
                      variant="light"
                      leftSection={<IconPlayerPlay size={13} />}
                      loading={launchingId === pkg.id}
                      onClick={() => onLaunch(pkg)}
                    >
                      Launch
                    </Button>
                  )}

                  <Tooltip label="Attempts" withArrow>
                    <ActionIcon
                      variant="subtle"
                      color="gray"
                      onClick={() => onViewSessions(pkg)}
                    >
                      <IconHistory size={16} />
                    </ActionIcon>
                  </Tooltip>
                </Group>
              </Table.Td>
            </Table.Tr>
          ))}
        </Table.Tbody>
      </Table>
    </Paper>
  );
}

/**
 * How this version is graded.
 *
 * Two settings, both fixed at approval. The pass mark is not a display option:
 * cmi5 sends it to the content at launch and requires the content to apply it
 * in place of whatever was set inside Articulate, so the same number decides
 * what the learner sees and what the record says.
 *
 * The second is a fallback. A package published to track pages viewed rather
 * than the quiz sends no score at all, and no pass mark can be applied to a
 * number that never arrives. Grading from the recorded answers gets a mark out
 * of such a package — at the cost of being a figure this LMS worked out rather
 * than one the assessment engine graded, which is why it is off by default and
 * labelled wherever it appears.
 */
function Grading({ pkg, courseId }) {
  const effective = pkg.required_score ?? pkg.mastery_score;
  const current = effective === null ? "" : Math.round(effective * 100);
  const [percent, setPercent] = useState(current);
  const save = useSetGrading(courseId);

  // A fresh upload replaces the row underneath this cell.
  useEffect(() => setPercent(current), [current]);

  if (pkg.status !== "draft") {
    return <GradingSummary pkg={pkg} effective={effective} />;
  }

  const dirty = String(percent) !== String(current);

  return (
    <PermissionGuard
      permission={PERMISSIONS.CONTENT_APPROVE}
      fallback={<GradingSummary pkg={pkg} effective={effective} />}
    >
      <Stack gap={6}>
        <Group gap={4} wrap="nowrap">
          <NumberInput
            size="xs"
            w={78}
            min={0}
            max={100}
            suffix="%"
            hideControls
            placeholder="none"
            value={percent}
            onChange={setPercent}
          />
          <Tooltip label="Save the pass mark" withArrow>
            <ActionIcon
              size="sm"
              variant="light"
              disabled={!dirty}
              loading={save.isPending}
              onClick={() =>
                save.mutate({
                  packageId: pkg.id,
                  required_score_percent: percent === "" ? null : Number(percent),
                })
              }
            >
              <IconDeviceFloppy size={14} />
            </ActionIcon>
          </Tooltip>
        </Group>

        <Tooltip
          multiline
          w={300}
          withArrow
          label="Only used when the content sends no score of its own. The mark is worked out from the question statements the package did send, and is labelled as derived on every record it produces. Republishing from Articulate to report the quiz is always better."
        >
          <Switch
            size="xs"
            label="Grade from answers"
            checked={pkg.score_policy === "questions"}
            onChange={(event) =>
              save.mutate({
                packageId: pkg.id,
                score_policy: event.currentTarget.checked ? "questions" : "reported",
              })
            }
          />
        </Tooltip>
      </Stack>
    </PermissionGuard>
  );
}

/** The settled version of the same thing, once the version is approved. */
function GradingSummary({ pkg, effective }) {
  return (
    <Stack gap={2}>
      {effective === null ? (
        <Tooltip
          multiline
          w={280}
          withArrow
          label="No pass mark was set, so pass or fail is whatever the content reported. The content decides the standard."
        >
          <Text size="sm" c="orange">
            no pass mark
          </Text>
        </Tooltip>
      ) : (
        <Group gap={6} wrap="nowrap">
          <Text size="sm">≥{Math.round(effective * 100)}%</Text>
          {pkg.required_score !== null && pkg.mastery_score === null && (
            <Badge size="xs" variant="light">
              ours
            </Badge>
          )}
        </Group>
      )}

      {pkg.score_policy === "questions" && (
        <Group gap={4} wrap="nowrap">
          <IconInfoCircle size={11} color="var(--mantine-color-blue-6)" />
          <Text size="xs" c="dimmed">
            graded from answers
          </Text>
        </Group>
      )}
    </Stack>
  );
}
