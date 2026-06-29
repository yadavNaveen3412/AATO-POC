import { useState } from "react";
import { Modal, TextInput, Button, Text, Textarea } from "@mantine/core";
import { IconBook } from "@tabler/icons-react";
import { useCreateCourse, useUpdateCourse } from "../../hooks/useCourses";

export default function CourseModal({ opened, onClose, course = null }) {
  const isEditing = Boolean(course);
  const [name, setName] = useState(course?.title ?? "");
  const [description, setDescription] = useState(course?.description ?? "");

  const createCourse = useCreateCourse();
  const updateCourse = useUpdateCourse();

  const handleSubmit = () => {
    if (!isEditing) {
      const payload = { title: name.trim(), description: description.trim() };
      createCourse.mutate(payload);
    } else {
      const payload = {};
      if (name.trim() !== course.title) {
        payload.title = name.trim();
      }
      if (description.trim() !== course.description) {
        payload.description = description.trim();
      }
      updateCourse.mutate({ id: course.id, ...payload });
    }

    onClose();
    setName("");
    setDescription("");
  };

  const handleClose = () => {
    onClose();
    setName("");
    setDescription("");
  };

  return (
    <Modal
      opened={opened}
      onClose={handleClose}
      title={
        <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
          <IconBook size={16} color="var(--accent-blue)" />
          <Text fw={700} size="sm">
            {isEditing ? `Edit Course: ${course.title}` : "Create New Course"}
          </Text>
        </div>
      }
      size="sm"
      centered
      styles={{
        header: {
          borderBottom: "1px solid var(--border-color)",
          paddingBottom: 14,
        },
        content: { borderRadius: 12 },
      }}
    >
      <div
        style={{
          padding: "4px 0 8px",
          display: "flex",
          flexDirection: "column",
          gap: 16,
        }}
      >
        <TextInput
          label="Course Name"
          placeholder="e.g. Initial Type Rating"
          value={name}
          onChange={(e) => setName(e.currentTarget.value)}
          size="sm"
          required
          styles={inputStyles}
        />
        <Textarea
          label="Description"
          placeholder="Optional short description..."
          value={description}
          onChange={(e) => setDescription(e.currentTarget.value)}
          size="sm"
          minRows={3}
          autosize
          styles={inputStyles}
        />
      </div>

      <div
        style={{
          display: "flex",
          justifyContent: "flex-end",
          gap: 8,
          paddingTop: 12,
          borderTop: "1px solid var(--border-color)",
          marginTop: 8,
        }}
      >
        <Button
          variant="subtle"
          size="xs"
          onClick={handleClose}
          styles={{ root: { color: "var(--text-secondary)" } }}
        >
          Cancel
        </Button>
        <Button
          size="xs"
          disabled={!name.trim()}
          onClick={handleSubmit}
          styles={{
            root: { background: "var(--accent-blue)", fontWeight: 600 },
          }}
        >
          {isEditing ? "Save Changes" : "Create Course"}
        </Button>
      </div>
    </Modal>
  );
}

const inputStyles = {
  label: { fontSize: "0.78rem", fontWeight: 500, marginBottom: 4 },
  input: { fontSize: "0.82rem", border: "1px solid var(--border-color)" },
};
