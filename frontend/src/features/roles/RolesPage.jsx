import { useState, useCallback } from "react";
import { Tabs, Button } from "@mantine/core";
import {
  IconTool,
  IconSitemap,
  IconPuzzle,
  IconDeviceFloppy,
} from "@tabler/icons-react";
import RoleList from "./RoleList";
import PermissionsSection from "./PermissionsSection";
import WorkflowStagesSection from "./WorkflowStagesSection";
import CombinableRolesSection from "./CombinableRolesSection";
import { useUpdateRole } from "../../hooks/useRoles";

export default function RolesPage() {
  const [selectedRole, setSelectedRole] = useState(null);
  const [activeTab, setActiveTab] = useState("builder");

  // When a new role is selected, load its current values as the "draft"
  const handleSelectRole = (role) => {
    setSelectedRole(role);
  };

  return (
    <div
      style={{
        display: "flex",
        flexDirection: "column",
        height: "100%",
        gap: 0,
      }}
    >
      {/* Page Header */}
      <div style={{ marginBottom: 20 }}>
        <h1
          style={{
            fontSize: "1.5rem",
            fontWeight: 700,
            color: "var(--text-primary)",
            letterSpacing: "-0.02em",
            margin: 0,
          }}
        >
          Roles &amp; Permissions
        </h1>
        <p
          style={{
            fontSize: "0.82rem",
            color: "var(--text-secondary)",
            marginTop: 2,
          }}
        >
          Configure roles, see who owns each workflow stage, and check role
          compatibility.
        </p>
      </div>

      <Tabs
        value={activeTab}
        onChange={setActiveTab}
        styles={{
          root: { flex: 1, display: "flex", flexDirection: "column" },
          list: {
            borderBottom: "1px solid var(--border-color)",
            marginBottom: 20,
            gap: 0,
          },
          tab: {
            fontSize: "0.82rem",
            fontWeight: 500,
            padding: "8px 16px",
            color: "var(--text-secondary)",
          },
          panel: { flex: 1 },
        }}
      >
        <Tabs.List>
          <Tabs.Tab value="builder" leftSection={<IconTool size={14} />}>
            Builder
          </Tabs.Tab>
          <Tabs.Tab
            value="workflow-matrix"
            leftSection={<IconSitemap size={14} />}
          >
            Workflow Matrix
          </Tabs.Tab>
          <Tabs.Tab
            value="combinations-matrix"
            leftSection={<IconPuzzle size={14} />}
          >
            Combinations Matrix
          </Tabs.Tab>
        </Tabs.List>

        <Tabs.Panel value="builder">
          <BuilderLayout
            selectedRole={selectedRole}
            onSelectRole={handleSelectRole}
          />
        </Tabs.Panel>
        <Tabs.Panel value="workflow-matrix">
          <PlaceholderPanel
            icon="🗂️"
            title="Workflow Matrix"
            description="Visual matrix showing which roles are assigned to which workflow stages. Coming soon."
          />
        </Tabs.Panel>
        <Tabs.Panel value="combinations-matrix">
          <PlaceholderPanel
            icon="🔀"
            title="Combinations Matrix"
            description="Visual matrix showing role compatibility combinations. Coming soon."
          />
        </Tabs.Panel>
      </Tabs>
    </div>
  );
}

// ── Builder layout ─────────────────────────────────────────────────────────────

function BuilderLayout({ selectedRole, onSelectRole }) {
  // Draft state — lives here so it resets when a new role is selected
  const [permissionIds, setPermissionIds] = useState([]);
  const [workflowStageIds, setWorkflowStageIds] = useState([]);
  const [combinableIds, setCombinableIds] = useState([]);
  const [isDirty, setIsDirty] = useState(false);

  const updateRole = useUpdateRole();

  // When a role is selected, seed the draft from its current values
  const handleSelectRole = (role) => {
    setPermissionIds(role.permission_ids ?? []);
    setWorkflowStageIds(role.workflow_stage_ids ?? []);
    setCombinableIds(role.combinable_role_ids ?? []);
    setIsDirty(false);
    onSelectRole(role);
  };

  const markDirty = (setter) => (value) => {
    setter(value);
    setIsDirty(true);
  };

  const handleSave = () => {
    const payload = {
      name: selectedRole.name,
      permission_ids: permissionIds,
      workflow_stage_ids: workflowStageIds,
      combinable_role_ids: combinableIds,
    };

    updateRole.mutate({ id: selectedRole.id, ...payload });
    // console.log("Save role payload:", payload);
    setIsDirty(false);
  };

  return (
    <div
      style={{
        display: "flex",
        gap: 16,
        height: "calc(100vh - 220px)",
        minHeight: 500,
      }}
    >
      {/* Left — role list */}
      <div
        style={{
          width: 260,
          minWidth: 260,
          background: "#fff",
          border: "1px solid var(--border-color)",
          borderRadius: 10,
          overflow: "hidden",
          display: "flex",
          flexDirection: "column",
        }}
      >
        <RoleList selectedRole={selectedRole} onSelectRole={handleSelectRole} />
      </div>

      {/* Right — editable role detail */}
      <div
        style={{
          flex: 1,
          background: "#fff",
          border: "1px solid var(--border-color)",
          borderRadius: 10,
          overflow: "hidden",
          display: "flex",
          flexDirection: "column",
        }}
      >
        {selectedRole ? (
          <RoleDetailPanel
            role={selectedRole}
            permissionIds={permissionIds}
            workflowStageIds={workflowStageIds}
            combinableIds={combinableIds}
            isDirty={isDirty}
            onPermissionsChange={markDirty(setPermissionIds)}
            onWorkflowStagesChange={markDirty(setWorkflowStageIds)}
            onCombinableChange={markDirty(setCombinableIds)}
            onSave={handleSave}
          />
        ) : (
          <EmptyRoleSelection />
        )}
      </div>
    </div>
  );
}

// ── Role detail panel — now fully editable ─────────────────────────────────────

function RoleDetailPanel({
  role,
  permissionIds,
  workflowStageIds,
  combinableIds,
  isDirty,
  onPermissionsChange,
  onWorkflowStagesChange,
  onCombinableChange,
  onSave,
}) {
  return (
    <div style={{ display: "flex", flexDirection: "column", height: "100%" }}>
      {/* Panel header with role name + save button */}
      <div
        style={{
          display: "flex",
          alignItems: "center",
          justifyContent: "space-between",
          padding: "14px 20px",
          borderBottom: "1px solid var(--border-color)",
          background: "#fafbfc",
          flexShrink: 0,
        }}
      >
        <div>
          <span
            style={{
              fontSize: "0.9rem",
              fontWeight: 700,
              color: "var(--text-primary)",
            }}
          >
            {role.name}
          </span>
          {isDirty && (
            <span
              style={{
                marginLeft: 10,
                fontSize: "0.68rem",
                fontWeight: 500,
                color: "var(--warning)",
                background: "#fef3c7",
                padding: "2px 7px",
                borderRadius: 99,
              }}
            >
              Unsaved changes
            </span>
          )}
        </div>

        {isDirty && (
          <Button
            size="xs"
            leftSection={<IconDeviceFloppy size={13} />}
            onClick={onSave}
            styles={{
              root: {
                background: "var(--accent-blue)",
                fontSize: "0.78rem",
                fontWeight: 600,
                height: 30,
              },
            }}
          >
            Save Changes
          </Button>
        )}
      </div>

      {/* Scrollable sections */}
      <div style={{ flex: 1, overflowY: "auto", padding: "20px 24px" }}>
        <section style={{ marginBottom: 32 }}>
          <SectionHeading>Components &amp; capabilities</SectionHeading>
          <PermissionsSection
            selected={permissionIds}
            onChange={onPermissionsChange}
          />
        </section>

        <section style={{ marginBottom: 32 }}>
          <SectionHeading>Workflow stages</SectionHeading>
          <WorkflowStagesSection
            selected={workflowStageIds}
            onChange={onWorkflowStagesChange}
          />
        </section>

        <section>
          <SectionHeading>Combinable with</SectionHeading>
          <CombinableRolesSection
            currentRoleId={role.id}
            selected={combinableIds}
            onChange={onCombinableChange}
          />
        </section>
      </div>
    </div>
  );
}

// ── Shared sub-components ──────────────────────────────────────────────────────

function SectionHeading({ children }) {
  return (
    <h3
      style={{
        fontSize: "0.8rem",
        fontWeight: 600,
        color: "var(--text-secondary)",
        textTransform: "uppercase",
        letterSpacing: "0.06em",
        marginBottom: 12,
        paddingBottom: 8,
        borderBottom: "1px solid var(--border-color)",
      }}
    >
      {children}
    </h3>
  );
}

function EmptyRoleSelection() {
  return (
    <div
      style={{
        flex: 1,
        display: "flex",
        flexDirection: "column",
        alignItems: "center",
        justifyContent: "center",
        color: "var(--text-muted)",
        gap: 8,
        padding: 40,
      }}
    >
      <IconSitemap size={40} stroke={1} color="var(--text-muted)" />
      <p
        style={{
          fontSize: "0.85rem",
          color: "var(--text-secondary)",
          marginTop: 4,
        }}
      >
        Select a role from the left to configure it
      </p>
    </div>
  );
}

function PlaceholderPanel({ icon, title, description }) {
  return (
    <div className="under-construction" style={{ paddingTop: 60 }}>
      <div className="under-construction-icon">{icon}</div>
      <h2>{title}</h2>
      <p>{description}</p>
    </div>
  );
}
