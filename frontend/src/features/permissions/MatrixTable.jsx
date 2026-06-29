import { useState } from "react";
import { TextInput } from "@mantine/core";
import { IconSearch, IconCheck, IconMinus } from "@tabler/icons-react";
import { useAllPermissions } from "../../hooks/usePermissions";
import { getMatrixDimensions } from "../../utils/permission.utils";

/**
 * MatrixTable
 *
 * Props:
 *   entityName  : string
 *   permissions : { [component]: { [capability]: boolean } }
 *   editable    : boolean  — if true, cells are clickable toggles
 *   onToggle    : (component: string, capability: string, currentValue: boolean) => void
 */
export default function MatrixTable({
  entityName,
  permissions = {},
  editable = false,
  onToggle,
}) {
  const { data: flatPerms = [] } = useAllPermissions();
  const { components: ALL_MODULES, capabilities: ALL_CAPABILITIES } =
    getMatrixDimensions(flatPerms);

  const [moduleFilter, setModuleFilter] = useState("");

  const filteredModules = ALL_MODULES.filter((m) =>
    m.toLowerCase().includes(moduleFilter.toLowerCase()),
  );

  const hasPermission = (module, capability) =>
    permissions?.[module]?.[capability] === true;

  const grantedCount = (module) =>
    ALL_CAPABILITIES.filter((c) => hasPermission(module, c)).length;

  return (
    <div style={{ display: "flex", flexDirection: "column", height: "100%" }}>
      {/* Toolbar */}
      <div
        style={{
          padding: "14px 20px",
          display: "flex",
          alignItems: "center",
          justifyContent: "space-between",
          borderBottom: "1px solid var(--border-color)",
          gap: 12,
        }}
      >
        <span
          style={{
            fontSize: "0.85rem",
            fontWeight: 600,
            color: "var(--text-primary)",
          }}
        >
          Permissions for{" "}
          <span style={{ color: "var(--accent-blue)" }}>
            {entityName ?? "—"}
          </span>
        </span>
        <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
          {/* {editable && (
            <span
              style={{
                fontSize: "0.68rem",
                color: "var(--accent-blue)",
                background: "#dbeafe",
                padding: "2px 8px",
                borderRadius: 99,
                fontWeight: 500,
              }}
            >
              Click cells to toggle
            </span>
          )} */}
          <TextInput
            placeholder="Filter modules..."
            size="xs"
            leftSection={<IconSearch size={12} />}
            value={moduleFilter}
            onChange={(e) => setModuleFilter(e.currentTarget.value)}
            style={{ width: 200 }}
            styles={{
              input: {
                fontSize: "0.78rem",
                border: "1px solid var(--border-color)",
                background: "#f8fafc",
              },
            }}
          />
        </div>
      </div>

      {/* Scrollable table */}
      <div style={{ flex: 1, overflowX: "auto", overflowY: "auto" }}>
        <table
          className="matrix-table"
          style={{ width: "100%", borderCollapse: "collapse", minWidth: 900 }}
        >
          <thead>
            <tr style={{ position: "sticky", top: 0, zIndex: 10 }}>
              <th
                style={{
                  textAlign: "left",
                  padding: "10px 20px",
                  fontSize: "0.72rem",
                  fontWeight: 700,
                  letterSpacing: "0.07em",
                  textTransform: "uppercase",
                  color: "var(--text-secondary)",
                  background: "#f8fafc",
                  borderBottom: "1px solid var(--border-color)",
                  minWidth: 180,
                  position: "sticky",
                  left: 0,
                  zIndex: 20,
                }}
              >
                Module
              </th>
              {ALL_CAPABILITIES.map((cap) => (
                <th
                  key={cap}
                  style={{
                    padding: "10px 8px",
                    fontSize: "0.68rem",
                    fontWeight: 700,
                    letterSpacing: "0.07em",
                    textTransform: "uppercase",
                    color: "var(--text-secondary)",
                    background: "#f8fafc",
                    borderBottom: "1px solid var(--border-color)",
                    textAlign: "center",
                    minWidth: 68,
                    whiteSpace: "nowrap",
                  }}
                >
                  {cap}
                </th>
              ))}
            </tr>
          </thead>

          <tbody>
            {filteredModules.map((module, idx) => {
              const count = grantedCount(module);
              const total = ALL_CAPABILITIES.length;

              return (
                <tr
                  key={module}
                  style={{
                    background: idx % 2 === 0 ? "#fff" : "#fafbfc",
                    transition: "background 0.1s ease",
                  }}
                  onMouseEnter={(e) =>
                    (e.currentTarget.style.background = "#f0f7ff")
                  }
                  onMouseLeave={(e) =>
                    (e.currentTarget.style.background =
                      idx % 2 === 0 ? "#fff" : "#fafbfc")
                  }
                >
                  {/* Module name + count badge */}
                  <td
                    style={{
                      padding: "9px 20px",
                      fontWeight: 500,
                      fontSize: "0.82rem",
                      color: "var(--text-primary)",
                      borderBottom: "1px solid #f1f5f9",
                      position: "sticky",
                      left: 0,
                      background: "inherit",
                      zIndex: 5,
                    }}
                  >
                    <div
                      style={{ display: "flex", alignItems: "center", gap: 10 }}
                    >
                      <span>{module}</span>
                      <span
                        style={{
                          fontSize: "0.65rem",
                          fontWeight: 600,
                          padding: "1px 6px",
                          borderRadius: 99,
                          color:
                            count === total
                              ? "var(--success)"
                              : count === 0
                                ? "var(--text-muted)"
                                : "var(--accent-blue)",
                          background:
                            count === total
                              ? "#dcfce7"
                              : count === 0
                                ? "#f1f5f9"
                                : "#dbeafe",
                        }}
                      >
                        {count}/{total}
                      </span>
                    </div>
                  </td>

                  {/* Capability cells */}
                  {ALL_CAPABILITIES.map((cap) => {
                    const granted = hasPermission(module, cap);
                    return (
                      <td
                        key={cap}
                        style={{
                          padding: "9px 8px",
                          textAlign: "center",
                          borderBottom: "1px solid #f1f5f9",
                          verticalAlign: "middle",
                          cursor: editable ? "pointer" : "default",
                          userSelect: "none",
                        }}
                        onClick={() => {
                          if (editable && onToggle) {
                            onToggle(module, cap, granted);
                          }
                        }}
                      >
                        <PermissionCell granted={granted} editable={editable} />
                      </td>
                    );
                  })}
                </tr>
              );
            })}

            {filteredModules.length === 0 && (
              <tr>
                <td
                  colSpan={ALL_CAPABILITIES.length + 1}
                  style={{
                    padding: "40px 20px",
                    textAlign: "center",
                    color: "var(--text-muted)",
                    fontSize: "0.82rem",
                  }}
                >
                  No modules match your filter
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}

function PermissionCell({ granted, editable }) {
  if (granted) {
    return (
      <div
        style={{
          display: "inline-flex",
          alignItems: "center",
          justifyContent: "center",
          width: 20,
          height: 20,
          borderRadius: 4,
          background: "var(--accent-blue)",
          transition: "opacity 0.12s ease, transform 0.12s ease",
          ...(editable && { cursor: "pointer" }),
        }}
        onMouseEnter={(e) => {
          if (editable) {
            e.currentTarget.style.opacity = "0.7";
            e.currentTarget.style.transform = "scale(0.88)";
          }
        }}
        onMouseLeave={(e) => {
          if (editable) {
            e.currentTarget.style.opacity = "1";
            e.currentTarget.style.transform = "scale(1)";
          }
        }}
      >
        <IconCheck size={12} color="#fff" strokeWidth={3} />
      </div>
    );
  }

  return (
    <div
      style={{
        display: "inline-flex",
        alignItems: "center",
        justifyContent: "center",
        width: 20,
        height: 20,
        borderRadius: 4,
        border: editable ? "1.5px dashed #93c5fd" : "1.5px solid #e2e8f0",
        background: "#fff",
        transition: "border-color 0.12s ease, background 0.12s ease",
        ...(editable && { cursor: "pointer" }),
      }}
      onMouseEnter={(e) => {
        if (editable) {
          e.currentTarget.style.borderColor = "var(--accent-blue)";
          e.currentTarget.style.background = "#eff6ff";
        }
      }}
      onMouseLeave={(e) => {
        if (editable) {
          e.currentTarget.style.borderColor = "#93c5fd";
          e.currentTarget.style.background = "#fff";
        }
      }}
    >
      <IconMinus
        size={10}
        color={editable ? "#93c5fd" : "#cbd5e1"}
        strokeWidth={2}
      />
    </div>
  );
}
