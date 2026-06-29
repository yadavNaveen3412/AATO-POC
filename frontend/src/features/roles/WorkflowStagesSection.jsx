import { useEffect, useState } from "react";
import { Checkbox } from "@mantine/core";
import { useWorkflows } from "../../hooks/useRoles";

/**
 * WorkflowStagesSection
 *
 * Props:
 *   selected  : string[]   — array of selected stage UUIDs (controlled by RoleModal)
 *   onChange  : (ids: string[]) => void
 *
 * Reads workflows + stages from useWorkflows().
 * Each stage has a UUID id. All state lives in RoleModal.
 */
export default function WorkflowStagesSection({ selected = [], onChange }) {
  const { data: workflows = [] } = useWorkflows();

  // ── Helpers ───────────────────────────────────────────────────────────

  const isAssigned = (stageId) => selected.includes(stageId);

  const isAllAssigned = (workflow) =>
    workflow.stages.every((s) => selected.includes(s.id));

  const isSomeAssigned = (workflow) =>
    workflow.stages.some((s) => selected.includes(s.id)) &&
    !isAllAssigned(workflow);

  // ── Toggle handlers ───────────────────────────────────────────────────

  const toggleStage = (stageId) => {
    const next = selected.includes(stageId)
      ? selected.filter((id) => id !== stageId)
      : [...selected, stageId];
    onChange(next);
  };

  const toggleWorkflow = (workflow) => {
    const stageIds = workflow.stages.map((s) => s.id);
    if (isAllAssigned(workflow)) {
      onChange(selected.filter((id) => !stageIds.includes(id)));
    } else {
      const toAdd = stageIds.filter((id) => !selected.includes(id));
      onChange([...selected, ...toAdd]);
    }
  };

  // ── Render ────────────────────────────────────────────────────────────

  if (workflows.length === 0) {
    return (
      <p style={{ fontSize: "0.78rem", color: "var(--text-muted)" }}>
        Loading workflows…
      </p>
    );
  }

  return (
    <div style={{ display: "flex", flexDirection: "column", gap: 0 }}>
      {workflows.map((workflow) => (
        <div
          key={workflow.id}
          style={{ padding: "10px 0", borderBottom: "1px solid #f1f5f9" }}
        >
          {/* Workflow label — clickable to toggle all stages */}
          <div
            style={{
              display: "flex",
              alignItems: "center",
              gap: 8,
              marginBottom: 8,
              cursor: "pointer",
            }}
            onClick={() => toggleWorkflow(workflow)}
          >
            <Checkbox
              checked={isAllAssigned(workflow)}
              indeterminate={isSomeAssigned(workflow)}
              onChange={() => toggleWorkflow(workflow)}
              size="xs"
              onClick={(e) => e.stopPropagation()}
              styles={checkboxStyles(
                isAllAssigned(workflow) || isSomeAssigned(workflow),
              )}
            />
            <span
              style={{
                fontSize: "0.75rem",
                fontWeight: 700,
                color: "var(--text-secondary)",
                letterSpacing: "0.02em",
              }}
            >
              {workflow.label}
            </span>
          </div>

          {/* Stages */}
          <div
            style={{
              display: "flex",
              flexDirection: "column",
              gap: 6,
              paddingLeft: 24,
            }}
          >
            {workflow.stages.map((stage) => {
              const checked = isAssigned(stage.id);
              return (
                <div
                  key={stage.id}
                  style={{ display: "flex", alignItems: "center", gap: 8 }}
                >
                  <Checkbox
                    checked={checked}
                    onChange={() => toggleStage(stage.id)}
                    size="xs"
                    styles={checkboxStyles(checked)}
                  />
                  <span
                    style={{
                      fontSize: "0.8rem",
                      color: checked
                        ? "var(--text-primary)"
                        : "var(--text-secondary)",
                      fontWeight: checked ? 500 : 400,
                    }}
                  >
                    {stage.label}
                  </span>
                </div>
              );
            })}
          </div>
        </div>
      ))}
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
