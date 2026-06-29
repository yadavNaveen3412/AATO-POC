import { useState } from "react";
import { ActionIcon, Tooltip, TextInput, Badge } from "@mantine/core";
import {
  IconSearch,
  IconPencil,
  IconTrash,
  IconBook,
} from "@tabler/icons-react";
import { useCourses, useDeleteCourse } from "../../hooks/useCourses";

// const MOCK_COURSES = [
//   {
//     id: 1,
//     name: "Initial Type Rating",
//     code: "ITR-01",
//     students: 24,
//     status: "active",
//   },
//   {
//     id: 2,
//     name: "Recurrent Training",
//     code: "REC-02",
//     students: 18,
//     status: "active",
//   },
//   {
//     id: 3,
//     name: "Line Oriented Flight Training",
//     code: "LOFT-03",
//     students: 12,
//     status: "active",
//   },
//   {
//     id: 4,
//     name: "Crew Resource Management",
//     code: "CRM-04",
//     students: 30,
//     status: "active",
//   },
//   {
//     id: 5,
//     name: "Emergency Procedures",
//     code: "EP-05",
//     students: 22,
//     status: "active",
//   },
//   {
//     id: 6,
//     name: "Ground School Fundamentals",
//     code: "GS-06",
//     students: 8,
//     status: "draft",
//   },
//   {
//     id: 7,
//     name: "Advanced Navigation",
//     code: "NAV-07",
//     students: 15,
//     status: "active",
//   },
//   {
//     id: 8,
//     name: "Instrument Rating Course",
//     code: "IR-08",
//     students: 9,
//     status: "draft",
//   },
// ];

// canEdit / canDelete — in real app these come from usePermission('courses.edit') etc.
export default function CourseList({
  onEdit,
  canEdit = true,
  canDelete = true,
}) {
  const [search, setSearch] = useState("");
  const [deleteTarget, setDeleteTarget] = useState(null);

  const deleteCourse = useDeleteCourse();

  const { data: coursesData = [] } = useCourses();

  const filtered = (coursesData ?? []).filter(
    (c) =>
      c.title.toLowerCase().includes(search.toLowerCase()) ||
      c.description.toLowerCase().includes(search.toLowerCase()),
  );

  return (
    <>
      <div style={{ marginBottom: 16 }}>
        <TextInput
          placeholder="Search courses..."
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
              {["Course", "Description", "Actions"].map((col, i) => (
                <th
                  key={i}
                  style={{
                    textAlign: i === 2 ? "right" : "left",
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
                    <IconBook size={32} stroke={1} color="var(--text-muted)" />
                    <p
                      style={{
                        fontSize: "0.82rem",
                        color: "var(--text-secondary)",
                      }}
                    >
                      No courses found
                    </p>
                  </div>
                </td>
              </tr>
            ) : (
              filtered.map((course, idx) => (
                <CourseRow
                  key={course.id}
                  course={course}
                  isLast={idx === filtered.length - 1}
                  canEdit={canEdit}
                  canDelete={canDelete}
                  onEdit={() => onEdit?.(course)}
                  onDelete={() => setDeleteTarget(course)}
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
            {filtered.length} of {coursesData?.length} courses
          </div>
        )}
      </div>

      {/* Confirm delete */}
      {deleteTarget && (
        <ConfirmDelete
          label={deleteTarget.title}
          onClose={() => setDeleteTarget(null)}
          onConfirm={() => {
            // console.log("Delete course:", deleteTarget.id);
            deleteCourse.mutate(deleteTarget?.id);
            setDeleteTarget(null);
          }}
        />
      )}
    </>
  );
}

function CourseRow({ course, isLast, canEdit, canDelete, onEdit, onDelete }) {
  return (
    <tr
      onMouseEnter={(e) => (e.currentTarget.style.background = "#f8fafc")}
      onMouseLeave={(e) => (e.currentTarget.style.background = "#fff")}
      style={{ transition: "background 0.1s" }}
    >
      <td
        style={{
          padding: "11px 16px",
          borderBottom: isLast ? "none" : "1px solid #f1f5f9",
        }}
      >
        <div style={{ display: "flex", alignItems: "center", gap: 10 }}>
          <div
            style={{
              width: 30,
              height: 30,
              borderRadius: 8,
              background: "#dbeafe",
              display: "flex",
              alignItems: "center",
              justifyContent: "center",
            }}
          >
            <IconBook size={14} color="var(--accent-blue)" />
          </div>
          <span
            style={{
              fontSize: "0.82rem",
              fontWeight: 500,
              color: "var(--text-primary)",
            }}
          >
            {course.title}
          </span>
        </div>
      </td>
      <td
        style={{
          padding: "11px 16px",
          borderBottom: isLast ? "none" : "1px solid #f1f5f9",
        }}
      >
        <span
          style={{
            fontFamily: '"JetBrains Mono", monospace',
            fontSize: "0.72rem",
            color: "var(--text-secondary)",
            background: "#f1f5f9",
            padding: "2px 7px",
            borderRadius: 4,
          }}
        >
          {course.description || "No description"}
        </span>
      </td>
      <td
        style={{
          padding: "11px 16px",
          borderBottom: isLast ? "none" : "1px solid #f1f5f9",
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
          Delete Course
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
