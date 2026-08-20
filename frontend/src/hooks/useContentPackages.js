import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { notifications } from "@mantine/notifications";
import ContentService from "../services/content.service";

export const CONTENT_KEYS = {
  byCourse: (courseId) => ["content-packages", courseId],
  detail: (id) => ["content-packages", "detail", id],
  sessions: (id) => ["content-packages", id, "sessions"],
  sessionReport: (id, sessionId) => ["content-packages", id, "sessions", sessionId],
  sessionRaw: (id, sessionId) => ["content-packages", id, "sessions", sessionId, "raw"],
  sessionEngagement: (id, sessionId) => ["content-packages", id, "sessions", sessionId, "engagement"],
  sessionOverview: (id, sessionId) => ["content-packages", id, "sessions", sessionId, "overview"],
};

export function useContentPackages(courseId) {
  return useQuery({
    queryKey: CONTENT_KEYS.byCourse(courseId),
    queryFn: () => ContentService.listByCourse(courseId),
    enabled: Boolean(courseId),
  });
}

export function usePackageSessions(packageId) {
  return useQuery({
    queryKey: CONTENT_KEYS.sessions(packageId),
    queryFn: () => ContentService.sessions(packageId),
    enabled: Boolean(packageId),
  });
}

export function useSessionReport(packageId, sessionId) {
  return useQuery({
    queryKey: CONTENT_KEYS.sessionReport(packageId, sessionId),
    queryFn: () => ContentService.sessionReport(packageId, sessionId),
    enabled: Boolean(packageId && sessionId),
  });
}

export function useSessionRaw(packageId, sessionId, enabled = true) {
  return useQuery({
    queryKey: CONTENT_KEYS.sessionRaw(packageId, sessionId),
    queryFn: () => ContentService.sessionRaw(packageId, sessionId),
    enabled: Boolean(packageId && sessionId) && enabled,
  });
}

/** Progress, time per slide, and the answers. */
export function useSessionOverview(packageId, sessionId, enabled = true) {
  return useQuery({
    queryKey: CONTENT_KEYS.sessionOverview(packageId, sessionId),
    queryFn: () => ContentService.sessionOverview(packageId, sessionId),
    enabled: Boolean(packageId && sessionId) && enabled,
  });
}

/** Block by block. Large, so it loads only when the tab is opened. */
export function useSessionEngagement(packageId, sessionId, enabled = true) {
  return useQuery({
    queryKey: CONTENT_KEYS.sessionEngagement(packageId, sessionId),
    queryFn: () => ContentService.sessionEngagement(packageId, sessionId),
    enabled: Boolean(packageId && sessionId) && enabled,
  });
}

/**
 * Set how a draft is graded.
 *
 * cmi5 hands the pass mark to the content at launch and requires the content to
 * use it in place of whatever was configured in Articulate, so this is not only
 * a reporting setting — it changes what the learner is judged against.
 */
export function useSetGrading(courseId) {
  const qc = useQueryClient();

  return useMutation({
    mutationFn: ({ packageId, ...changes }) =>
      ContentService.setGrading(packageId, changes),
    onSuccess: (pkg, { score_policy: policy }) => {
      qc.invalidateQueries({ queryKey: CONTENT_KEYS.byCourse(courseId) });

      if (policy) {
        notifications.show({
          title:
            policy === "questions"
              ? "Grading from the recorded answers"
              : "Grading from the content's own score",
          message:
            policy === "questions"
              ? "Used only when the content sends no score of its own. Marks worked out this way are labelled as derived wherever they appear."
              : "Only a score the content reports will be recorded.",
          color: "green",
        });
        return;
      }

      notifications.show({
        title: pkg.required_score === null ? "Pass mark cleared" : "Pass mark set",
        message:
          pkg.required_score === null
            ? "Pass or fail will be whatever the content reports."
            : `Learners must score at least ${Math.round(pkg.required_score * 100)}%.`,
        color: "green",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Could not change the grading",
        message: err.message,
        color: "red",
      });
    },
  });
}

/**
 * Upload a package version.
 *
 * The success notification says "draft" deliberately — the most common
 * misreading of this screen is that uploading replaced the live content.
 */
export function useUploadPackage(courseId) {
  const qc = useQueryClient();

  return useMutation({
    mutationFn: (payload) => ContentService.upload(courseId, payload),
    onSuccess: (data) => {
      qc.invalidateQueries({ queryKey: CONTENT_KEYS.byCourse(courseId) });
      notifications.show({
        title: `Version ${data.package.version_number} uploaded as a draft`,
        message: "Learners still see the previously approved version.",
        color: "green",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Upload rejected",
        message: err.message,
        color: "red",
        autoClose: 8000,
      });
    },
  });
}

export function usePublishPackage(courseId) {
  const qc = useQueryClient();

  return useMutation({
    mutationFn: ContentService.publish,
    onSuccess: (pkg) => {
      qc.invalidateQueries({ queryKey: CONTENT_KEYS.byCourse(courseId) });
      notifications.show({
        title: `Version ${pkg.version_number} approved`,
        message: "It is now the version learners get. The previous one is superseded, not deleted.",
        color: "green",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Approval refused",
        message: err.message,
        color: "red",
        autoClose: 8000,
      });
    },
  });
}

/**
 * Open an attempt.
 *
 * Invalidates sessions on success: the record exists the moment the package is
 * launched, before the learner has done anything.
 */
export function useLaunchPackage() {
  const qc = useQueryClient();

  return useMutation({
    mutationFn: ContentService.launch,
    onSuccess: (_data, packageId) => {
      qc.invalidateQueries({ queryKey: CONTENT_KEYS.sessions(packageId) });
    },
    onError: (err) => {
      notifications.show({
        title: "Could not launch",
        message: err.message,
        color: "red",
      });
    },
  });
}
