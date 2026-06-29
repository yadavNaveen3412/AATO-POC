import { useState } from "react";
import { Badge, ActionIcon, Tooltip, TextInput } from "@mantine/core";
import {
  IconSearch,
  IconPencil,
  IconTrash,
  IconUser,
} from "@tabler/icons-react";
import { useDeleteUser, useUsers } from "../../hooks/useUsers";
// Mock users — replace with useUsers() React Query hook
// const MOCK_USERS = [
//   {
//     id: 1,
//     name: "Alice Thornton",
//     email: "alice@aato.com",
//     roles: ["Admin / Accountable Manager"],
//     initials: "AT",
//     color: "#1d4ed8",
//     status: "active",
//   },
//   {
//     id: 2,
//     name: "James Okafor",
//     email: "james@aato.com",
//     roles: ["Instructor", "Assessor"],
//     initials: "JO",
//     color: "#16a34a",
//     status: "active",
//   },
//   {
//     id: 3,
//     name: "Sara Müller",
//     email: "sara@aato.com",
//     roles: ["TRM"],
//     initials: "SM",
//     color: "#9333ea",
//     status: "active",
//   },
//   {
//     id: 4,
//     name: "David Chen",
//     email: "david@aato.com",
//     roles: ["Exam Manager", "Invigilator"],
//     initials: "DC",
//     color: "#d97706",
//     status: "active",
//   },
//   {
//     id: 5,
//     name: "Priya Nair",
//     email: "priya@aato.com",
//     roles: ["Quality / IQA"],
//     initials: "PN",
//     color: "#0891b2",
//     status: "active",
//   },
//   {
//     id: 6,
//     name: "Tom Reeves",
//     email: "tom@aato.com",
//     roles: ["Finance"],
//     initials: "TR",
//     color: "#dc2626",
//     status: "inactive",
//   },
//   {
//     id: 7,
//     name: "Maria Santos",
//     email: "maria@aato.com",
//     roles: ["Secretary", "Sales"],
//     initials: "MS",
//     color: "#db2777",
//     status: "active",
//   },
//   {
//     id: 8,
//     name: "Kofi Mensah",
//     email: "kofi@aato.com",
//     roles: ["Exam Manager (Deputy)"],
//     initials: "KM",
//     color: "#0f766e",
//     status: "active",
//   },
// ];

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

export default function UserList({ onEdit }) {
  const [search, setSearch] = useState("");
  const [deleteTarget, setDeleteTarget] = useState(null);

  const { data: usersData = [] } = useUsers();
  const deleteUser = useDeleteUser();
  const USERS = (usersData ?? []).map((u) => ({
    id: u.id,
    name: u.name,
    email: u.email,
    roles: u.roles.map((r) => r.display_name),
    role_ids: u.roles.map((r) => r.id),
    initials: u.name
      .split(" ")
      .map((n) => n[0])
      .join("")
      .toUpperCase(),
  }));

  const filtered = (USERS ?? []).filter(
    (u) =>
      // u.roles.some((r) => r !== "Admin") &&
      u.name.toLowerCase().includes(search.toLowerCase()) ||
      u.email.toLowerCase().includes(search.toLowerCase()) ||
      u.roles.some((r) => r.toLowerCase().includes(search.toLowerCase())),
  );

  return (
    <>
      {/* Search */}
      <div style={{ marginBottom: 16 }}>
        <TextInput
          placeholder="Search by name, email or role..."
          leftSection={<IconSearch size={14} color="var(--text-muted)" />}
          value={search}
          onChange={(e) => setSearch(e.currentTarget.value)}
          size="sm"
          style={{ maxWidth: 360 }}
          styles={{
            input: {
              fontSize: "0.82rem",
              border: "1px solid var(--border-color)",
              background: "#fff",
            },
          }}
        />
      </div>

      {/* Table */}
      <div
        style={{
          background: "#fff",
          border: "1px solid var(--border-color)",
          borderRadius: 10,
          overflow: "hidden",
        }}
      >
        <table style={{ width: "100%", borderCollapse: "collapse" }}>
          <thead>
            <tr>
              {["User", "Email", "Roles", "Actions"].map((col, i) => (
                <th
                  key={i}
                  style={{
                    textAlign: i === 3 ? "right" : "left",
                    padding: "10px 16px",
                    fontSize: "0.68rem",
                    fontWeight: 700,
                    letterSpacing: "0.07em",
                    textTransform: "uppercase",
                    color: "var(--text-secondary)",
                    background: "#f8fafc",
                    borderBottom: "1px solid var(--border-color)",
                    whiteSpace: "nowrap",
                  }}
                >
                  {col}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {filtered.length === 0 ? (
              <tr>
                <td
                  colSpan={5}
                  style={{
                    padding: "48px 16px",
                    textAlign: "center",
                  }}
                >
                  <EmptyUsers />
                </td>
              </tr>
            ) : (
              filtered.map((user, idx) => (
                <UserRow
                  key={user.id}
                  user={user}
                  isLast={idx === filtered.length - 1}
                  onEdit={() => onEdit?.(user)}
                  onDelete={() => setDeleteTarget(user)}
                />
              ))
            )}
          </tbody>
        </table>

        {/* Footer count */}
        {filtered.length > 0 && (
          <div
            style={{
              padding: "9px 16px",
              borderTop: "1px solid var(--border-color)",
              fontSize: "0.72rem",
              color: "var(--text-muted)",
              background: "#fafbfc",
            }}
          >
            Showing {filtered.length} of {USERS?.length} users
          </div>
        )}
      </div>

      {/* Confirm delete */}
      <ConfirmDeleteModal
        opened={Boolean(deleteTarget)}
        onClose={() => setDeleteTarget(null)}
        onConfirm={() => {
          console.log("Delete user:", deleteTarget?.id);
          deleteUser.mutate(deleteTarget?.id);
          setDeleteTarget(null);
        }}
        label={deleteTarget?.name}
      />
    </>
  );
}

function UserRow({ user, isLast, onEdit, onDelete }) {
  return (
    <tr
      style={{ transition: "background 0.1s ease" }}
      onMouseEnter={(e) => (e.currentTarget.style.background = "#f8fafc")}
      onMouseLeave={(e) => (e.currentTarget.style.background = "#fff")}
    >
      {/* Name + avatar */}
      <td
        style={{
          padding: "11px 16px",
          borderBottom: isLast ? "none" : "1px solid #f1f5f9",
        }}
      >
        <div style={{ display: "flex", alignItems: "center", gap: 10 }}>
          <div
            style={{
              width: 32,
              height: 32,
              borderRadius: "50%",
              background: COLORS[(Math.random() * COLORS.length) | 0],
              display: "flex",
              alignItems: "center",
              justifyContent: "center",
              fontSize: "0.65rem",
              fontWeight: 700,
              color: "#fff",
              flexShrink: 0,
              letterSpacing: "0.02em",
            }}
          >
            {user.initials}
          </div>
          <span
            style={{
              fontSize: "0.82rem",
              fontWeight: 500,
              color: "var(--text-primary)",
            }}
          >
            {user.name}
          </span>
        </div>
      </td>

      {/* Email */}
      <td
        style={{
          padding: "11px 16px",
          borderBottom: isLast ? "none" : "1px solid #f1f5f9",
          fontSize: "0.8rem",
          color: "var(--text-secondary)",
        }}
      >
        {user.email}
      </td>

      {/* Role badges */}
      <td
        style={{
          padding: "11px 16px",
          borderBottom: isLast ? "none" : "1px solid #f1f5f9",
        }}
      >
        <div style={{ display: "flex", flexWrap: "wrap", gap: 4 }}>
          {user.roles.map((role) => (
            <Badge
              key={role}
              size="xs"
              variant="light"
              color="blue"
              style={{ fontSize: "0.68rem", fontWeight: 500 }}
            >
              {role}
            </Badge>
          ))}
        </div>
      </td>

      {/* Status
      <td
        style={{
          padding: "11px 16px",
          borderBottom: isLast ? "none" : "1px solid #f1f5f9",
        }}
      >
        <span
          style={{
            display: "inline-flex",
            alignItems: "center",
            gap: 5,
            fontSize: "0.72rem",
            fontWeight: 600,
            color:
              user.status === "active" ? "var(--success)" : "var(--text-muted)",
            background: user.status === "active" ? "#dcfce7" : "#f1f5f9",
            padding: "2px 8px",
            borderRadius: 99,
          }}
        >
          <span
            style={{
              width: 5,
              height: 5,
              borderRadius: "50%",
              background:
                user.status === "active" ? "var(--success)" : "#94a3b8",
              display: "inline-block",
            }}
          />
          {user.status === "active" ? "Active" : "Inactive"}
        </span>
      </td> */}

      {/* Actions */}
      <td
        style={{
          padding: "11px 16px",
          borderBottom: isLast ? "none" : "1px solid #f1f5f9",
          textAlign: "right",
        }}
      >
        <div style={{ display: "flex", gap: 4, justifyContent: "flex-end" }}>
          <Tooltip label="Edit user" position="top" withArrow fz="xs">
            <ActionIcon
              variant="subtle"
              size="sm"
              color="gray"
              onClick={onEdit}
            >
              <IconPencil size={14} />
            </ActionIcon>
          </Tooltip>
          <Tooltip label="Delete user" position="top" withArrow fz="xs">
            <ActionIcon
              variant="subtle"
              size="sm"
              color="red"
              onClick={onDelete}
            >
              <IconTrash size={14} />
            </ActionIcon>
          </Tooltip>
        </div>
      </td>
    </tr>
  );
}

function EmptyUsers() {
  return (
    <div
      style={{
        display: "flex",
        flexDirection: "column",
        alignItems: "center",
        gap: 8,
        color: "var(--text-muted)",
      }}
    >
      <IconUser size={32} stroke={1} />
      <p style={{ fontSize: "0.82rem", color: "var(--text-secondary)" }}>
        No users found
      </p>
    </div>
  );
}

// Inline lightweight confirm modal (avoids importing a separate file here)
function ConfirmDeleteModal({ opened, onClose, onConfirm, label }) {
  if (!opened) return null;
  return (
    <div
      style={{
        position: "fixed",
        inset: 0,
        zIndex: 9999,
        background: "rgba(0,0,0,0.4)",
        display: "flex",
        alignItems: "center",
        justifyContent: "center",
      }}
    >
      <div
        style={{
          background: "#fff",
          borderRadius: 12,
          padding: "28px 28px 20px",
          width: 360,
          boxShadow: "0 20px 60px rgba(0,0,0,0.2)",
        }}
      >
        <p style={{ fontSize: "0.92rem", fontWeight: 600, marginBottom: 8 }}>
          Delete User
        </p>
        <p
          style={{
            fontSize: "0.8rem",
            color: "var(--text-secondary)",
            marginBottom: 20,
          }}
        >
          Are you sure you want to delete <strong>{label}</strong>? This action
          cannot be undone.
        </p>
        <div style={{ display: "flex", gap: 8, justifyContent: "flex-end" }}>
          <button
            onClick={onClose}
            style={{
              padding: "6px 16px",
              borderRadius: 6,
              border: "1px solid var(--border-color)",
              background: "#fff",
              cursor: "pointer",
              fontSize: "0.78rem",
              fontWeight: 500,
            }}
          >
            Cancel
          </button>
          <button
            onClick={onConfirm}
            style={{
              padding: "6px 16px",
              borderRadius: 6,
              border: "none",
              background: "var(--danger)",
              color: "#fff",
              cursor: "pointer",
              fontSize: "0.78rem",
              fontWeight: 600,
            }}
          >
            Delete
          </button>
        </div>
      </div>
    </div>
  );
}
