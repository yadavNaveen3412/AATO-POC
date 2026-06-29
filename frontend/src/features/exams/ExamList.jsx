import { useState } from "react";
import { ActionIcon, Tooltip, TextInput, Badge, Text } from "@mantine/core";
import {
  IconSearch,
  IconPencil,
  IconTrash,
  IconClipboardList,
} from "@tabler/icons-react";
import { useDeleteExam, useExams } from "../../hooks/useCourses";

export default function ExamList({ onEdit, canEdit = true, canDelete = true }) {
  const [search, setSearch] = useState("");
  const [deleteTarget, setDeleteTarget] = useState(null);

  const deleteExam = useDeleteExam();

  const { data: examsData = [] } = useExams();

  const filtered = (examsData ?? []).filter(
    (e) =>
      e.name.toLowerCase().includes(search.toLowerCase()) ||
      (e.type ?? "").toLowerCase().includes(search.toLowerCase()),
  );

  const getTypeColor = (type) => {
    switch (type) {
      case "Written":
        return "blue";
      case "Practical":
        return "green";
      case "Oral":
        return "orange";
      case "Simulator":
        return "purple";
      default:
        return "gray";
    }
  };

  function formatDate(dateStr) {
    if (!dateStr)
      return (
        <Text size="xs" c="dimmed">
          —
        </Text>
      );
    const d = new Date(dateStr);
    if (isNaN(d))
      return (
        <Text size="xs" c="dimmed">
          —
        </Text>
      );
    return d.toLocaleDateString(undefined, {
      year: "numeric",
      month: "short",
      day: "numeric",
    });
  }

  return (
    <>
      <div style={{ marginBottom: 16 }}>
        <TextInput
          placeholder="Search exams..."
          leftSection={<IconSearch size={14} color="var(--text-muted)" />}
          value={search}
          onChange={(e) => setSearch(e.currentTarget.value)}
          size="sm"
          style={{ maxWidth: 340 }}
          styles={{
            input: {
              fontSize: "0.82rem",
              border: "1px solid var(--border-color)",
              background: "#fff",
            },
          }}
        />
      </div>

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
              {["Exam", "Type", "Exam Date", "Actions"].map((col, i) => (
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
                  colSpan={4}
                  style={{ padding: "48px 16px", textAlign: "center" }}
                >
                  <div
                    style={{
                      display: "flex",
                      flexDirection: "column",
                      alignItems: "center",
                      gap: 8,
                    }}
                  >
                    <IconClipboardList
                      size={32}
                      stroke={1}
                      color="var(--text-muted)"
                    />
                    <p
                      style={{
                        fontSize: "0.82rem",
                        color: "var(--text-secondary)",
                      }}
                    >
                      No exams found
                    </p>
                  </div>
                </td>
              </tr>
            ) : (
              filtered.map((exam, idx) => (
                <ExamRow
                  key={exam.id}
                  exam={exam}
                  isLast={idx === filtered.length - 1}
                  canEdit={canEdit}
                  canDelete={canDelete}
                  onEdit={() => onEdit?.(exam)}
                  onDelete={() => setDeleteTarget(exam)}
                  getTypeColor={getTypeColor}
                  formatDate={formatDate}
                />
              ))
            )}
          </tbody>
        </table>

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
            {filtered.length} of {examsData.length} exams
          </div>
        )}
      </div>

      {deleteTarget && (
        <ConfirmDelete
          label={deleteTarget.name}
          onClose={() => setDeleteTarget(null)}
          onConfirm={() => {
            deleteExam.mutate(deleteTarget?.id);
            // console.log("Delete exam:", deleteTarget.id);
            setDeleteTarget(null);
          }}
        />
      )}
    </>
  );
}

function ExamRow({
  exam,
  isLast,
  canEdit,
  canDelete,
  onEdit,
  onDelete,
  getTypeColor,
  formatDate,
}) {
  const borderStyle = isLast ? "none" : "1px solid #f1f5f9";

  return (
    <tr
      onMouseEnter={(e) => (e.currentTarget.style.background = "#f8fafc")}
      onMouseLeave={(e) => (e.currentTarget.style.background = "#fff")}
      style={{ transition: "background 0.1s" }}
    >
      {/* Name */}
      <td style={{ padding: "11px 16px", borderBottom: borderStyle }}>
        <div style={{ display: "flex", alignItems: "center", gap: 10 }}>
          <div
            style={{
              width: 30,
              height: 30,
              borderRadius: 8,
              background: "#e3f2fd",
              display: "flex",
              alignItems: "center",
              justifyContent: "center",
            }}
          >
            <IconClipboardList size={14} color="var(--accent-blue)" />
          </div>
          <span
            style={{
              fontSize: "0.82rem",
              fontWeight: 500,
              color: "var(--text-primary)",
            }}
          >
            {exam.name}
          </span>
        </div>
      </td>

      {/* Type */}
      <td style={{ padding: "11px 16px", borderBottom: borderStyle }}>
        <Badge
          size="xs"
          variant="light"
          color={getTypeColor(exam.type)}
          style={{ fontSize: "0.68rem", textTransform: "capitalize" }}
        >
          {exam.type ?? "—"}
        </Badge>
      </td>

      {/* Exam Date */}
      <td style={{ padding: "11px 16px", borderBottom: borderStyle }}>
        <span style={{ fontSize: "0.82rem", color: "var(--text-secondary)" }}>
          {formatDate(exam.exam_date)}
        </span>
      </td>

      {/* Actions */}
      <td
        style={{
          padding: "11px 16px",
          borderBottom: borderStyle,
          textAlign: "right",
        }}
      >
        <div style={{ display: "flex", gap: 4, justifyContent: "flex-end" }}>
          {canEdit && (
            <Tooltip label="Edit" position="top" withArrow fz="xs">
              <ActionIcon
                variant="subtle"
                size="sm"
                color="gray"
                onClick={onEdit}
              >
                <IconPencil size={14} />
              </ActionIcon>
            </Tooltip>
          )}
          {canDelete && (
            <Tooltip label="Delete" position="top" withArrow fz="xs">
              <ActionIcon
                variant="subtle"
                size="sm"
                color="red"
                onClick={onDelete}
              >
                <IconTrash size={14} />
              </ActionIcon>
            </Tooltip>
          )}
        </div>
      </td>
    </tr>
  );
}

function ConfirmDelete({ label, onClose, onConfirm }) {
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
          Delete Exam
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
