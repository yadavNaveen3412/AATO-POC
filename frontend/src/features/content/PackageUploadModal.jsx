import { useState } from "react";
import {
  Alert,
  Button,
  Code,
  FileInput,
  Group,
  List,
  Modal,
  Stack,
  Text,
  Textarea,
} from "@mantine/core";
import {
  IconAlertTriangle,
  IconFileZip,
  IconUpload,
} from "@tabler/icons-react";
import { useUploadPackage } from "../../hooks/useContentPackages";

/**
 * Upload a published Articulate cmi5 package.
 *
 * Two things this screen exists to make unmissable:
 *
 *  - an upload is a DRAFT. It does not change what any learner sees.
 *  - the warnings the backend returns are compliance decisions, not noise, so
 *    they are shown on a second step the uploader has to acknowledge rather
 *    than in a toast that scrolls away.
 */
export default function PackageUploadModal({ opened, onClose, courseId }) {
  const [file, setFile] = useState(null);
  const [changeNotes, setChangeNotes] = useState("");
  const [result, setResult] = useState(null);

  const upload = useUploadPackage(courseId);

  const reset = () => {
    setFile(null);
    setChangeNotes("");
    setResult(null);
    upload.reset();
    onClose();
  };

  const submit = () => {
    if (!file) return;

    upload.mutate(
      { file, changeNotes },
      { onSuccess: (data) => setResult(data) },
    );
  };

  // ── Step 2: what the ingest found ──────────────────────────────────────
  if (result) {
    const pkg = result.package;
    const warnings = result.warnings ?? [];

    return (
      <Modal opened={opened} onClose={reset} title="Package uploaded" size="lg">
        <Stack gap="md">
          <Alert color="green" title={`Version ${pkg.version_number} — draft`}>
            Learners still see the previously approved version. A second
            reviewer has to approve this one before it reaches anybody.
          </Alert>

          <Stack gap={6}>
            <Detail label="Launch file" value={pkg.entry_path} mono />
            <Detail label="Authoring tool" value={pkg.authoring_tool ?? "unrecognised"} />
            <Detail label="Completion rule" value={pkg.move_on ?? "not declared"} />
            <Detail
              label="Mastery score"
              value={pkg.mastery_score ?? "not declared"}
            />
            <Detail label="Course identifier" value={pkg.activity_id} mono />
          </Stack>

          {warnings.length > 0 && (
            <Alert
              color="orange"
              icon={<IconAlertTriangle size={16} />}
              title={`${warnings.length} thing${warnings.length > 1 ? "s" : ""} to decide about`}
            >
              <List size="sm" spacing="xs">
                {warnings.map((warning, i) => (
                  <List.Item key={i}>{warning}</List.Item>
                ))}
              </List>
            </Alert>
          )}

          <Group justify="flex-end">
            <Button onClick={reset}>
              {warnings.length > 0 ? "Understood" : "Done"}
            </Button>
          </Group>
        </Stack>
      </Modal>
    );
  }

  // ── Step 1: pick the file ──────────────────────────────────────────────
  return (
    <Modal opened={opened} onClose={reset} title="Upload course package" size="lg">
      <Stack gap="md">
        <Alert color="blue" variant="light">
          Publish from Articulate as <strong>cmi5</strong> — not SCORM, not Web.
          Storyline: Publish → LMS → cmi5. Rise: Export → LMS → cmi5.
        </Alert>

        <FileInput
          label="Package"
          description="The .zip produced by the Articulate publish"
          placeholder="Choose a .zip file"
          accept=".zip,application/zip"
          leftSection={<IconFileZip size={16} />}
          value={file}
          onChange={setFile}
          clearable
        />

        <Textarea
          label="Change notes"
          description="What changed since the last version. Read by whoever approves it."
          placeholder="e.g. Updated fire-extinguisher procedure after AD 2026-11"
          value={changeNotes}
          onChange={(e) => setChangeNotes(e.currentTarget.value)}
          autosize
          minRows={2}
        />

        {upload.isError && (
          <Alert color="red" title="Rejected">
            {upload.error?.message}
          </Alert>
        )}

        <Group justify="flex-end">
          <Button variant="default" onClick={reset}>
            Cancel
          </Button>
          <Button
            leftSection={<IconUpload size={14} />}
            onClick={submit}
            disabled={!file}
            loading={upload.isPending}
          >
            Upload as draft
          </Button>
        </Group>
      </Stack>
    </Modal>
  );
}

function Detail({ label, value, mono = false }) {
  return (
    <Group gap="xs" wrap="nowrap" align="flex-start">
      <Text size="sm" c="dimmed" style={{ minWidth: 150 }}>
        {label}
      </Text>
      {mono ? (
        <Code style={{ wordBreak: "break-all" }}>{String(value)}</Code>
      ) : (
        <Text size="sm">{String(value)}</Text>
      )}
    </Group>
  );
}
