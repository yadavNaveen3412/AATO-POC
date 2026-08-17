import {
  Grid,
  Paper,
  Text,
  Group,
  Stack,
  Badge,
  ThemeIcon,
  Button,
  Alert,
} from "@mantine/core";
import {
  ShieldCheck,
  Users,
  GitBranch,
  Key,
  AlertCircle,
} from "lucide-react";
import { useState, useEffect } from "react";
import { useNavigate, useLocation } from "react-router-dom";
import { useAuth } from "../../hooks/useAuth";
import { usePermission } from "../../hooks/usePermission";
import { useRoles } from "../../hooks/useRoles";
import { useUsers } from "../../hooks/useUsers";
import { getRoleBadgeColor } from "../../utils/role.utils";
import SlackService from "../../services/slack.service";

// Slack brand SVG icon
function SlackIcon({ size = 18 }) {
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 24 24"
      fill="none"
      xmlns="http://www.w3.org/2000/svg"
    >
      <path
        d="M5.042 15.165a2.528 2.528 0 0 1-2.52 2.523A2.528 2.528 0 0 1 0 15.165a2.527 2.527 0 0 1 2.522-2.52h2.52v2.52zM6.313 15.165a2.527 2.527 0 0 1 2.521-2.52 2.527 2.527 0 0 1 2.521 2.52v6.313A2.528 2.528 0 0 1 8.834 24a2.528 2.528 0 0 1-2.521-2.522v-6.313zM8.834 5.042a2.528 2.528 0 0 1-2.521-2.52A2.528 2.528 0 0 1 8.834 0a2.528 2.528 0 0 1 2.521 2.522v2.52H8.834zM8.834 6.313a2.528 2.528 0 0 1 2.521 2.521 2.528 2.528 0 0 1-2.521 2.521H2.522A2.528 2.528 0 0 1 0 8.834a2.528 2.528 0 0 1 2.522-2.521h6.312zM18.956 8.834a2.528 2.528 0 0 1 2.522-2.521A2.528 2.528 0 0 1 24 8.834a2.528 2.528 0 0 1-2.522 2.521h-2.522V8.834zM17.688 8.834a2.528 2.528 0 0 1-2.523 2.521 2.527 2.527 0 0 1-2.52-2.521V2.522A2.527 2.527 0 0 1 15.165 0a2.528 2.528 0 0 1 2.523 2.522v6.312zM15.165 18.956a2.528 2.528 0 0 1 2.523 2.522A2.528 2.528 0 0 1 15.165 24a2.527 2.527 0 0 1-2.52-2.522v-2.522h2.52zM15.165 17.688a2.527 2.527 0 0 1-2.52-2.523 2.526 2.526 0 0 1 2.52-2.52h6.313A2.527 2.527 0 0 1 24 15.165a2.528 2.528 0 0 1-2.522 2.523h-6.313z"
        fill="currentColor"
      />
    </svg>
  );
}

function StatCard({ icon, label, value, color = "blue" }) {
  return (
    <Paper p="lg" radius="md" withBorder>
      <Group justify="space-between" align="flex-start">
        <Stack gap={4}>
          <Text
            size="xs"
            c="dimmed"
            fw={600}
            tt="uppercase"
            style={{ letterSpacing: "0.06em" }}
          >
            {label}
          </Text>
          <Text
            size="xl"
            fw={700}
            style={{ fontSize: "1.6rem", letterSpacing: "-0.02em" }}
          >
            {value}
          </Text>
        </Stack>
        <ThemeIcon size={40} radius="md" color={color} variant="light">
          {icon}
        </ThemeIcon>
      </Group>
    </Paper>
  );
}

export default function DashboardPage() {
  const { user } = useAuth();
  const { isAdmin, permissions } = usePermission();
  const { data: roles } = useRoles();
  const { data: users } = useUsers();

  const userRoles = user?.roles ?? [];

  const navigate = useNavigate();
  const location = useLocation();

  // Slack connection state
  const [slackLoading, setSlackLoading] = useState(false);
  const [slackError, setSlackError]   = useState(null);
  const [slackSuccess, setSlackSuccess] = useState(null);
  const [slackStatus, setSlackStatus] = useState(null); // null = loading, { connected, team_name, ... }

  // On mount: check Slack connection status AND handle OAuth callback redirect params
  useEffect(() => {
    // 1. Check if Slack is already connected
    SlackService.getStatus()
      .then((status) => setSlackStatus(status))
      .catch(() => setSlackStatus({ connected: false }));

    // 2. Handle ?slack=connected or ?slack=error query params set by the backend redirect
    const params = new URLSearchParams(location.search);
    const slackParam = params.get("slack");

    if (slackParam === "connected") {
      setSlackSuccess("Slack connected successfully! You'll now receive notifications in your workspace.");
      setSlackStatus({ connected: true }); // Optimistically mark connected
    } else if (slackParam === "error") {
      const msg = params.get("message") ?? "Failed to connect Slack. Please try again.";
      setSlackError(decodeURIComponent(msg));
    }

    // Clean query params from the URL without a page reload
    if (slackParam) {
      params.delete("slack");
      params.delete("message");
      navigate(
        { pathname: location.pathname, search: params.toString() },
        { replace: true }
      );
    }
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const handleConnectSlack = async () => {
    setSlackLoading(true);
    setSlackError(null);
    try {
      const url = await SlackService.getAuthorizationUrl();
      window.location.href = url;
    } catch (err) {
      setSlackError(err.message ?? "Failed to connect to Slack. Please try again.");
      setSlackLoading(false);
    }
  };

  return (
    <div className="fade-in">
      {/* Welcome */}
      <Stack gap={2} mb="xl">
        <Text size="xl" fw={700} style={{ letterSpacing: "-0.02em" }}>
          Welcome back, {user?.name?.split(" ")[0] ?? "User"} 👋
        </Text>
        <Text size="sm" c="dimmed">
          Here's an overview of your access and the platform state.
        </Text>
      </Stack>

      {/* Stats */}
      <Grid mb="xl">
        {isAdmin && (
          <>
            <Grid.Col span={{ base: 12, sm: 6, md: 3 }}>
              <StatCard
                icon={<ShieldCheck size={18} />}
                label="Total Roles"
                value={roles?.length ?? "—"}
                color="blue"
              />
            </Grid.Col>
            <Grid.Col span={{ base: 12, sm: 6, md: 3 }}>
              <StatCard
                icon={<Users size={18} />}
                label="Total Users"
                value={users?.length ?? "—"}
                color="teal"
              />
            </Grid.Col>
          </>
        )}
        <Grid.Col span={{ base: 12, sm: 6, md: 3 }}>
          <StatCard
            icon={<Key size={18} />}
            label="Your Permissions"
            value={permissions?.length}
            color="violet"
          />
        </Grid.Col>
        <Grid.Col span={{ base: 12, sm: 6, md: 3 }}>
          <StatCard
            icon={<GitBranch size={18} />}
            label="Your Roles"
            value={userRoles?.length}
            color="orange"
          />
        </Grid.Col>
      </Grid>

      {/* Role & permissions detail */}
      <Grid>
        {/* Assigned roles */}
        <Grid.Col span={{ base: 12, md: 5 }}>
          <Paper p="lg" radius="md" withBorder h="100%">
            <Text fw={600} size="sm" mb="md">
              Your Assigned Roles
            </Text>
            {userRoles.length === 0 ? (
              <Text size="sm" c="dimmed">
                No roles assigned.
              </Text>
            ) : (
              <Group gap="xs">
                {userRoles.map((role) => (
                  <Badge
                    key={role?.id}
                    color={getRoleBadgeColor(role?.name)}
                    variant="light"
                    size="md"
                    radius="sm"
                  >
                    {role?.name}
                  </Badge>
                ))}
              </Group>
            )}
          </Paper>
        </Grid.Col>

        {/* Effective permissions */}
        <Grid.Col span={{ base: 12, md: 7 }}>
          <Paper p="lg" radius="md" withBorder>
            <Text fw={600} size="sm" mb="md">
              Your Effective Permissions
            </Text>
            {isAdmin ? (
              <Group gap="xs">
                <Badge color="blue" variant="light" size="md" radius="sm">
                  All permissions (Administrator)
                </Badge>
              </Group>
            ) : permissions.length === 0 ? (
              <Text size="sm" c="dimmed">
                No permissions assigned.
              </Text>
            ) : (
              <Group gap="xs">
                {permissions.map((perm) => (
                  <Badge
                    key={perm}
                    color="blue"
                    variant="light"
                    size="sm"
                    radius="sm"
                    style={{
                      fontFamily: "var(--mantine-font-family-monospace)",
                      fontSize: "0.7rem",
                    }}
                  >
                    {perm}
                  </Badge>
                ))}
              </Group>
            )}
          </Paper>
        </Grid.Col>
      </Grid>

      {/* Slack Integration */}
      <Paper
        p="lg"
        radius="md"
        withBorder
        mt="xl"
        style={{
          background:
            "linear-gradient(135deg, color-mix(in srgb, #4A154B 8%, transparent), color-mix(in srgb, #36C5F0 4%, transparent))",
          borderColor: "color-mix(in srgb, #4A154B 25%, transparent)",
        }}
      >
        <Group justify="space-between" align="center" wrap="wrap" gap="md">
          <Group gap="md" align="center">
            <ThemeIcon
              size={44}
              radius="md"
              style={{ background: "#4A154B" }}
              variant="filled"
            >
              <SlackIcon size={22} />
            </ThemeIcon>
            <Stack gap={2}>
              <Text fw={600} size="sm">
                Slack Integration
              </Text>
              <Text size="xs" c="dimmed">
                Connect your workspace to receive notifications and alerts directly in Slack.
              </Text>
            </Stack>
          </Group>

          <Stack gap="xs" align="flex-end">
            {/* Success banner */}
            {slackSuccess && (
              <Alert
                icon={<AlertCircle size={14} />}
                color="green"
                variant="light"
                radius="md"
                p="xs"
                style={{ fontSize: "0.75rem", maxWidth: 340 }}
                withCloseButton
                onClose={() => setSlackSuccess(null)}
              >
                {slackSuccess}
              </Alert>
            )}

            {/* Error banner */}
            {slackError && (
              <Alert
                icon={<AlertCircle size={14} />}
                color="red"
                variant="light"
                radius="md"
                p="xs"
                style={{ fontSize: "0.75rem", maxWidth: 340 }}
                withCloseButton
                onClose={() => setSlackError(null)}
              >
                {slackError}
              </Alert>
            )}

            {/* Connected badge or Connect button */}
            {slackStatus?.connected ? (
              <Group gap="xs" align="center">
                {slackStatus.team_name && (
                  <Text size="xs" c="dimmed">
                    {slackStatus.team_name}
                  </Text>
                )}
                <Badge
                  id="slack-connected-badge"
                  color="green"
                  variant="light"
                  size="lg"
                  radius="sm"
                  leftSection={<SlackIcon size={12} />}
                >
                  Connected
                </Badge>
              </Group>
            ) : (
              <Button
                id="connect-slack-btn"
                onClick={handleConnectSlack}
                loading={slackLoading || slackStatus === null}
                leftSection={<SlackIcon size={16} />}
                style={{ background: "#4A154B" }}
                radius="md"
              >
                Connect Slack
              </Button>
            )}
          </Stack>
        </Group>
      </Paper>
    </div>
  );
}
