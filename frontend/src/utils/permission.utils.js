/**
 * Permission utility functions.
 *
 * These operate on the normalized user object returned by /me:
 * {
 *   id, name, email,
 *   is_admin: boolean,
 *   permissions: string[],          // effective permissions after overrides
 *   workflow_stage_ids: number[],   // workflow stages this user can act on
 * }
 */

/**
 * Check if a user has a specific permission.
 * Admins implicitly have all permissions.
 *
 * @param {Object} user
 * @param {string} permission  e.g. 'courses.view'
 * @returns {boolean}
 */
export function hasPermission(user, permission) {
  if (!user) return false;
  if (user.is_admin) return true;
  return (
    Array.isArray(user.permissions) && user.permissions.includes(permission)
  );
}

/**
 * Check if a user has ALL of the specified permissions.
 *
 * @param {Object} user
 * @param {string[]} permissions
 * @returns {boolean}
 */
export function hasAllPermissions(user, permissions) {
  if (!user) return false;
  if (user.is_admin) return true;
  return permissions.every((p) => hasPermission(user, p));
}

/**
 * Check if a user has ANY of the specified permissions.
 *
 * @param {Object} user
 * @param {string[]} permissions
 * @returns {boolean}
 */
export function hasAnyPermission(user, permissions) {
  if (!user) return false;
  if (user.is_admin) return true;
  return permissions.some((p) => hasPermission(user, p));
}

/**
 * Check if user has workflow-related access.
 * True if the user is admin OR has any workflow stage assigned.
 *
 * @param {Object} user
 * @returns {boolean}
 */
export function hasWorkflowAccess(user) {
  if (!user) return false;
  if (user.is_admin) return true;
  return (
    hasAnyPermission(user, ["workflows.view", "workflows.manage"]) ||
    (Array.isArray(user.workflow_stage_ids) &&
      user.workflow_stage_ids.length > 0)
  );
}

/**
 * Determine if a sidebar item should be visible to the user.
 *
 * @param {Object} item    Sidebar config item
 * @param {Object} user    Current user
 * @returns {boolean}
 */
export function isSidebarItemVisible(item, user) {
  if (!user) return false;

  // Admin-only items
  if (item.adminOnly) return !!user.is_admin;

  // Workflow access check
  if (item.workflowAccess) return hasWorkflowAccess(user);

  // Permission-gated items
  if (item.requiredPerms && item.requiredPerms.length > 0) {
    return hasAllPermissions(user, item.requiredPerms);
  }

  // No guard — always visible (e.g. Dashboard)
  return true;
}

/**
 * Build a Set of all capabilities a user has for a given component.
 *
 * @param {Object} user
 * @param {string} component  e.g. 'courses'
 * @returns {Set<string>}
 */
export function getComponentCapabilities(user, component) {
  if (!user) return new Set();
  // if (user.is_admin) {
  //   // Admin gets everything — return wildcard marker
  //   return new Set(["*"]);
  // }
  const caps = new Set();
  if (Array.isArray(user.permissions)) {
    user.permissions.forEach((perm) => {
      const [comp, cap] = perm.split(".");
      if (comp === component && cap) caps.add(cap);
    });
  }
  return caps;
}

/**
 * Parse a flat permissions array into a component → capabilities map.
 * e.g. ['courses.view', 'courses.edit'] → { courses: ['view', 'edit'] }
 *
 * @param {string[]} permissions
 * @returns {Object}
 */
export function groupPermissionsByComponent(permissions) {
  const grouped = {};
  if (!Array.isArray(permissions)) return grouped;
  permissions.forEach((perm) => {
    const [comp, cap] = perm.split(".");
    if (!comp || !cap) return;
    if (!grouped[comp]) grouped[comp] = [];
    grouped[comp].push(cap);
  });
  return grouped;
}

/**
 * Flatten a component → capabilities map back to a string array.
 *
 * @param {Object} grouped   { courses: ['view', 'edit'], exams: ['view'] }
 * @returns {string[]}
 */
export function flattenPermissions(grouped) {
  const flat = [];
  Object.entries(grouped).forEach(([comp, caps]) => {
    caps.forEach((cap) => flat.push(`${comp}.${cap}`));
  });
  return flat;
}

export function getComponentListFromPermissions(permissions) {
  if (!permissions || permissions.length === 0) return [];
  const components = new Set();
  const capabilities = new Set();
  if (!Array.isArray(permissions)) return components;
  permissions.forEach((perm) => {
    const comp = perm.component;
    perm.capabilities.forEach((cap) => capabilities.add(cap));
    if (comp) components.add(comp);
  });
  return {
    components: Array.from(components),
    capabilities: Array.from(capabilities),
  };
}

export function groupPermissions(flatPerms) {
  const map = {};
  flatPerms.forEach(({ id, component, capability, label }) => {
    if (!map[component]) {
      map[component] = { component, label, capabilities: [] };
    }
    map[component].capabilities.push({
      id,
      capability,
      key: `${component}.${capability}`,
    });
  });
  return Object.values(map);
}

export function getMatrixDimensions(flatPerms) {
  const components = [...new Set(flatPerms.map((p) => p.component))];
  const capabilities = [...new Set(flatPerms.map((p) => p.capability))];
  return { components, capabilities };
}
