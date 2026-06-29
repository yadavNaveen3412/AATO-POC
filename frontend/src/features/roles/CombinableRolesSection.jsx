import { Checkbox } from "@mantine/core";
import { useRoles } from "../../hooks/useRoles";

/**
 * CombinableRolesSection
 *
 * Props:
 *   currentRoleId : string | null  — UUID of the role being edited (excluded from list)
 *   selected      : string[]       — array of combinable role UUIDs (controlled by RoleModal)
 *   onChange      : (ids: string[]) => void
 */
export default function CombinableRolesSection({
  currentRoleId = null,
  selected = [],
  onChange,
}) {
  const { data: rolesData = [] } = useRoles();

  // Exclude the role currently being edited
  const eligibleRoles = rolesData.filter((r) => r.id !== currentRoleId);

  const selectedCount = selected.length;

  const toggle = (roleId) => {
    const next = selected.includes(roleId)
      ? selected.filter((id) => id !== roleId)
      : [...selected, roleId];
    onChange(next);
  };

  return (
    <div>
      {/* Summary line */}
      <p
        style={{
          fontSize: "0.75rem",
          marginBottom: 12,
          fontStyle: selectedCount === 0 ? "italic" : "normal",
          color:
            selectedCount === 0 ? "var(--text-muted)" : "var(--accent-blue)",
          fontWeight: selectedCount === 0 ? 400 : 500,
        }}
      >
        {selectedCount === 0
          ? "Select roles that can be combined with this role. Unselected roles will be incompatible."
          : `${selectedCount} role${selectedCount !== 1 ? "s" : ""} marked as compatible`}
      </p>

      {/* Inline checkbox grid */}
      <div style={{ display: "flex", flexWrap: "wrap", gap: "10px 20px" }}>
        {eligibleRoles.map((r) => {
          const checked = selected.includes(r.id);
          return (
            <div
              key={r.id}
              style={{ display: "flex", alignItems: "center", gap: 6 }}
            >
              <Checkbox
                checked={checked}
                onChange={() => toggle(r.id)}
                size="xs"
                styles={{
                  input: {
                    cursor: "pointer",
                    borderColor: checked ? "var(--accent-blue)" : "#cbd5e1",
                    backgroundColor: checked ? "var(--accent-blue)" : "#fff",
                  },
                }}
              />
              <span
                style={{
                  fontSize: "0.8rem",
                  color: checked
                    ? "var(--text-primary)"
                    : "var(--text-secondary)",
                  fontWeight: checked ? 500 : 400,
                  whiteSpace: "nowrap",
                }}
              >
                {r.name}
              </span>
            </div>
          );
        })}
      </div>
    </div>
  );
}
