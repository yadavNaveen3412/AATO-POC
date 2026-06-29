import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { notifications } from "@mantine/notifications";
import CoursesService from "../services/courses.service";
import ExamsService from "../services/exams.service";

// ─────────────────────────────────────────────────────────────────────────────
// COURSES
// ─────────────────────────────────────────────────────────────────────────────

export const COURSES_KEYS = {
  all: ["courses"],
  detail: (id) => ["courses", id],
};

export function useCourses() {
  return useQuery({
    queryKey: COURSES_KEYS.all,
    queryFn: CoursesService.getAll,
  });
}

export function useCreateCourse() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: CoursesService.create,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: COURSES_KEYS.all });
      notifications.show({
        title: "Course created",
        message: "New course has been added.",
        color: "green",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to create course",
        message: err.message,
        color: "red",
      });
    },
  });
}

export function useUpdateCourse() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, ...payload }) => CoursesService.update(id, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: COURSES_KEYS.all });
      notifications.show({
        title: "Course updated",
        message: "Changes saved.",
        color: "green",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to update course",
        message: err.message,
        color: "red",
      });
    },
  });
}

export function useDeleteCourse() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: CoursesService.delete,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: COURSES_KEYS.all });
      notifications.show({
        title: "Course deleted",
        message: "Course has been removed.",
        color: "orange",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to delete course",
        message: err.message,
        color: "red",
      });
    },
  });
}

// ─────────────────────────────────────────────────────────────────────────────
// EXAMS
// ─────────────────────────────────────────────────────────────────────────────

export const EXAMS_KEYS = {
  all: ["exams"],
  detail: (id) => ["exams", id],
};

export function useExams() {
  return useQuery({
    queryKey: EXAMS_KEYS.all,
    queryFn: ExamsService.getAll,
  });
}

export function useCreateExam() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ExamsService.create,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: EXAMS_KEYS.all });
      notifications.show({
        title: "Exam created",
        message: "New exam has been added.",
        color: "green",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to create exam",
        message: err.message,
        color: "red",
      });
    },
  });
}

export function useUpdateExam() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, ...payload }) => ExamsService.update(id, payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: EXAMS_KEYS.all });
      notifications.show({
        title: "Exam updated",
        message: "Changes saved.",
        color: "green",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to update exam",
        message: err.message,
        color: "red",
      });
    },
  });
}

export function useDeleteExam() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ExamsService.delete,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: EXAMS_KEYS.all });
      notifications.show({
        title: "Exam deleted",
        message: "Exam has been removed.",
        color: "orange",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to delete exam",
        message: err.message,
        color: "red",
      });
    },
  });
}
