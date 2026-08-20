import { useState } from "react";
import {
  Accordion,
  Alert,
  Badge,
  Button,
  Center,
  Code,
  Group,
  Loader,
  ScrollArea,
  SimpleGrid,
  Stack,
  Switch,
  Tabs,
  Text,
} from "@mantine/core";
import { IconAlertTriangle, IconDownload, IconInfoCircle } from "@tabler/icons-react";
import { useSessionRaw } from "../../hooks/useContentPackages";

/**
 * Everything the package sent, unsummarised.
 *
 * The summary tab is what the attempt amounts to. This is the material it was
 * read from — including the parts nothing in this application uses, and the
 * calls it answered with a 404. A summary keeps only what it knew to look for,
 * so the way to find out what Articulate actually does is to look at the wire.
 */
export default function RawFeed({ packageId, sessionId }) {
  const { data, isLoading, error } = useSessionRaw(packageId, sessionId);
  const [onlyUnhandled, setOnlyUnhandled] = useState(false);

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
        Could not load the raw feed for this attempt.
      </Alert>
    );
  }

  const { summary, statements, states, agent_profiles: profiles, traffic } = data;
  const calls = onlyUnhandled ? traffic.filter((call) => !call.handled) : traffic;

  return (
    <Stack gap="md">
      <Group justify="space-between" align="flex-start">
        <SimpleGrid cols={{ base: 3, sm: 5 }} spacing="lg" style={{ flex: 1 }}>
          <Stat label="Statements" value={summary.statements} />
          <Stat label="State documents" value={summary.state_documents} />
          <Stat label="Preferences" value={summary.agent_profiles} />
          <Stat label="HTTP calls" value={summary.calls} />
          <Stat
            label="Received"
            value={`${(summary.bytes_received / 1024).toFixed(1)} kB`}
          />
        </SimpleGrid>

        <Button
          size="xs"
          variant="light"
          leftSection={<IconDownload size={14} />}
          onClick={() => download(data, sessionId)}
        >
          Download JSON
        </Button>
      </Group>

      {!summary.trace_enabled && (
        <Alert variant="light" color="orange" icon={<IconAlertTriangle size={16} />}>
          The HTTP trace is switched off (<Code>CMI5_TRACE=false</Code>), so calls
          that reached no endpoint were not recorded. Statements and state are
          unaffected — they are stored regardless.
        </Alert>
      )}

      {summary.unimplemented.length > 0 && (
        <Alert
          variant="light"
          color="orange"
          icon={<IconAlertTriangle size={16} />}
          title="The package asked for endpoints this LMS does not implement"
        >
          <Stack gap={2}>
            {summary.unimplemented.map((endpoint) => (
              <Code key={endpoint}>{endpoint}</Code>
            ))}
          </Stack>
          <Text size="xs" mt={6}>
            Each was answered with a 404. Whatever the content meant to do there
            did not happen.
          </Text>
        </Alert>
      )}

      <Tabs defaultValue="statements">
        <Tabs.List>
          <Tabs.Tab value="statements">Statements ({statements.length})</Tabs.Tab>
          <Tabs.Tab value="state">State ({states.length})</Tabs.Tab>
          <Tabs.Tab value="preferences">Preferences ({profiles.length})</Tabs.Tab>
          <Tabs.Tab value="http">HTTP ({traffic.length})</Tabs.Tab>
        </Tabs.List>

        <Tabs.Panel value="statements" pt="sm">
          <Text size="xs" c="dimmed" mb="xs">
            As received, byte for byte. This is the evidence every derived figure
            on the summary tab comes from.
          </Text>
          <Accordion variant="separated" chevronPosition="left">
            {statements.map((entry) => (
              <Accordion.Item key={entry.id} value={entry.id}>
                <Accordion.Control>
                  <Group gap={8} wrap="nowrap">
                    <Badge size="sm" variant="light">
                      {entry.verb}
                    </Badge>
                    <Text size="xs" c="dimmed">
                      {new Date(entry.received_at).toLocaleTimeString()}
                    </Text>
                  </Group>
                </Accordion.Control>
                <Accordion.Panel>
                  <Json value={entry.statement} />
                </Accordion.Panel>
              </Accordion.Item>
            ))}
          </Accordion>
        </Tabs.Panel>

        <Tabs.Panel value="state" pt="sm">
          <Text size="xs" c="dimmed" mb="xs">
            The AU's resume documents. <Code>LMS.LaunchData</Code> is ours —
            written before launch and read-only to the content. The rest is
            whatever Articulate chose to save, in whatever format it chose.
          </Text>
          <Accordion variant="separated" chevronPosition="left">
            {states.map((state) => (
              <Accordion.Item key={state.state_id} value={state.state_id}>
                <Accordion.Control>
                  <Group gap={8} wrap="nowrap">
                    <Text size="sm" fw={600}>
                      {state.state_id}
                    </Text>
                    <Text size="xs" c="dimmed">
                      {state.bytes} bytes · {state.content_type}
                    </Text>
                    {state.decoded && (
                      <Badge size="xs" variant="outline" color="blue">
                        decoded
                      </Badge>
                    )}
                  </Group>
                </Accordion.Control>
                <Accordion.Panel>
                  {state.decoded && (
                    <>
                      <Text size="xs" fw={600} mb={4}>
                        Decoded
                      </Text>
                      <Json value={state.decoded} />
                      <Text size="xs" fw={600} mt="sm" mb={4}>
                        As sent
                      </Text>
                    </>
                  )}
                  <Json value={state.document} raw />
                </Accordion.Panel>
              </Accordion.Item>
            ))}
          </Accordion>
        </Tabs.Panel>

        <Tabs.Panel value="preferences" pt="sm">
          <Text size="xs" c="dimmed" mb="xs">
            Learner preferences — audio, volume, playback speed, captions,
            language. cmi5 keeps these against the person rather than the course,
            so they follow the learner between packages.
          </Text>
          {profiles.length === 0 ? (
            <Text size="sm" c="dimmed">
              The content has not saved any preferences for this learner.
            </Text>
          ) : (
            <Accordion variant="separated" chevronPosition="left">
              {profiles.map((profile) => (
                <Accordion.Item key={profile.profile_id} value={profile.profile_id}>
                  <Accordion.Control>
                    <Text size="sm" fw={600}>
                      {profile.profile_id}
                    </Text>
                  </Accordion.Control>
                  <Accordion.Panel>
                    <Json value={profile.document} raw />
                  </Accordion.Panel>
                </Accordion.Item>
              ))}
            </Accordion>
          )}
        </Tabs.Panel>

        <Tabs.Panel value="http" pt="sm">
          <Group justify="space-between" mb="xs">
            <Text size="xs" c="dimmed">
              Every call the package made, headers and bodies included.
              Authorisation headers are redacted before storage.
            </Text>
            <Switch
              size="xs"
              label="Only unanswered"
              checked={onlyUnhandled}
              onChange={(event) => setOnlyUnhandled(event.currentTarget.checked)}
            />
          </Group>

          {calls.length === 0 ? (
            <Alert variant="light" color="gray" icon={<IconInfoCircle size={16} />}>
              {onlyUnhandled
                ? "Every call the package made reached an endpoint. Nothing was ignored."
                : "No calls recorded for this attempt."}
            </Alert>
          ) : (
            <Accordion variant="separated" chevronPosition="left">
              {calls.map((call) => (
                <Accordion.Item key={call.id} value={call.id}>
                  <Accordion.Control>
                    <Group gap={8} wrap="nowrap">
                      <Badge
                        size="sm"
                        variant="light"
                        color={call.handled ? statusColor(call.status) : "orange"}
                      >
                        {call.status}
                      </Badge>
                      <Text size="sm" fw={600}>
                        {call.method}
                      </Text>
                      <Text size="sm" style={{ fontFamily: "monospace" }}>
                        {call.path}
                      </Text>
                      {!call.handled && (
                        <Badge size="xs" color="orange">
                          not implemented
                        </Badge>
                      )}
                      <Text size="xs" c="dimmed">
                        {call.duration_ms} ms
                      </Text>
                    </Group>
                  </Accordion.Control>
                  <Accordion.Panel>
                    <Stack gap="xs">
                      <Section title="Query">
                        <Json value={call.query} />
                      </Section>
                      <Section title="Request headers">
                        <Json value={call.request_headers} />
                      </Section>
                      <Section title={`Request body (${call.request_bytes} bytes)`}>
                        <Json value={call.request_body} raw />
                      </Section>
                      <Section title={`Response (${call.response_bytes} bytes)`}>
                        <Json value={call.response_body} raw />
                      </Section>
                    </Stack>
                  </Accordion.Panel>
                </Accordion.Item>
              ))}
            </Accordion>
          )}
        </Tabs.Panel>
      </Tabs>
    </Stack>
  );
}

function Section({ title, children }) {
  return (
    <div>
      <Text size="xs" fw={600} mb={4}>
        {title}
      </Text>
      {children}
    </div>
  );
}

/** Pretty-print where it is JSON, show it untouched where it is not. */
function Json({ value, raw = false }) {
  const text = format(value, raw);

  if (!text) {
    return (
      <Text size="xs" c="dimmed">
        empty
      </Text>
    );
  }

  return (
    <ScrollArea.Autosize mah={340}>
      <Code block fz="xs" style={{ whiteSpace: "pre-wrap", wordBreak: "break-all" }}>
        {text}
      </Code>
    </ScrollArea.Autosize>
  );
}

function format(value, raw) {
  if (value === null || value === undefined || value === "") return "";
  if (typeof value !== "string") return JSON.stringify(value, null, 2);
  if (raw) {
    try {
      return JSON.stringify(JSON.parse(value), null, 2);
    } catch {
      // Not JSON — a bookmark string, a compressed blob. Show it as it came.
      return value;
    }
  }
  return value;
}

function statusColor(status) {
  if (status >= 500) return "red";
  if (status >= 400) return "orange";
  return "green";
}

function Stat({ label, value }) {
  return (
    <div>
      <Text size="xs" c="dimmed">
        {label}
      </Text>
      <Text size="sm" fw={600}>
        {value}
      </Text>
    </div>
  );
}

/** Hand the whole feed over as one file, for reading somewhere that is not here. */
function download(data, sessionId) {
  const blob = new Blob([JSON.stringify(data, null, 2)], {
    type: "application/json",
  });
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");

  link.href = url;
  link.download = `cmi5-attempt-${sessionId}.json`;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}
