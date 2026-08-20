import { ActionIcon, Badge, Group, Text, Tooltip } from "@mantine/core";
import { IconExternalLink, IconX } from "@tabler/icons-react";

/**
 * Fullscreen player for a launched package.
 *
 * The iframe is intentionally plain: everything the content reports goes over
 * HTTP to the cmi5 endpoints, not through the frame. That is what lets the
 * package be served from a separate origin — a SCORM package would have to
 * reach window.parent.API and could not be isolated this way.
 *
 * The `sandbox` attribute blocks top-level navigation and popups while still
 * letting the content run scripts and reach the LRS.
 *
 * Be clear about what it does NOT do: `allow-scripts` together with
 * `allow-same-origin` is not a boundary when the content is served from the
 * app's own origin, which is the POC default. It only becomes real protection
 * once CMI5_CONTENT_BASE_URL points at a separate host — then "same origin"
 * means the content's own host, not ours. The iframe is not the isolation
 * mechanism; the separate origin is.
 */
export default function PackagePlayer({ launch, packageTitle, onClose }) {
  if (!launch) return null;

  return (
    <div
      style={{
        position: "fixed",
        inset: 0,
        zIndex: 10000,
        background: "#0f172a",
        display: "flex",
        flexDirection: "column",
      }}
    >
      <Group
        justify="space-between"
        px="md"
        py={8}
        style={{ borderBottom: "1px solid #1e293b", flexShrink: 0 }}
      >
        <Group gap="sm">
          <Text size="sm" c="white" fw={600}>
            {packageTitle}
          </Text>
          <Tooltip label="The attempt this launch is recording against" withArrow>
            <Badge variant="light" color="blue" size="sm">
              session {launch.session_id.slice(0, 8)}
            </Badge>
          </Tooltip>
        </Group>

        <Group gap={4}>
          <Tooltip label="Open in a new tab" withArrow>
            <ActionIcon
              variant="subtle"
              color="gray"
              onClick={() => window.open(launch.launch_url, "_blank", "noopener")}
            >
              <IconExternalLink size={18} />
            </ActionIcon>
          </Tooltip>
          <Tooltip label="Close" withArrow>
            <ActionIcon variant="subtle" color="gray" onClick={onClose}>
              <IconX size={18} />
            </ActionIcon>
          </Tooltip>
        </Group>
      </Group>

      <iframe
        src={launch.launch_url}
        title={packageTitle}
        style={{ flex: 1, width: "100%", border: 0, background: "#fff" }}
        allow="fullscreen; autoplay"
        sandbox="allow-scripts allow-same-origin allow-forms allow-presentation"
      />
    </div>
  );
}
