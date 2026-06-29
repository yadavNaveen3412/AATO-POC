import api from "./api";

/**
 * Exams Service
 *
 * Backend endpoints:
 *   GET    /exams         → Exam[]
 *   POST   /exams         → Exam
 *   GET    /exams/:id     → Exam
 *   PUT    /exams/:id     → Exam
 *   DELETE /exams/:id     → 204
 */

const ExamsService = {
  /**
   * Fetch all exams.
   *
   * Backend currently returns: { message: "Exams View Data" }
   * Frontend falls back to mock data if no exams array
   *
   * @returns {Promise<Object[]>}
   */
  async getAll() {
    const { data } = await api.get("/exams");
    return data;
  },

  /**
   * Create a new exam.
   *
   * @param {{ name: string }} payload
   * @returns {Promise<Object>}
   */
  async create(payload) {
    const { data } = await api.post("/exams", payload);
    return data;
  },

  /**
   * Update an existing exam.
   *
   * @param {number} id
   * @param {{ name: string }} payload
   * @returns {Promise<Object>}
   */
  async update(id, payload) {
    if (JSON.stringify(payload) === "{}") return;
    const { data } = await api.put(`/exams/${id}`, payload);
    return data;
  },

  /**
   * Delete an exam.
   *
   * @param {number} id
   * @returns {Promise<void>}
   */
  async delete(id) {
    await api.delete(`/exams/${id}`);
  },
};

export default ExamsService;
