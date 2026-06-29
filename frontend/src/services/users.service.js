import api from "./api";

/**
 * Users Service
 *
 * Backend endpoints:
 *   GET    /users              → User[]
 *   POST   /users              → User
 *   GET    /users/:id          → User
 *   PUT    /users/:id          → User
 *   DELETE /users/:id          → 204
 */

const UsersService = {
  /**
   * Fetch all users.
   *
   * Backend returns users with roles and permission_overrides.
   * Frontend normalizes roles array.
   *
   * @returns {Promise<Object[]>}
   */
  async getAll() {
    const { data } = await api.get("/users");
    return data.map((user) => ({
      ...user,
      roles: (user.roles || []).map((r) => ({
        id: r.id,
        key: r.key,
        display_name: r.display_name,
      })),
      permissions: [], // Will be calculated from roles
    }));
  },

  /**
   * Fetch a single user by ID.
   *
   * @param {number} id
   * @returns {Promise<Object>}
   */
  async getById(id) {
    const { data } = await api.get(`/users/${id}`);
    return data;
  },

  /**
   * Create a new user.
   *
   * Backend expects: { name, email, password, roles: string[] }
   * Frontend sends: { name, email, password, role_ids: number[] }
   * This converts role IDs to role keys
   *
   * @param {{
   *   name: string,
   *   email: string,
   *   password: string,
   *   role_ids: number[],
   *   availableRoles?: Object[],
   * }} payload
   * @returns {Promise<Object>}
   */
  async create(payload) {
    const { data } = await api.post("/users", payload);
    return data;
  },

  /**
   * Update an existing user.
   *
   * @param {number} id
   * @param {Object} payload
   * @returns {Promise<Object>}
   */
  async update(id, payload) {
    const { data } = await api.patch(`/users/${id}`, payload);
    return data;
  },

  /**
   * Delete a user.
   *
   * @param {number} id
   * @returns {Promise<void>}
   */
  async delete(id) {
    await api.delete(`/users/${id}`);
  },

  async permissionOverride(id, payload) {
    // console.log(`id: ${id}, payload: `, payload);
    const { data } = await api.put(
      `/users/${id}/permission-overrides`,
      payload,
    );
    // console.log(`override data:`, data);
    return data;
  },
};

export default UsersService;
