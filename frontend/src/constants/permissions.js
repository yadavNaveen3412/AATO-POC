/**
 * All permission components and their available capabilities.
 * Format: component.capability
 * This drives the permission matrix and role builder UI dynamically.
 */

export const PERMISSION_COMPONENTS = {
  courses: {
    label: "Courses",
    capabilities: ["view", "create", "edit", "delete"],
  },
  content: {
    // upload and approve are separate authorities: uploading a version changes
    // nothing a learner sees, approving one is what puts it in front of them.
    label: "Course Content",
    capabilities: ["view", "upload", "approve"],
  },
  exams: {
    label: "Exams",
    capabilities: ["view", "review"],
  },
  finance: {
    label: "Finance",
    capabilities: ["view", "export"],
  },
  certificates: {
    label: "Certificates",
    capabilities: ["sign"],
  },
  users: {
    label: "Users",
    capabilities: ["view", "create", "edit", "delete"],
  },
  roles: {
    label: "Roles & Permissions",
    capabilities: ["view", "create", "edit", "delete"],
  },
  workflows: {
    label: "Workflows",
    capabilities: ["view", "manage"],
  },
};

/**
 * Flat permission keys for quick lookups.
 * e.g. PERMISSIONS.COURSES_VIEW === 'courses.view'
 */
export const PERMISSIONS = {
  // Courses
  COURSES_VIEW: "courses.view",
  COURSES_CREATE: "courses.create",
  COURSES_EDIT: "courses.edit",
  COURSES_DELETE: "courses.delete",

  // Course Content
  CONTENT_VIEW: "content.view",
  CONTENT_UPLOAD: "content.upload",
  CONTENT_APPROVE: "content.approve",

  // Exams
  EXAMS_VIEW: "exams.view",
  EXAMS_REVIEW: "exams.review",

  // Finance
  FINANCE_VIEW: "finance.view",
  FINANCE_EXPORT: "finance.export",

  // Certificates
  CERTIFICATES_SIGN: "certificates.sign",

  // Users
  USERS_VIEW: "users.view",
  USERS_CREATE: "users.create",
  USERS_EDIT: "users.edit",
  USERS_DELETE: "users.delete",

  // Roles
  ROLES_VIEW: "roles.view",
  ROLES_CREATE: "roles.create",
  ROLES_EDIT: "roles.edit",
  ROLES_DELETE: "roles.delete",

  // Workflows
  WORKFLOWS_VIEW: "workflows.view",
  WORKFLOWS_MANAGE: "workflows.manage",
};

/**
 * Override types for user-level permission overrides.
 */
export const OVERRIDE_TYPES = {
  GRANT: "grant",
  REVOKE: "revoke",
};

/**
 * All capabilities that can appear as columns in the permission matrix.
 */
export const ALL_CAPABILITIES = [
  "view",
  "create",
  "edit",
  "delete",
  "review",
  "export",
  "sign",
  "manage",
  "upload",
  "approve",
];
