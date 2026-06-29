import {
  Grid,
  Paper,
  Text,
  Group,
  Stack,
  Badge,
  ThemeIcon,
} from "@mantine/core";
import {
  ShieldCheck,
  Users,
  BookOpen,
  ClipboardList,
  GitBranch,
  Key,
} from "lucide-react";
import { useAuth } from "../../hooks/useAuth";
import { usePermission } from "../../hooks/usePermission";
import { useRoles } from "../../hooks/useRoles";
import { useUsers } from "../../hooks/useUsers";
import { getRoleBadgeColor } from "../../utils/role.utils";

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
    </div>
  );
}
