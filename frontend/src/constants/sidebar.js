import { ROUTES } from "./routes";
import { PERMISSIONS } from "./permissions";

/**
 * Sidebar navigation definition.
 *
 * Each item can have:
 *   - label         Display text
 *   - path          React Router path
 *   - icon          Lucide icon name (string — resolved in Sidebar component)
 *   - requiredPerms Array of permissions (user needs ALL of them) — omit for admin-only
 *   - adminOnly     If true, only visible to admin users (checked via isAdmin flag)
 *   - section       Optional section heading to render above this item
 *   - workflowAccess If true, visible when user has any workflow-related access
 *
 * The SidebarPermissionFilter component reads this config and filters
 * items based on the current user's permissions at render time.
 */

export const SIDEBAR_ITEMS = [
  // ── Administration ────────────────────────────────────────────────────
  {
    id: "roles",
    label: "Roles & Permissions",
    path: ROUTES.ROLES,
    icon: "ShieldCheck",
    section: "Administration",
    adminOnly: true,
  },
  {
    id: "permission-matrix",
    label: "Permission Matrix",
    path: ROUTES.PERMISSION_MATRIX,
    icon: "LayoutGrid",
    adminOnly: true,
  },
  {
    id: "users",
    label: "Users",
    path: ROUTES.USERS,
    icon: "Users",
    adminOnly: true,
  },

  // ── Content ────────────────────────────────────────────────────────────
  {
    id: "courses",
    label: "Courses",
    path: ROUTES.COURSES,
    icon: "BookOpen",
    section: "Content",
    requiredPerms: [PERMISSIONS.COURSES_VIEW],
  },
  {
    id: "content",
    label: "Course Content",
    path: ROUTES.CONTENT,
    icon: "Layers",
    requiredPerms: [PERMISSIONS.CONTENT_VIEW],
  },
  {
    id: "exams",
    label: "Exams",
    path: ROUTES.EXAMS,
    icon: "ClipboardList",
    requiredPerms: [PERMISSIONS.EXAMS_VIEW],
  },

  // ── Finance ────────────────────────────────────────────────────────────
  {
    id: "finance",
    label: "Finance",
    path: ROUTES.FINANCE,
    icon: "DollarSign",
    section: "Finance",
    requiredPerms: [PERMISSIONS.FINANCE_VIEW],
  },

  // ── Workflows ──────────────────────────────────────────────────────────
  {
    id: "workflows",
    label: "Workflows",
    path: ROUTES.WORKFLOWS,
    icon: "GitBranch",
    section: "Workflows",
    workflowAccess: true,
  },
];

/**
 * Items that are always visible regardless of permissions (top of sidebar).
 */
export const SIDEBAR_TOP_ITEMS = [
  {
    id: "dashboard",
    label: "Dashboard",
    path: ROUTES.DASHBOARD,
    icon: "LayoutDashboard",
  },

  /*
   * Always visible, with no permission behind it, because the demo shows one
   * screen playing both roles — instructor and learner — and gating it would
   * turn a single-page walkthrough into two logins.
   *
   * A real module would sit under a capability like the rest.
   */
  {
    id: "zoom-poc",
    label: "Digital Classrooms",
    path: ROUTES.ZOOM_POC,
    icon: "Video",
  },
];
