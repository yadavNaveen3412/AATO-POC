import { useState } from "react";
import { TextInput, Badge, Button } from "@mantine/core";
import { IconSearch, IconUser, IconDeviceFloppy } from "@tabler/icons-react";
import { useQueryClient } from "@tanstack/react-query";
import MatrixTable from "./MatrixTable";
import { usePermissionOverride, useUsers } from "../../hooks/useUsers";
import { useUserMatrix } from "../../hooks/usePermissions";
import { useAllPermissions } from "../../hooks/usePermissions";

/**
 * ByUserTab
 *
 * Fix: overrides are NOT cleared on save — they are cleared only after the
 * mutation succeeds (onSuccess). This prevents the UI from snapping back to
 * stale server data between mutate() and the refetch completing.
 *
 * Also explicitly invalidates the user matrix query key so the fresh
 * effective-permissions are fetched after save.
 */
export default function ByUserTab() {
  const [search, setSearch] = useState("");
  const [selectedUserId, setSelectedUserId] = useState(null);
  const [overrides, setOverrides] = useState({});
  const [isDirty, setIsDirty] = useState(false);

  const qc = useQueryClient();

  const { data: usersData = [] } = useUsers();
  const { data: matrixData } = useUserMatrix(selectedUserId);
  const { data: flatPerms = [] } = useAllPermissions();

  const permissionOverride = usePermissionOverride();

  // ── Build base lookup from flat permissions string[] ──────────────────
  const baseLookup = {};
  (matrixData ?? []).forEach((perm) => {
    const [component, capability] = perm.split(".");
    if (!component || !capability) return;
    baseLookup[component] ??= {};
    baseLookup[component][capability] = true;
  });

  // ── Merge session overrides on top ────────────────────────────────────
  // This is computed fresh on every render — no stale closure issues.
  const mergedLookup = {};
  Object.entries(baseLookup).forEach(([comp, caps]) => {
    mergedLookup[comp] = { ...caps };
  });
  Object.entries(overrides).forEach(([key, granted]) => {
    const [component, capability] = key.split(".");
    mergedLookup[component] ??= {};
    mergedLookup[component][capability] = granted;
  });

  // ── User list ─────────────────────────────────────────────────────────
  const filtered = usersData.filter(
    (u) =>
      u.name.toLowerCase().includes(search.toLowerCase()) ||
      u.email.toLowerCase().includes(search.toLowerCase()),
  );
  const selectedUser = usersData.find((u) => u.id === selectedUserId);

  // ── Handlers ──────────────────────────────────────────────────────────
  const handleSelectUser = (userId) => {
    setSelectedUserId(userId);
    setOverrides({});
    setIsDirty(false);
  };

  const handleToggle = (component, capability, currentValue) => {
    const key = `${component}.${capability}`;
    setOverrides((prev) => ({ ...prev, [key]: !currentValue }));
    setIsDirty(true);
  };

  const handleSave = () => {
    const resolveId = (key) => flatPerms.find((p) => p.key === key)?.id ?? null;

    const grant = [];
    const revoke = [];

    Object.entries(overrides).forEach(([key, nowGranted]) => {
      const id = resolveId(key);
      if (!id) return;
      if (nowGranted) grant.push(id);
      else revoke.push(id);
    });

    permissionOverride.mutate(
      { id: selectedUserId, grant, revoke },
      {
        onSuccess: () => {
          qc.invalidateQueries({
            queryKey: ["users", selectedUserId, "matrix"],
          });
          setOverrides({});
          setIsDirty(false);
        },
      },
    );
  };

  const pendingCount = Object.keys(overrides).length;

  return (
    <div style={{ display: "flex", height: "100%", overflow: "hidden" }}>
      {/* ── Left panel — user list ──────────────────────────────────────── */}
      <div
        style={{
          width: 260,
          minWidth: 260,
          borderRight: "1px solid var(--border-color)",
          display: "flex",
          flexDirection: "column",
          overflow: "hidden",
        }}
      >
        <div style={{ padding: "12px 12px 8px" }}>
          <TextInput
            placeholder="Search users..."
            size="xs"
            leftSection={<IconSearch size={12} />}
            value={search}
            onChange={(e) => setSearch(e.currentTarget.value)}
            styles={{
              input: {
                fontSize: "0.78rem",
                border: "1px solid var(--border-color)",
                background: "#f8fafc",
              },
            }}
          />
        </div>

        <div style={{ flex: 1, overflowY: "auto" }}>
          {filtered.length === 0 && (
            <div
              style={{
                padding: "20px 16px",
                fontSize: "0.78rem",
                color: "var(--text-muted)",
                textAlign: "center",
              }}
            >
              No users found
            </div>
          )}
          {filtered.map((user) => (
            <UserRow
              key={user.id}
              user={user}
              isSelected={selectedUserId === user.id}
              onClick={() => handleSelectUser(user.id)}
            />
          ))}
        </div>
      </div>

      {/* ── Right panel — matrix ────────────────────────────────────────── */}
      <div
        style={{
          flex: 1,
          overflow: "hidden",
          display: "flex",
          flexDirection: "column",
        }}
      >
        {selectedUser ? (
          <>
            {/* User header strip */}
            <div
              style={{
                padding: "10px 20px",
                borderBottom: "1px solid var(--border-color)",
                display: "flex",
                alignItems: "center",
                gap: 10,
                background: "#fafbfc",
                flexShrink: 0,
              }}
            >
              <UserAvatar user={selectedUser} size={28} />

              <div style={{ flex: 1, minWidth: 0 }}>
                <span
                  style={{
                    fontSize: "0.82rem",
                    fontWeight: 600,
                    color: "var(--text-primary)",
                  }}
                >
                  {selectedUser.name}
                </span>
                <span
                  style={{
                    fontSize: "0.72rem",
                    color: "var(--text-muted)",
                    marginLeft: 8,
                  }}
                >
                  {selectedUser.email}
                </span>
              </div>

              <div style={{ display: "flex", gap: 4, flexWrap: "wrap" }}>
                {(selectedUser.roles ?? []).map((role) => (
                  <Badge
                    key={role.id}
                    size="xs"
                    variant="light"
                    color="blue"
                    style={{ fontSize: "0.65rem" }}
                  >
                    {role.display_name ?? role.name}
                  </Badge>
                ))}
              </div>

              {isDirty && (
                <Button
                  size="xs"
                  leftSection={<IconDeviceFloppy size={13} />}
                  onClick={handleSave}
                  loading={permissionOverride.isPending}
                  styles={{
                    root: {
                      background: "var(--accent-blue)",
                      fontSize: "0.78rem",
                      fontWeight: 600,
                      height: 30,
                      flexShrink: 0,
                      marginLeft: 8,
                    },
                  }}
                >
                  Save
                </Button>
              )}
            </div>

            {/* Unsaved changes banner */}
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
                  flexShrink: 0,
                }}
              >
                <span>⚠</span>
                <span>
                  {pendingCount} permission override
                  {pendingCount !== 1 ? "s" : ""} pending — click Save to apply.
                </span>
              </div>
            )}

            <div style={{ flex: 1, overflow: "hidden" }}>
              <MatrixTable
                entityName={selectedUser.name}
                permissions={mergedLookup}
                editable
                onToggle={handleToggle}
              />
            </div>
          </>
        ) : (
          <div
            style={{
              flex: 1,
              display: "flex",
              alignItems: "center",
              justifyContent: "center",
              flexDirection: "column",
              gap: 10,
              color: "var(--text-muted)",
              padding: 40,
            }}
          >
            <IconUser size={36} stroke={1} />
            <p
              style={{
                fontSize: "0.82rem",
                color: "var(--text-secondary)",
                textAlign: "center",
              }}
            >
              Select a user from the left to view their effective permission
              matrix
            </p>
          </div>
        )}
      </div>
    </div>
  );
}

// ── Sub-components ──────────────────────────────────────────────────────────────

function UserRow({ user, isSelected, onClick }) {
  return (
    <div
      onClick={onClick}
      style={{
        display: "flex",
        alignItems: "center",
        gap: 10,
        padding: "9px 14px",
        cursor: "pointer",
        borderLeft: isSelected
          ? "2px solid var(--accent-blue)"
          : "2px solid transparent",
        background: isSelected ? "#eff6ff" : "transparent",
        transition: "all 0.12s ease",
      }}
      onMouseEnter={(e) => {
        if (!isSelected) e.currentTarget.style.background = "#f8fafc";
      }}
      onMouseLeave={(e) => {
        if (!isSelected) e.currentTarget.style.background = "transparent";
      }}
    >
      <UserAvatar user={user} size={30} />
      <div style={{ flex: 1, minWidth: 0 }}>
        <div
          style={{
            fontSize: "0.8rem",
            fontWeight: isSelected ? 600 : 500,
            color: isSelected ? "var(--accent-blue)" : "var(--text-primary)",
            overflow: "hidden",
            textOverflow: "ellipsis",
            whiteSpace: "nowrap",
          }}
        >
          {user.name}
        </div>
        <div
          style={{
            fontSize: "0.7rem",
            color: "var(--text-muted)",
            overflow: "hidden",
            textOverflow: "ellipsis",
            whiteSpace: "nowrap",
          }}
        >
          {(user.roles ?? []).map((r) => r.display_name ?? r.name).join(", ")}
        </div>
      </div>
    </div>
  );
}

function UserAvatar({ user, size }) {
  const initials =
    (user.name ?? "")
      .split(" ")
      .slice(0, 2)
      .map((w) => w[0] ?? "")
      .join("")
      .toUpperCase() || "?";

  const COLORS = [
    "#1d4ed8",
    "#16a34a",
    "#9333ea",
    "#d97706",
    "#0891b2",
    "#dc2626",
    "#db2777",
    "#0f766e",
  ];
  const color = COLORS[(user.name ?? "").charCodeAt(0) % COLORS.length];

  return (
    <div
      style={{
        width: size,
        height: size,
        borderRadius: "50%",
        background: color,
        display: "flex",
        alignItems: "center",
        justifyContent: "center",
        fontSize: size * 0.33 + "px",
        fontWeight: 700,
        color: "#fff",
        flexShrink: 0,
        letterSpacing: "0.02em",
      }}
    >
      {initials}
    </div>
  );
}
