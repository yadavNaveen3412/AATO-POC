/**
 * RoleCompatibilityValidator
 *
 * Pure utility — no UI rendered directly.
 * Exports:
 *   - validateRoleCombination(selectedRoleIds, allRoles) → { valid, conflicts }
 *   - useRoleCompatibility(selectedRoleIds, allRoles) → { conflicts, isValid }
 *   - RoleConflictAlert — renders inline conflict messages
 */

import { useMemo } from "react";
import { Alert } from "@mantine/core";
import { IconAlertTriangle } from "@tabler/icons-react";

/**
 * Given a list of selected role IDs and the full roles list (each role has
 * a `combinable_with` array of compatible role IDs), return any pairs that
 * are NOT compatible.
 *
 * @param {number[]} selectedIds
 * @param {Array<{ id: number, name: string, combinable_with: number[] }>} allRoles
 * @returns {{ valid: boolean, conflicts: Array<{ a: string, b: string }> }}
 */
export function validateRoleCombination(selectedIds, allRoles) {
  const conflicts = [];

  const roleMap = Object.fromEntries(allRoles.map((r) => [r.id, r]));

  for (let i = 0; i < selectedIds.length; i++) {
    for (let j = i + 1; j < selectedIds.length; j++) {
      const roleA = roleMap[selectedIds[i]];
      const roleB = roleMap[selectedIds[j]];

      if (!roleA || !roleB) continue;

      const aAllowsB = roleA.combinable_role_ids?.includes(roleB.id);
      const bAllowsA = roleB.combinable_role_ids?.includes(roleA.id);

      // Incompatible if NEITHER side lists the other as combinable
      if (!aAllowsB && !bAllowsA) {
        conflicts.push({ a: roleA.name, b: roleB.name });
      }
    }
  }

  return { valid: conflicts.length === 0, conflicts };
}

/**
 * React hook wrapping validateRoleCombination with memoisation.
 */
export function useRoleCompatibility(selectedIds, allRoles) {
  return useMemo(
    () => validateRoleCombination(selectedIds, allRoles),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [JSON.stringify(selectedIds), JSON.stringify(allRoles)],
  );
}

/**
 * Renders an inline alert listing all incompatible role pairs.
 * Drop this below a role selection list.
 */
export function RoleConflictAlert({ conflicts }) {
  if (!conflicts || conflicts.length === 0) return null;

  return (
    <Alert
      icon={<IconAlertTriangle size={15} />}
      color="red"
      variant="light"
      title="Incompatible role combination"
      mt="sm"
      styles={{
        root: {
          border: "1px solid #fecaca",
          borderRadius: 8,
          padding: "10px 14px",
        },
        title: { fontSize: "0.78rem", fontWeight: 600, marginBottom: 4 },
        message: { fontSize: "0.75rem" },
        icon: { marginTop: 1 },
      }}
    >
      <ul
        style={{
          margin: 0,
          paddingLeft: 16,
          display: "flex",
          flexDirection: "column",
          gap: 2,
        }}
      >
        {conflicts.map((c, i) => (
          <li key={i} style={{ color: "var(--danger)" }}>
            <strong>{c.a}</strong> cannot be combined with{" "}
            <strong>{c.b}</strong>
          </li>
        ))}
      </ul>
    </Alert>
  );
}
