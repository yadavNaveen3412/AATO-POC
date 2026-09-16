/**
 * Role utility functions.
 *
 * Role objects from the backend look like:
 * {
 *   id: number,
 *   name: string,
 *   is_system: boolean,
 *   permissions: string[],
 *   workflow_stage_ids: number[],
 *   combinable_role_ids: number[],
 * }
 */

/**
 * Validate whether a set of selected role IDs are mutually compatible.
 * Returns an array of conflict descriptions (empty = no conflicts).
 *
 * Logic: for each pair of selected roles, check that each role's
 * combinable_role_ids includes the other. If not → conflict.
 *
 * @param {number[]} selectedIds     Array of selected role IDs
 * @param {Object[]} allRoles        Full roles list from backend
 * @returns {{ role1: string, role2: string, message: string }[]}
 */
export function validateRoleCompatibility(selectedIds, allRoles) {
  if (!selectedIds || selectedIds.length < 2) return [];

  const roleMap = Object.fromEntries(allRoles.map((r) => [r.id, r]));
  const conflicts = [];

  for (let i = 0; i < selectedIds.length; i++) {
    for (let j = i + 1; j < selectedIds.length; j++) {
      const roleA = roleMap[selectedIds[i]];
      const roleB = roleMap[selectedIds[j]];

      if (!roleA || !roleB) continue;

      const aCanCombineWithB =
        Array.isArray(roleA.combinable_role_ids) &&
        roleA.combinable_role_ids.includes(roleB.id);

      const bCanCombineWithA =
        Array.isArray(roleB.combinable_role_ids) &&
        roleB.combinable_role_ids.includes(roleA.id);

      if (!aCanCombineWithB || !bCanCombineWithA) {
        conflicts.push({
          role1: roleA.name,
          role2: roleB.name,
          message: `"${roleA.name}" cannot be combined with "${roleB.name}"`,
        });
      }
    }
  }

  return conflicts;
}

/**
 * Check if adding a new role to an existing set causes any conflicts.
 *
 * @param {number}   newRoleId
 * @param {number[]} currentIds
 * @param {Object[]} allRoles
 * @returns {string[]}  Array of conflict messages
 */
export function getConflictsForNewRole(newRoleId, currentIds, allRoles) {
  const proposed = [...currentIds, newRoleId];
  const conflicts = validateRoleCompatibility(proposed, allRoles);
  return conflicts.map((c) => c.message);
}

/**
 * Get a display color for a role badge based on its name.
 * Provides visual variety without needing a backend color field.
 *
 * @param {string} roleName
 * @returns {string}  Mantine color string
 */
export function getRoleBadgeColor(roleName) {
  const colors = [
    "blue",
    "teal",
    "violet",
    "orange",
    "pink",
    "cyan",
    "indigo",
    "grape",
    "green",
    "yellow",
  ];
  let hash = 0;
  for (let i = 0; i < roleName?.length; i++) {
    hash = roleName?.charCodeAt(i) + ((hash << 5) - hash);
  }
  return colors[Math.abs(hash) % colors.length];
}

/**
 * Sort roles: system roles first, then alphabetically.
 *
 * @param {Object[]} roles
 * @returns {Object[]}
 */
export function sortRoles(roles) {
  if (!Array.isArray(roles)) return [];
  return [...roles].sort((a, b) => {
    if (a.is_system && !b.is_system) return -1;
    if (!a.is_system && b.is_system) return 1;
    return a.name.localeCompare(b.name);
  });
}

/**
 * Given a list of role IDs, return the corresponding role objects.
 *
 * @param {number[]} ids
 * @param {Object[]} allRoles
 * @returns {Object[]}
 */
export function getRolesByIds(ids, allRoles) {
  if (!ids || !allRoles) return [];
  const set = new Set(ids);
  return allRoles.filter((r) => set.has(r.id));
}

/**
 * Merge permissions from multiple roles into a unique flat array.
 *
 * @param {Object[]} roles
 * @returns {string[]}
 */
export function mergeRolePermissions(roles) {
  const set = new Set();
  roles.forEach((role) => {
    if (Array.isArray(role.permissions)) {
      role.permissions.forEach((p) => set.add(p));
    }
  });
  return Array.from(set);
}

/* ── Which application does this person belong in? ──────────────────────── */

/**
 * Role keys that mean "learner".
 *
 * ⚠️ THE SAME PAIR THE BACKEND HOLDS, in App\Http\Middleware\EnsureLearner.
 * That duplication crosses a language boundary and cannot be avoided; keeping
 * both lists to two literals with a pointer at each other is the best available.
 *
 * Only `learner` is seeded. `student` is a defensive alias — role keys are free
 * text, and an AATO renaming the role should not silently lock its learners out.
 */
export const LEARNER_ROLES = ["learner", "student"];

/** Does this user hold a learner role? */
export function isLearner(user) {
  return Boolean(
    user?.roles?.some((role) => LEARNER_ROLES.includes(String(role.key).toLowerCase())),
  );
}

/**
 * Does this user belong in the STAFF shell?
 *
 * ⚠️ NOT THE INVERSE OF isLearner(), and the asymmetry is deliberate. Someone
 * can hold both — an instructor enrolled on a course is genuinely a learner too
 * — and a user who is both lands in the STAFF shell, because the learner portal
 * has no route back out of it. Treating "is a learner" as disqualifying would
 * strand them.
 *
 * ⚠️ NOT A STAFF WHITELIST EITHER. A list of staff role keys only ever grows,
 * and every newly seeded role would silently misroute to the learner portal
 * until somebody remembered to add it. Anything that is not a learner role is
 * staff.
 *
 * A user with no roles at all counts as staff.
 */
export function isStaff(user) {
  if (!user) return false;
  if (!user.roles?.length) return true;
  return user.roles.some(
    (role) => !LEARNER_ROLES.includes(String(role.key).toLowerCase()),
  );
}
