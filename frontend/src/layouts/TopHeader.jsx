import { useLocation, useNavigate } from "react-router-dom";
import {
  Menu,
  Avatar,
  Text,
  Group,
  UnstyledButton,
  Divider,
} from "@mantine/core";
import { LogOut, User, ChevronDown } from "lucide-react";
import { useAuth } from "../hooks/useAuth";
import { ROUTES } from "../constants/routes";

// ── Map path → readable page title ────────────────────────────────────
const PAGE_TITLES = {
  [ROUTES.DASHBOARD]: "Dashboard",
  [ROUTES.ROLES]: "Roles & Permissions",
  [ROUTES.PERMISSION_MATRIX]: "Permission Matrix",
  [ROUTES.USERS]: "Users",
  [ROUTES.COURSES]: "Courses",
  [ROUTES.EXAMS]: "Exams",
  [ROUTES.FINANCE]: "Finance",
  [ROUTES.WORKFLOWS]: "Workflows",
  [ROUTES.ZOOM_POC]: "Digital Classrooms",
};

function getPageTitle(pathname) {
  return PAGE_TITLES[pathname] ?? "AuthAdmin";
}

export function TopHeader() {
  const { user, logout } = useAuth();
  const location = useLocation();
  const navigate = useNavigate();

  const pageTitle = getPageTitle(location.pathname);

  async function handleLogout() {
    await logout();
    navigate(ROUTES.LOGIN, { replace: true });
  }

  const initials = user?.name
    ? user.name
        .split(" ")
        .map((n) => n[0])
        .join("")
        .toUpperCase()
        .slice(0, 2)
    : "??";

  return (
    <header className="top-header">
      {/* Page title */}
      <div style={{ flex: 1 }}>
        <Text
          fw={600}
          size="sm"
          c="dark.7"
          style={{ letterSpacing: "-0.01em" }}
        >
          {pageTitle}
        </Text>
      </div>

      {/* Right side — user menu */}
      <Menu shadow="md" width={200} position="bottom-end" withinPortal>
        <Menu.Target>
          <UnstyledButton>
            <Group gap={8} style={{ cursor: "pointer" }}>
              <Avatar
                size={30}
                radius="xl"
                color="blue"
                style={{ fontSize: "0.7rem", fontWeight: 700 }}
              >
                {initials}
              </Avatar>
              <div style={{ lineHeight: 1.3 }}>
                <Text
                  size="xs"
                  fw={600}
                  c="dark.7"
                  className="truncate"
                  maw={120}
                >
                  {user?.name ?? "User"}
                </Text>
                <Text size="xs" c="dimmed" className="truncate" maw={120}>
                  {user?.is_admin ? "Admin" : "Staff"}
                </Text>
              </div>
              <ChevronDown size={14} color="var(--text-muted)" />
            </Group>
          </UnstyledButton>
        </Menu.Target>

        <Menu.Dropdown>
          <Menu.Label>
            <Text size="xs" c="dimmed" className="truncate">
              {user?.email}
            </Text>
          </Menu.Label>

          <Divider />

          <Menu.Item leftSection={<User size={14} />} disabled>
            My Profile
          </Menu.Item>

          <Divider />

          <Menu.Item
            leftSection={<LogOut size={14} />}
            color="red"
            onClick={handleLogout}
          >
            Sign out
          </Menu.Item>
        </Menu.Dropdown>
      </Menu>
    </header>
  );
}
