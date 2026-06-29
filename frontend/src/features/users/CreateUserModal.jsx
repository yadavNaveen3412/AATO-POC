import { useState } from "react";
import {
  Modal,
  TextInput,
  PasswordInput,
  Button,
  Text,
  Badge,
  Checkbox,
  Divider,
  Stack,
} from "@mantine/core";
import { IconUser, IconMail, IconLock, IconShield } from "@tabler/icons-react";
import {
  useRoleCompatibility,
  RoleConflictAlert,
} from "./RoleCompatibilityValidator";

import { useRoles } from "../../hooks/useRoles";
import { useCreateUser, useUpdateUser } from "../../hooks/useUsers";

// Mock roles with combinable_with arrays
// Replace with data from useRoles() hook when backend is wired
// const ALL_ROLES = [
//   {
//     id: 1,
//     name: "Admin / Accountable Manager",
//     type: "system",
//     combinable_with: [],
//   },
//   {
//     id: 2,
//     name: "Instructor",
//     type: "system",
//     combinable_with: [3, 4, 5, 6, 7, 8],
//   },
//   {
//     id: 3,
//     name: "Assessor",
//     type: "system",
//     combinable_with: [2, 4, 5, 6, 7, 8],
//   },
//   {
//     id: 4,
//     name: "Invigilator",
//     type: "system",
//     combinable_with: [2, 3, 5, 6, 7, 8],
//   },
//   {
//     id: 5,
//     name: "Exam Manager",
//     type: "system",
//     combinable_with: [2, 3, 4, 6, 7, 8],
//   },
//   {
//     id: 6,
//     name: "Exam Manager (Deputy)",
//     type: "system",
//     combinable_with: [2, 3, 4, 5, 7, 8],
//   },
//   {
//     id: 7,
//     name: "TRM",
//     type: "system",
//     combinable_with: [2, 4, 5, 6],
//   },
//   {
//     id: 8,
//     name: "Quality / IQA",
//     type: "system",
//     combinable_with: [2, 3, 4, 5, 6],
//   },
//   {
//     id: 9,
//     name: "Finance",
//     type: "system",
//     combinable_with: [],
//   },
//   {
//     id: 10,
//     name: "Sales",
//     type: "system",
//     combinable_with: [11],
//   },
//   {
//     id: 11,
//     name: "Secretary",
//     type: "system",
//     combinable_with: [10],
//   },
//   {
//     id: 12,
//     name: "Super Admin",
//     type: "custom",
//     combinable_with: [],
//   },
// ];

// const SYSTEM_ROLES = ALL_ROLES.filter((r) => r.type === "system");
const CUSTOM_ROLES = [];

const STEPS = ["Account Details", "Role Assignment"];

export default function CreateUserModal({ opened, onClose, user = null }) {
  const isEditing = Boolean(user);
  const [step, setStep] = useState(0);

  const createUser = useCreateUser();
  const updateUser = useUpdateUser();

  const { data: allRoles = [] } = useRoles();

  const SYSTEM_ROLES = allRoles.map((role) => ({
    ...role,
    name: role.display_name,
  }));

  // Step 1 fields
  const [name, setName] = useState(user?.name ?? "");
  const [email, setEmail] = useState(user?.email ?? "");
  const [password, setPassword] = useState("");

  // Step 2 fields
  const [selectedRoleIds, setSelectedRoleIds] = useState(user?.role_ids ?? []);

  // Live compatibility check
  const { valid, conflicts } = useRoleCompatibility(selectedRoleIds, allRoles);

  const step1Valid =
    name.trim().length > 0 &&
    email.trim().includes("@") &&
    (isEditing || password.length >= 6);

  const canSubmit = step1Valid && valid && selectedRoleIds.length > 0;

  const toggleRole = (id) => {
    setSelectedRoleIds((prev) =>
      prev.includes(id) ? prev.filter((r) => r !== id) : [...prev, id],
    );
  };

  const handleSubmit = () => {
    if (!isEditing) {
      const payload = {
        name: name.trim(),
        email: email.trim(),
        ...(isEditing ? {} : { password }),
        role_ids: selectedRoleIds,
      };
      createUser.mutate(payload);
    } else {
      const payload = {};
      if (name.trim() !== user.name) {
        payload.name = name.trim();
      }
      if (email.trim() !== user.email) {
        payload.email = email.trim();
      }
      payload.role_ids = selectedRoleIds;

      updateUser.mutate({ id: user.id, ...payload });
    }
    onClose();
    resetForm();
  };

  const resetForm = () => {
    setStep(0);
    setName("");
    setEmail("");
    setPassword("");
    setSelectedRoleIds([]);
  };

  const handleClose = () => {
    onClose();
    resetForm();
  };

  return (
    <Modal
      opened={opened}
      onClose={handleClose}
      title={
        <Text fw={700} size="sm" style={{ letterSpacing: "-0.01em" }}>
          {isEditing ? `Edit User: ${user.name}` : "Create New User"}
        </Text>
      }
      size="md"
      centered
      styles={{
        header: {
          borderBottom: "1px solid var(--border-color)",
          paddingBottom: 14,
          marginBottom: 0,
        },
        body: { padding: 0 },
        content: { borderRadius: 12 },
      }}
    >
      {/* Step indicators */}
      <div
        style={{
          display: "flex",
          padding: "14px 24px",
          borderBottom: "1px solid var(--border-color)",
          gap: 8,
          background: "#fafbfc",
        }}
      >
        {STEPS.map((label, i) => (
          <div
            key={i}
            style={{ display: "flex", alignItems: "center", gap: 8 }}
          >
            <div
              style={{
                width: 22,
                height: 22,
                borderRadius: "50%",
                background:
                  i === step
                    ? "var(--accent-blue)"
                    : i < step
                      ? "#16a34a"
                      : "#e2e8f0",
                display: "flex",
                alignItems: "center",
                justifyContent: "center",
                fontSize: "0.65rem",
                fontWeight: 700,
                color: i <= step ? "#fff" : "var(--text-muted)",
                flexShrink: 0,
                transition: "background 0.2s ease",
              }}
            >
              {i < step ? "✓" : i + 1}
            </div>
            <span
              style={{
                fontSize: "0.78rem",
                fontWeight: i === step ? 600 : 400,
                color: i === step ? "var(--text-primary)" : "var(--text-muted)",
              }}
            >
              {label}
            </span>
            {i < STEPS.length - 1 && (
              <div
                style={{
                  width: 24,
                  height: 1,
                  background: i < step ? "#16a34a" : "var(--border-color)",
                  marginLeft: 4,
                }}
              />
            )}
          </div>
        ))}
      </div>

      {/* Step 1: Account Details */}
      {step === 0 && (
        <div style={{ padding: "24px" }}>
          <Stack gap="md">
            <TextInput
              label="Full Name"
              placeholder="e.g. James Okafor"
              value={name}
              onChange={(e) => setName(e.currentTarget.value)}
              size="sm"
              leftSection={<IconUser size={14} color="var(--text-muted)" />}
              styles={inputStyles}
            />
            <TextInput
              label="Email Address"
              placeholder="james@aato.com"
              value={email}
              onChange={(e) => setEmail(e.currentTarget.value)}
              size="sm"
              leftSection={<IconMail size={14} color="var(--text-muted)" />}
              styles={inputStyles}
            />
            {!isEditing && (
              <PasswordInput
                label="Password"
                placeholder="Min. 6 characters"
                value={password}
                onChange={(e) => setPassword(e.currentTarget.value)}
                size="sm"
                leftSection={<IconLock size={14} color="var(--text-muted)" />}
                styles={inputStyles}
              />
            )}
          </Stack>
        </div>
      )}

      {/* Step 2: Role Assignment */}
      {step === 1 && (
        <div style={{ padding: "20px 24px" }}>
          <Text size="xs" c="dimmed" mb="sm">
            Select one or more roles. Incompatible combinations will be flagged
            immediately.
          </Text>

          <div style={{ maxHeight: 320, overflowY: "auto", paddingRight: 4 }}>
            <RoleGroup
              label="SYSTEM"
              roles={SYSTEM_ROLES}
              selected={selectedRoleIds}
              onToggle={toggleRole}
            />

            {CUSTOM_ROLES ? (
              <RoleGroup
                label="CUSTOM"
                roles={CUSTOM_ROLES}
                selected={selectedRoleIds}
                onToggle={toggleRole}
              />
            ) : null}
          </div>

          {/* Live conflict alert */}
          <RoleConflictAlert conflicts={conflicts} />

          {/* Selected roles summary */}
          {selectedRoleIds.length > 0 && (
            <div
              style={{
                marginTop: 12,
                display: "flex",
                flexWrap: "wrap",
                gap: 4,
              }}
            >
              {selectedRoleIds.map((id) => {
                const role = (allRoles ?? []).find((r) => r.id === id);
                return role ? (
                  <Badge
                    key={id}
                    size="xs"
                    variant="light"
                    color="blue"
                    style={{ cursor: "pointer" }}
                    onClick={() => toggleRole(id)}
                  >
                    {role.name} ×
                  </Badge>
                ) : null;
              })}
            </div>
          )}
        </div>
      )}

      {/* Footer */}
      <div
        style={{
          display: "flex",
          alignItems: "center",
          justifyContent: "space-between",
          padding: "14px 24px",
          borderTop: "1px solid var(--border-color)",
          background: "#f8fafc",
          borderBottomLeftRadius: 12,
          borderBottomRightRadius: 12,
        }}
      >
        <Button
          variant="subtle"
          size="xs"
          onClick={step === 0 ? handleClose : () => setStep(0)}
          styles={{ root: { color: "var(--text-secondary)" } }}
        >
          {step === 0 ? "Cancel" : "← Back"}
        </Button>

        {step === 0 ? (
          <Button
            size="xs"
            disabled={!step1Valid}
            onClick={() => setStep(1)}
            styles={{
              root: { background: "var(--accent-blue)", fontWeight: 600 },
            }}
          >
            Next: Assign Roles →
          </Button>
        ) : (
          <Button
            size="xs"
            disabled={!canSubmit}
            onClick={handleSubmit}
            styles={{
              root: { background: "var(--accent-blue)", fontWeight: 600 },
            }}
          >
            {isEditing ? "Save Changes" : "Create User"}
          </Button>
        )}
      </div>
    </Modal>
  );
}

function RoleGroup({ label, roles, selected, onToggle }) {
  if (roles.length === 0) return null;
  return (
    <div style={{ marginBottom: 12 }}>
      <div
        style={{
          fontSize: "0.62rem",
          fontWeight: 700,
          letterSpacing: "0.08em",
          textTransform: "uppercase",
          color: "var(--sidebar-section-text)",
          padding: "6px 0 4px",
        }}
      >
        {label}
      </div>
      <div style={{ display: "flex", flexDirection: "column", gap: 2 }}>
        {roles.map((role) => {
          const checked = selected.includes(role.id);
          return (
            <div
              key={role.id}
              onClick={() => onToggle(role.id)}
              style={{
                display: "flex",
                alignItems: "center",
                gap: 10,
                padding: "7px 10px",
                borderRadius: 6,
                cursor: "pointer",
                background: checked ? "#eff6ff" : "transparent",
                border: `1px solid ${checked ? "#bfdbfe" : "transparent"}`,
                transition: "all 0.12s ease",
              }}
              onMouseEnter={(e) => {
                if (!checked) e.currentTarget.style.background = "#f8fafc";
              }}
              onMouseLeave={(e) => {
                if (!checked) e.currentTarget.style.background = "transparent";
              }}
            >
              <Checkbox
                checked={checked}
                onChange={() => onToggle(role.id)}
                size="xs"
                onClick={(e) => e.stopPropagation()}
                styles={{
                  input: {
                    cursor: "pointer",
                    borderColor: checked ? "var(--accent-blue)" : "#cbd5e1",
                    backgroundColor: checked ? "var(--accent-blue)" : "#fff",
                  },
                }}
              />
              <div
                style={{
                  display: "flex",
                  alignItems: "center",
                  gap: 8,
                  flex: 1,
                }}
              >
                <IconShield
                  size={13}
                  color={checked ? "var(--accent-blue)" : "var(--text-muted)"}
                />
                <span
                  style={{
                    fontSize: "0.8rem",
                    fontWeight: checked ? 500 : 400,
                    color: checked
                      ? "var(--accent-blue)"
                      : "var(--text-primary)",
                  }}
                >
                  {role.name}
                </span>
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}

const inputStyles = {
  label: { fontSize: "0.78rem", fontWeight: 500, marginBottom: 4 },
  input: {
    fontSize: "0.82rem",
    border: "1px solid var(--border-color)",
    "&:focus": { borderColor: "var(--accent-blue)" },
  },
};
