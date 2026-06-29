import { useState, useEffect } from "react";
import { Select, TextInput, Button } from "@mantine/core";
import {
  IconSearch,
  IconChevronDown,
  IconDeviceFloppy,
} from "@tabler/icons-react";
import MatrixTable from "./MatrixTable";
import { useRoles, useUpdateRole } from "../../hooks/useRoles";
import { useAllPermissions } from "../../hooks/usePermissions";

export default function ByRoleTab() {
  const [roleSearch, setRoleSearch] = useState("");
  const [selectedRoleId, setSelectedRoleId] = useState(null);

  const [overrides, setOverrides] = useState({});
  const [isDirty, setIsDirty] = useState(false);

  const { data: rolesData = [] } = useRoles();
  const { data: flatPerms = [] } = useAllPermissions();

  useEffect(() => {
    if (selectedRoleId || !rolesData.length) return;

    const adminRole = rolesData.find((r) => r.key === "admin") ?? rolesData[0];

    handleRoleChange(adminRole.id);
  }, [rolesData, selectedRoleId]);

  const updateRole = useUpdateRole();

  // ── Role selector ─────────────────────────────────────────────────────
  const roleOptions = rolesData.map((r) => ({ value: r.id, label: r.name }));
  const filteredOptions = roleOptions.filter((r) =>
    r.label.toLowerCase().includes(roleSearch.toLowerCase()),
  );
  const selectedRole = rolesData.find((r) => r.id === selectedRoleId);

  // ── Base lookup from role's existing permissions ───────────────────────
  // role.permissions : string[]  e.g. ["courses.view", "exams.review"]
  const baseLookup = {};
  (selectedRole?.permissions ?? []).forEach((perm) => {
    const [component, capability] = perm.split(".");
    if (!component || !capability) return;
    baseLookup[component] ??= {};
    baseLookup[component][capability] = true;
  });

  // ── Merge overrides on top ─────────────────────────────────────────────
  const mergedLookup = {};
  // Clone base first
  Object.entries(baseLookup).forEach(([comp, caps]) => {
    mergedLookup[comp] = { ...caps };
  });
  // Apply overrides
  Object.entries(overrides).forEach(([key, granted]) => {
    const [component, capability] = key.split(".");
    mergedLookup[component] ??= {};
    mergedLookup[component][capability] = granted;
  });

  // ── Toggle handler — called by MatrixTable on cell click ───────────────
  const handleToggle = (component, capability, currentValue) => {
    const key = `${component}.${capability}`;
    setOverrides((prev) => ({ ...prev, [key]: !currentValue }));
    setIsDirty(true);
  };

  // ── Role change — reset session overrides ──────────────────────────────
  const handleRoleChange = (id) => {
    setSelectedRoleId(id);
    setOverrides({});
    setIsDirty(false);
  };

  // ── Save — resolve granted keys to permission UUIDs ───────────────────
  const handleSave = () => {
    // Collect every currently-granted "component.capability" key
    const grantedKeys = new Set();
    Object.entries(mergedLookup).forEach(([component, caps]) => {
      Object.entries(caps).forEach(([capability, granted]) => {
        if (granted) grantedKeys.add(`${component}.${capability}`);
      });
    });

    // Resolve to UUIDs via flatPerms
    const permissionIds = flatPerms
      .filter((p) => grantedKeys.has(p.key))
      .map((p) => p.id);

    const payload = {
      name: selectedRole.name,
      permission_ids: permissionIds,
    };

    updateRole.mutate({ id: selectedRole.id, ...payload });

    // console.log("ByRoleTab save payload:", payload);
    setIsDirty(false);
    setOverrides({});
  };

  return (
    <div style={{ display: "flex", flexDirection: "column", height: "100%" }}>
      {/* Toolbar */}
      <div
        style={{
          display: "flex",
          alignItems: "center",
          gap: 12,
          padding: "14px 20px",
          borderBottom: "1px solid var(--border-color)",
        }}
      >
        <TextInput
          placeholder="Filter roles..."
          size="sm"
          leftSection={<IconSearch size={14} />}
          value={roleSearch}
          onChange={(e) => setRoleSearch(e.currentTarget.value)}
          style={{ flex: 1 }}
          styles={{
            input: {
              fontSize: "0.82rem",
              border: "1px solid var(--border-color)",
              background: "#f8fafc",
            },
          }}
        />
        <Select
          data={filteredOptions}
          value={selectedRoleId}
          onChange={handleRoleChange}
          placeholder="Select a role..."
          size="sm"
          style={{ width: 220 }}
          rightSection={<IconChevronDown size={14} color="var(--text-muted)" />}
          styles={{
            input: {
              fontSize: "0.82rem",
              fontWeight: 500,
              border: "1px solid var(--border-color)",
              background: "#fff",
              cursor: "pointer",
            },
          }}
        />

        {isDirty && (
          <Button
            size="sm"
            leftSection={<IconDeviceFloppy size={14} />}
            onClick={handleSave}
            styles={{
              root: {
                background: "var(--accent-blue)",
                fontSize: "0.8rem",
                fontWeight: 600,
                height: 36,
                flexShrink: 0,
              },
            }}
          >
            Save
          </Button>
        )}
      </div>

      {/* Unsaved changes pill */}
      {isDirty && (
        <div
          style={{
            padding: "6px 20px",
            background: "#fffbeb",
            borderBottom: "1px solid #fde68a",
            fontSize: "0.72rem",
            color: "#92400e",
            fontWeight: 500,
            display: "flex",
            alignItems: "center",
            gap: 6,
          }}
        >
          <span>⚠</span>
          <span>You have unsaved changes — click Save to apply</span>
        </div>
      )}

      {/* Matrix */}
      <div style={{ flex: 1, overflow: "hidden" }}>
        {selectedRole ? (
          <MatrixTable
            entityName={selectedRole.name}
            permissions={mergedLookup}
            editable
            onToggle={handleToggle}
          />
        ) : (
          <EmptySelection label="Select a role to view its permission matrix" />
        )}
      </div>
    </div>
  );
}

function EmptySelection({ label }) {
  return (
    <div
      style={{
        display: "flex",
        alignItems: "center",
        justifyContent: "center",
        height: "100%",
        color: "var(--text-muted)",
        fontSize: "0.82rem",
        padding: 40,
        textAlign: "center",
      }}
    >
      {label}
    </div>
  );
}
