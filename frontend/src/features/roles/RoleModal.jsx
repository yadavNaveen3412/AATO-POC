import { useState, useEffect } from "react";
import { Modal, TextInput, Button, Tabs, Text, Badge } from "@mantine/core";
import {
  IconInfoCircle,
  IconShield,
  IconSitemap,
  IconPuzzle,
} from "@tabler/icons-react";
import PermissionsSection from "./PermissionsSection";
import WorkflowStagesSection from "./WorkflowStagesSection";
import CombinableRolesSection from "./CombinableRolesSection";
import { useCreateRole } from "../../hooks/useRoles";

/**
 * RoleModal — single source of truth for all role form state.
 *
 * Internal state:
 *   roleName        : string
 *   permissionIds   : string[]   — UUIDs of selected permissions
 *   workflowStageIds: string[]   — UUIDs of assigned workflow stages
 *   combinableIds   : string[]   — UUIDs of combinable roles
 *
 * On submit, sends { name, permission_ids, workflow_stage_ids, combinable_role_ids }
 *
 * Props:
 *   opened  : boolean
 *   onClose : () => void
 *   role    : RoleObject | null   — null = create mode, object = edit mode
 */
export default function RoleModal({ opened, onClose, role = null }) {
  const isEditing = Boolean(role);
  const [activeTab, setActiveTab] = useState("basic");

  // ── Form state ────────────────────────────────────────────────────────
  const [roleName, setRoleName] = useState("");
  const [permissionIds, setPermissionIds] = useState([]); // string[]
  const [workflowStageIds, setWorkflowStageIds] = useState([]); // string[]
  const [combinableIds, setCombinableIds] = useState([]); // string[]

  const createRole = useCreateRole();

  // Populate from role when modal opens
  useEffect(() => {
    if (opened) {
      setRoleName(role?.name ?? "");
      // role.permission_ids comes from roles.service normalisation
      setPermissionIds(role?.permission_ids ?? []);
      setWorkflowStageIds(role?.workflow_stage_ids ?? []);
      setCombinableIds(role?.combinable_role_ids ?? []);
      setActiveTab("basic");
    }
  }, [opened, role]);

  // ── Submit ────────────────────────────────────────────────────────────
  const handleSubmit = () => {
    const payload = {
      name: roleName.trim(),
      permission_ids: permissionIds,
      workflow_stage_ids: workflowStageIds,
      combinable_role_ids: combinableIds,
    };

    createRole.mutate(payload);
    onClose();
  };

  const isValid = roleName.trim().length > 0;

  const tabStyle = {
    tab: {
      fontSize: "0.78rem",
      fontWeight: 500,
      padding: "7px 14px",
      color: "var(--text-secondary)",
    },
  };

  return (
    <Modal
      opened={opened}
      onClose={onClose}
      title={
        <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
          <Text fw={700} size="sm" style={{ letterSpacing: "-0.01em" }}>
            {isEditing ? `Edit Role: ${role.name}` : "Create New Role"}
          </Text>
          {isEditing && (
            <Badge size="xs" variant="light" color="blue">
              {role.is_system ? "System" : "Custom"}
            </Badge>
          )}
        </div>
      }
      size="xl"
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
      <Tabs value={activeTab} onChange={setActiveTab} styles={tabStyle}>
        <Tabs.List
          style={{
            borderBottom: "1px solid var(--border-color)",
            padding: "0 20px",
            gap: 0,
          }}
        >
          <Tabs.Tab value="basic" leftSection={<IconInfoCircle size={13} />}>
            Basic Info
          </Tabs.Tab>
          <Tabs.Tab value="permissions" leftSection={<IconShield size={13} />}>
            Permissions
          </Tabs.Tab>
          <Tabs.Tab value="workflows" leftSection={<IconSitemap size={13} />}>
            Workflow Stages
          </Tabs.Tab>
          <Tabs.Tab value="combinable" leftSection={<IconPuzzle size={13} />}>
            Combinable Roles
          </Tabs.Tab>
        </Tabs.List>

        {/* ── Basic Info ──────────────────────────────────────────────── */}
        <Tabs.Panel value="basic">
          <div style={{ padding: "24px 24px 20px" }}>
            <SectionDescription
              title="Role Name"
              description="Give this role a clear, descriptive name that reflects its responsibilities."
            />
            <TextInput
              placeholder="e.g. Quality Reviewer"
              value={roleName}
              onChange={(e) => setRoleName(e.currentTarget.value)}
              size="sm"
              mt="md"
              styles={{
                input: {
                  fontSize: "0.85rem",
                  border: "1px solid var(--border-color)",
                  borderRadius: 8,
                },
              }}
            />
            <div
              style={{
                marginTop: 20,
                padding: "12px 14px",
                background: "#f8fafc",
                border: "1px solid var(--border-color)",
                borderRadius: 8,
                fontSize: "0.75rem",
                color: "var(--text-secondary)",
                lineHeight: 1.6,
              }}
            >
              <strong
                style={{
                  color: "var(--text-primary)",
                  display: "block",
                  marginBottom: 4,
                }}
              >
                💡 Tip
              </strong>
              Use the other tabs to assign permissions, workflow stages, and
              compatible roles. You can navigate between tabs freely before
              saving.
            </div>
          </div>
        </Tabs.Panel>

        {/* ── Permissions ─────────────────────────────────────────────── */}
        <Tabs.Panel value="permissions">
          <div style={{ padding: "20px 24px" }}>
            <SectionDescription
              title="Components & Capabilities"
              description="Select which components and actions this role can perform. The top-level checkbox grants all capabilities for a component."
            />
            <div
              style={{
                marginTop: 16,
                maxHeight: 420,
                overflowY: "auto",
                paddingRight: 4,
              }}
            >
              {/* selected = UUID string[], onChange fires UUID string[] */}
              <PermissionsSection
                selected={permissionIds}
                onChange={setPermissionIds}
              />
            </div>
          </div>
        </Tabs.Panel>

        {/* ── Workflow Stages ──────────────────────────────────────────── */}
        <Tabs.Panel value="workflows">
          <div style={{ padding: "20px 24px" }}>
            <SectionDescription
              title="Workflow Stage Assignments"
              description="Assign this role to specific stages within each workflow. A role assigned to a stage is authorised to act on it."
            />
            <div
              style={{
                marginTop: 16,
                maxHeight: 420,
                overflowY: "auto",
                paddingRight: 4,
              }}
            >
              <WorkflowStagesSection
                selected={workflowStageIds}
                onChange={setWorkflowStageIds}
              />
            </div>
          </div>
        </Tabs.Panel>

        {/* ── Combinable Roles ─────────────────────────────────────────── */}
        <Tabs.Panel value="combinable">
          <div style={{ padding: "20px 24px" }}>
            <SectionDescription
              title="Role Compatibility"
              description="Select which other roles can be combined with this one. Users with incompatible role pairs will be rejected."
            />
            <div style={{ marginTop: 16 }}>
              <CombinableRolesSection
                currentRoleId={role?.id ?? null}
                selected={combinableIds}
                onChange={setCombinableIds}
              />
            </div>
          </div>
        </Tabs.Panel>
      </Tabs>

      {/* ── Footer ───────────────────────────────────────────────────────── */}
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
        {/* Live summary */}
        <div
          style={{
            display: "flex",
            gap: 12,
            fontSize: "0.72rem",
            color: "var(--text-muted)",
          }}
        >
          <span>
            {permissionIds.length} permission
            {permissionIds.length !== 1 ? "s" : ""}
          </span>
          <span>·</span>
          <span>
            {workflowStageIds.length} stage
            {workflowStageIds.length !== 1 ? "s" : ""}
          </span>
          <span>·</span>
          <span>
            {combinableIds.length} compatible role
            {combinableIds.length !== 1 ? "s" : ""}
          </span>
        </div>

        <div style={{ display: "flex", gap: 8 }}>
          <Button
            variant="subtle"
            size="xs"
            onClick={onClose}
            styles={{ root: { color: "var(--text-secondary)" } }}
          >
            Cancel
          </Button>
          <Button
            size="xs"
            disabled={!isValid}
            onClick={handleSubmit}
            styles={{
              root: {
                background: "var(--accent-blue)",
                fontSize: "0.78rem",
                fontWeight: 600,
              },
            }}
          >
            {isEditing ? "Save Changes" : "Create Role"}
          </Button>
        </div>
      </div>
    </Modal>
  );
}

function SectionDescription({ title, description }) {
  return (
    <div>
      <Text
        size="sm"
        fw={600}
        style={{ color: "var(--text-primary)", marginBottom: 2 }}
      >
        {title}
      </Text>
      <Text
        size="xs"
        style={{ color: "var(--text-secondary)", lineHeight: 1.5 }}
      >
        {description}
      </Text>
    </div>
  );
}
