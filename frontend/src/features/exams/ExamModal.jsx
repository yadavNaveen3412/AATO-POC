import { useState } from "react";
import { Modal, TextInput, Button, Text, Select } from "@mantine/core";
import { DatePickerInput } from "@mantine/dates";
import { IconClipboardList, IconCalendar } from "@tabler/icons-react";
import "@mantine/dates/styles.css";
import { useCreateExam, useUpdateExam } from "../../hooks/useCourses";

const EXAM_TYPES = [
  { value: "Written", label: "Written" },
  { value: "Practical", label: "Practical" },
  { value: "Oral", label: "Oral" },
  { value: "Simulator", label: "Simulator" },
];

export default function ExamModal({ opened, onClose, exam = null }) {
  const isEditing = Boolean(exam);

  const createExam = useCreateExam();
  const updateExam = useUpdateExam();

  const [name, setName] = useState(exam?.name ?? "");
  const [type, setType] = useState(exam?.type ?? null);
  const [examDate, setExamDate] = useState(
    exam?.exam_date ? new Date(exam.exam_date) : null,
  );

  const handleSubmit = () => {
    if (!isEditing) {
      const payload = {
        name: name.trim(),
        type,
        exam_date: examDate ? examDate.toISOString().split("T")[0] : null,
      };

      createExam.mutate(payload);
    } else {
      const payload = {};
      if (name.trim() !== exam.name) {
        console.log(`"${name.trim()}", "${exam.name}"`);

        payload.name = name.trim();
      }
      if (type !== exam.type) {
        payload.type = type;
      }
      if (examDate.toISOString().split("T")[0] !== exam.exam_date) {
        payload.exam_date = examDate.toISOString().split("T")[0];
      }

      updateExam.mutate({ id: exam.id, ...payload });
      // console.log("Exam payload:", payload);
    }
    onClose();
    reset();
  };

  const reset = () => {
    setName("");
    setType(null);
    setExamDate(null);
  };

  const handleClose = () => {
    onClose();
    reset();
  };

  return (
    <Modal
      opened={opened}
      onClose={handleClose}
      title={
        <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
          <IconClipboardList size={16} color="var(--accent-blue)" />
          <Text fw={700} size="sm">
            {isEditing ? `Edit Exam: ${exam.name}` : "Create New Exam"}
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
          label="Exam Name"
          placeholder="e.g. Type Rating Written Exam"
          value={name}
          onChange={(e) => setName(e.currentTarget.value)}
          size="sm"
          required
          styles={inputStyles}
        />

        <Select
          label="Exam Type"
          placeholder="Select type..."
          data={EXAM_TYPES}
          value={type}
          onChange={setType}
          size="sm"
          styles={inputStyles}
        />

        <DatePickerInput
          label="Exam Date"
          placeholder="Pick a date"
          value={examDate}
          onChange={setExamDate}
          size="sm"
          clearable
          leftSection={<IconCalendar size={14} color="var(--text-muted)" />}
          popoverProps={{ withinPortal: true }}
          styles={{
            ...inputStyles,
            // Calendar dropdown matches app style
            day: {
              borderRadius: 6,
              fontSize: "0.78rem",
              "&[dataSelected]": {
                background: "var(--accent-blue)",
                color: "#fff",
              },
              "&[dataToday]": {
                border: "1px solid var(--accent-blue)",
                color: "var(--accent-blue)",
                fontWeight: 600,
              },
            },
            calendarHeader: { fontSize: "0.8rem", fontWeight: 600 },
          }}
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
          {isEditing ? "Save Changes" : "Create Exam"}
        </Button>
      </div>
    </Modal>
  );
}

const inputStyles = {
  label: { fontSize: "0.78rem", fontWeight: 500, marginBottom: 4 },
  input: { fontSize: "0.82rem", border: "1px solid var(--border-color)" },
};
