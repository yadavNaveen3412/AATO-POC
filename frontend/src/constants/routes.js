/**
 * Centralized route path constants.
 * Import and use these everywhere — never hardcode path strings.
 */

export const ROUTES = {
  LOGIN: "/login",

  DASHBOARD: "/",

  ROLES: "/roles",

  PERMISSION_MATRIX: "/permission-matrix",

  USERS: "/users",

  COURSES: "/courses",

  CONTENT: "/content",

  EXAMS: "/exams",

  FINANCE: "/finance",

  WORKFLOWS: "/workflows",

  ZOOM_POC: "/zoom-poc",

  /*
   * The learner portal — a separate shell, not a page inside the staff one.
   * Nothing under /learner is reachable from the staff sidebar, and nothing
   * under the staff shell is mounted inside it.
   */
  LEARNER_MEETINGS: "/learner",
};
