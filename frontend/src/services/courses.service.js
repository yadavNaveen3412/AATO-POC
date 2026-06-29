import api from "./api";

/**
 * Courses Service
 *
 * Backend endpoints:
 *   GET    /courses         → Course[]
 *   POST   /courses         → Course
 *   GET    /courses/:id     → Course
 *   PUT    /courses/:id     → Course
 *   DELETE /courses/:id     → 204
 */

const CoursesService = {
  /**
   * Fetch all courses.
   *
   * Backend currently returns: { message: "Course Data" }
   * Frontend falls back to mock data if no courses array
   *
   * @returns {Promise<Object[]>}
   */
  async getAll() {
    const { data } = await api.get("/courses");
    return data;
  },

  /**
   * Create a new course.
   *
   * @param {{ name: string }} payload
   * @returns {Promise<Object>}
   */
  async create(payload) {
    const { data } = await api.post("/courses", payload);
    return data;
  },

  /**
   * Update an existing course.
   *
   * @param {number} id
   * @param {{ name: string }} payload
   * @returns {Promise<Object>}
   */
  async update(id, payload) {
    // console.log(`id: ${id} payload:`, payload);
    const { data } = await api.put(`/courses/${id}`, payload);
    return data;
  },

  /**
   * Delete a course.
   *
   * @param {number} id
   * @returns {Promise<void>}
   */
  async delete(id) {
    await api.delete(`/courses/${id}`);
  },
};

export default CoursesService;
