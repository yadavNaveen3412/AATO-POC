import { useState, useEffect } from "react";
import { Checkbox } from "@mantine/core";
import { useAllPermissions } from "../../hooks/usePermissions";
import { groupPermissions } from "../../utils/permission.utils";

/**
 * PermissionsSection
 *
 * Props:
 *   selected  : string[]   — array of selected permission UUIDs (controlled by RoleModal)
 *   onChange  : (ids: string[]) => void  — fires updated ID array upward
 *
 * Internally calls groupPermissions(flatPerms) to build the renderable
 * grouped structure. All toggle logic works on UUIDs.
 */
export default function PermissionsSection({ selected = [], onChange }) {
  const { data: flatPerms = [] } = useAllPermissions();

  // Group flat perms for rendering
  const PERMISSION_GROUPS = groupPermissions(flatPerms);
  
  
  
  // ── Helpers ──────────────────────────────────────────────────────────
  
  // Find permission UUID by component + capability
  const findId = (component, capability) =>
    flatPerms.find(
      (p) => p.component === component && p.capability === capability,
    )?.id ?? null;
    
    const isGranted = (component, capability) => {
      const id = findId(component, capability);
      return id ? selected.includes(id) : false;
  };

  const isAllGranted = (group) =>
    group.capabilities.every((cap) =>
      isGranted(group.component, cap.capability),
);

const isSomeGranted = (group) =>
  group.capabilities.some((cap) =>
    isGranted(group.component, cap.capability),
) && !isAllGranted(group);

  // ── Toggle handlers ───────────────────────────────────────────────────

  const toggleCapability = (component, capability) => {
    const id = findId(component, capability);
    if (!id) return;
    const next = selected.includes(id)
      ? selected.filter((i) => i !== id)
      : [...selected, id];
    onChange(next);
  };

  const toggleAll = (group) => {
    const groupIds = group.capabilities
      .map((cap) => findId(group.component, cap.capability))
      .filter(Boolean);

    if (isAllGranted(group)) {
      onChange(selected.filter((id) => !groupIds.includes(id)));
    } else {
      const toAdd = groupIds.filter((id) => !selected.includes(id));
      onChange([...selected, ...toAdd]);
    }
  };

  // ── Render ────────────────────────────────────────────────────────────

  if (PERMISSION_GROUPS.length === 0) {
    return (
      <p style={{ fontSize: "0.78rem", color: "var(--text-muted)" }}>
        Loading permissions…
      </p>
    );
  }

  return (
    <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
      {PERMISSION_GROUPS.map((group) => {
        const allChecked = isAllGranted(group);
        const someChecked = isSomeGranted(group);

        return (
          <div
            key={group.component}
            style={{ padding: "8px 0", borderBottom: "1px solid #f1f5f9" }}
          >
            {/* Component row — parent checkbox */}
            <div
              style={{
                display: "flex",
                alignItems: "center",
                gap: 8,
                marginBottom: 6,
              }}
            >
              <Checkbox
                checked={allChecked}
                indeterminate={someChecked}
                onChange={() => toggleAll(group)}
                size="xs"
                styles={checkboxStyles(allChecked || someChecked)}
              />
              <span
                style={{
                  fontSize: "0.82rem",
                  fontWeight: 600,
                  color:
                    allChecked || someChecked
                      ? "var(--text-primary)"
                      : "var(--text-secondary)",
                }}
              >
                {group.label}
              </span>
            </div>

            {/* Capability checkboxes */}
            <div
              style={{
                display: "flex",
                flexWrap: "wrap",
                gap: "6px 16px",
                paddingLeft: 24,
              }}
            >
              {group.capabilities.map((cap) => {
                const checked = isGranted(group.component, cap.capability);
                return (
                  <div
                    key={cap.id}
                    style={{ display: "flex", alignItems: "center", gap: 5 }}
                  >
                    <Checkbox
                      checked={checked}
                      onChange={() =>
                        toggleCapability(group.component, cap.capability)
                      }
                      size="xs"
                      styles={checkboxStyles(checked)}
                    />
                    <span
                      style={{
                        fontSize: "0.75rem",
                        color: checked
                          ? "var(--text-primary)"
                          : "var(--text-muted)",
                        fontWeight: checked ? 500 : 400,
                      }}
                    >
                      {cap.capability}
                    </span>
                  </div>
                );
              })}
            </div>
          </div>
        );
      })}
    </div>
  );
}

function checkboxStyles(isActive) {
  return {
    input: {
      cursor: "pointer",
      borderColor: isActive ? "var(--accent-blue)" : "#cbd5e1",
      backgroundColor: isActive ? "var(--accent-blue)" : "#fff",
    },
  };
}
