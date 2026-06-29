import { useState } from "react";
import { Button, TextInput } from "@mantine/core";
import { IconPlus, IconSearch, IconLock } from "@tabler/icons-react";
import { useDisclosure } from "@mantine/hooks";
import { useRoles } from "../../hooks/useRoles";
import RoleModal from "./RoleModal";

/**
 * RoleList — left panel of the Builder tab.
 *
 * Fetches roles via useRoles() (already normalised by roles.service).
 * Splits into SYSTEM (is_system: true) and CUSTOM (is_system: false).
 */
export default function RoleList({ selectedRole, onSelectRole }) {
  const [search, setSearch] = useState("");
  const [createOpen, { open: openCreate, close: closeCreate }] =
    useDisclosure(false);

  const { data: rolesData = [] } = useRoles();

  const filter = (roles) =>
    roles.filter((r) => r.name.toLowerCase().includes(search.toLowerCase()));

  const systemRoles = filter(rolesData.filter((r) => r.is_system !== false));
  const customRoles = filter(rolesData.filter((r) => r.is_system === false));

  return (
    <>
      <div style={{ display: "flex", flexDirection: "column", height: "100%" }}>
        {/* Header */}
        <div
          style={{
            padding: "16px 16px 12px",
            borderBottom: "1px solid var(--border-color)",
          }}
        >
          <span
            style={{
              fontSize: "0.85rem",
              fontWeight: 600,
              color: "var(--text-primary)",
              display: "block",
              marginBottom: 10,
            }}
          >
            Roles
          </span>
          <Button
            fullWidth
            size="sm"
            leftSection={<IconPlus size={14} />}
            onClick={openCreate}
            styles={{
              root: {
                background: "var(--accent-blue)",
                fontSize: "0.8rem",
                fontWeight: 600,
                height: 36,
              },
            }}
          >
            Create role
          </Button>
        </div>

        {/* Search */}
        <div style={{ padding: "10px 12px 6px" }}>
          <TextInput
            placeholder="Search roles..."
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

        {/* Role groups */}
        <div style={{ flex: 1, overflowY: "auto", paddingBottom: 8 }}>
          {systemRoles.length > 0 && (
            <RoleGroup
              label="SYSTEM"
              roles={systemRoles}
              selectedRole={selectedRole}
              onSelect={onSelectRole}
            />
          )}
          {customRoles.length > 0 && (
            <RoleGroup
              label="CUSTOM"
              roles={customRoles}
              selectedRole={selectedRole}
              onSelect={onSelectRole}
              isCustom
            />
          )}
        </div>
      </div>

      {/* Create Role Modal */}
      <RoleModal opened={createOpen} onClose={closeCreate} role={null} />
    </>
  );
}

function RoleGroup({ label, roles, selectedRole, onSelect, isCustom = false }) {
  return (
    <div>
      <div
        style={{
          padding: "10px 16px 4px",
          fontSize: "0.62rem",
          fontWeight: 700,
          letterSpacing: "0.08em",
          textTransform: "uppercase",
          color: "var(--sidebar-section-text)",
        }}
      >
        {label}
      </div>
      {roles.map((role) => (
        <RoleItem
          key={role.id}
          role={role}
          isSelected={selectedRole?.id === role.id}
          onSelect={() => onSelect(role)}
          isCustom={isCustom}
        />
      ))}
    </div>
  );
}

function RoleItem({ role, isSelected, onSelect, isCustom }) {
  return (
    <div
      onClick={onSelect}
      style={{
        display: "flex",
        alignItems: "center",
        gap: 8,
        padding: "7px 16px",
        cursor: "pointer",
        background: isSelected ? "#eff6ff" : "transparent",
        borderLeft: isSelected
          ? "2px solid var(--accent-blue)"
          : "2px solid transparent",
        transition: "all 0.12s ease",
      }}
      onMouseEnter={(e) => {
        if (!isSelected) e.currentTarget.style.background = "#f8fafc";
      }}
      onMouseLeave={(e) => {
        if (!isSelected) e.currentTarget.style.background = "transparent";
      }}
    >
      <div
        style={{
          width: 20,
          height: 20,
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          flexShrink: 0,
        }}
      >
        {isCustom ? (
          <div
            style={{
              width: 8,
              height: 8,
              borderRadius: "50%",
              background: "var(--accent-blue)",
            }}
          />
        ) : (
          <IconLock
            size={13}
            color={isSelected ? "var(--accent-blue)" : "var(--text-muted)"}
          />
        )}
      </div>
      <span
        style={{
          fontSize: "0.8rem",
          fontWeight: isSelected ? 500 : 400,
          color: isSelected ? "var(--accent-blue)" : "var(--text-primary)",
          flex: 1,
          overflow: "hidden",
          textOverflow: "ellipsis",
          whiteSpace: "nowrap",
        }}
      >
        {role.name}
      </span>
    </div>
  );
}
