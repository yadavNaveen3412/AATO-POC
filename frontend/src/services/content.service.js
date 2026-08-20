import api from "./api";

/**
 * Content Service — Articulate cmi5 packages.
 *
 * Backend endpoints:
 *   GET  /courses/:courseId/packages   → ContentPackage[]
 *   POST /courses/:courseId/packages   → { package, warnings[] }
 *   GET  /packages/:id                 → ContentPackage
 *   POST /packages/:id/publish         → ContentPackage
 *   POST /packages/:id/launch          → { session_id, registration, launch_url }
 *   GET  /packages/:id/sessions        → ContentPackageSession[]
 *   GET  /packages/:id/sessions/:sid   → the full account of one attempt
 *   GET  /packages/:id/sessions/:sid/raw → everything the package sent
 *   GET  /packages/:id/sessions/:sid/engagement → block by block
 *   GET  /packages/:id/sessions/:sid/overview → progress, time per slide, answers
 *   PATCH /packages/:id/grading        → ContentPackage
 */

const ContentService = {
  /** Every version ever uploaded for a course, newest first. */
  async listByCourse(courseId) {
    const { data } = await api.get(`/courses/${courseId}/packages`);
    return data;
  },

  /**
   * Upload a published cmi5 package.
   *
   * Always lands as a draft — uploading never changes what learners see.
   * Resolves to { package, warnings } where warnings are things a human has to
   * decide about (a changed course identifier, Rise's unarchivable source).
   */
  async upload(courseId, { file, changeNotes }) {
    const form = new FormData();
    form.append("package", file);

    if (changeNotes) {
      form.append("change_notes", changeNotes);
    }

    // Override the instance's JSON content type so the multipart boundary is set.
    const { data } = await api.post(`/courses/${courseId}/packages`, form, {
      headers: { "Content-Type": "multipart/form-data" },
    });

    return data;
  },

  async get(packageId) {
    const { data } = await api.get(`/packages/${packageId}`);
    return data;
  },

  /** Approve a draft. Rejected if the caller is the uploader. */
  async publish(packageId) {
    const { data } = await api.post(`/packages/${packageId}/publish`);
    return data;
  },

  /** Opens an attempt and returns the URL the learner's browser should load. */
  async launch(packageId) {
    const { data } = await api.post(`/packages/${packageId}/launch`);
    return data;
  },

  /** Attempt history — the training record. */
  async sessions(packageId) {
    const { data } = await api.get(`/packages/${packageId}/sessions`);
    return data;
  },

  /**
   * One attempt in full: questions, position reached, timeline.
   *
   * Derived on the server from the stored statements each time it is asked
   * for, so it always agrees with the evidence rather than with a snapshot.
   */
  async sessionReport(packageId, sessionId) {
    const { data } = await api.get(`/packages/${packageId}/sessions/${sessionId}`);
    return data;
  },

  /**
   * Everything the package sent during one attempt: statements as received,
   * state documents, learner preferences, and the HTTP calls themselves —
   * including the ones that reached no endpoint.
   */
  async sessionRaw(packageId, sessionId) {
    const { data } = await api.get(
      `/packages/${packageId}/sessions/${sessionId}/raw`,
    );
    return data;
  },

  /**
   * Block by block: what the learner opened, answered, retried and skipped,
   * and roughly how long each took.
   *
   * Separate from the report because it is large — a course of a hundred and
   * twenty blocks produces a row for each — and most readings never need it.
   */
  async sessionEngagement(packageId, sessionId) {
    const { data } = await api.get(
      `/packages/${packageId}/sessions/${sessionId}/engagement`,
    );
    return data;
  },

  /** The attempt at reading level: progress, time per slide, the answers. */
  async sessionOverview(packageId, sessionId) {
    const { data } = await api.get(
      `/packages/${packageId}/sessions/${sessionId}/overview`,
    );
    return data;
  },

  /**
   * Set the pass mark and where the mark comes from. Drafts only — a version
   * learners have already sat cannot have the bar moved under it.
   */
  async setGrading(packageId, changes) {
    const { data } = await api.patch(`/packages/${packageId}/grading`, changes);
    return data;
  },
};

export default ContentService;
