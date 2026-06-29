import api from "./api";

/**
 * Roles Service
 *
 * Backend endpoints:
 *   GET    "/roles              → Role[]
 *   POST   /roles              → Role
 *   GET    /roles/:id          → Role
 *   PUT    /roles/:id          → Role
 *   DELETE /roles/:id          → 204
 *   GET    /workflows          → Workflow[] (with stages)
 */

const RolesService = {
  /**
   * Fetch all roles.
   *
   * Backend response includes permissions as objects with pivot data.
   * Frontend normalizes to permission strings like "courses.view"
   *
   * @returns {Promise<Object[]>}
   */
  async getAll() {
    const { data } = await api.get("/roles");

    return data.map((role) => ({
      ...role,

      name: role.display_name,

      permissions: (role.permissions || []).map(
        (p) => `${p.component}.${p.capability}`,
      ),
      permission_ids: (role.permissions || []).map((p) => p.id),
      combinable_role_ids: (role.combinable_roles || []).map((r) => r.id),
      workflow_stage_ids: (role.workflow_stages || []).map((s) => s.id),
    }));
  },

  /**
   * Fetch a single role by ID.
   *
   * @param {number} id
   * @returns {Promise<Object>}
   */
  async getById(id) {
    const { data } = await api.get(`/roles/${id}`);
    return data;
  },

  /**
   * Create a new role.
   *
   * @param {{
   *   name: string,
   *   permissions: string[],
   *   workflow_stage_ids: number[],
   *   combinable_role_ids: number[],
   * }} payload
   * @returns {Promise<Object>}
   */
  async create(payload) {
    const { data } = await api.post("/roles", payload);
    return data;
  },

  /**
   * Update an existing role.
   *
   * @param {number} id
   * @param {Object} payload
   * @returns {Promise<Object>}
   */
  async update(id, payload) {
    // console.log(`id: ${id}, payload: `, payload);
    const { data } = await api.patch(`/roles/${id}`, payload);
    return data;
  },

  /**
   * Delete a role.
   *
   * @param {number} id
   * @returns {Promise<void>}
   */
  async delete(id) {
    await api.delete(`/roles/${id}`);
  },

  /**
   * Fetch all workflow definitions with their stages.
   *
   * Response shape:
   * [
   *   {
   *     id: number,
   *     name: string,       e.g. "Certificate Issuance"
   *     stages: [
   *       { id: number, name: string }
   *     ]
   *   }
   * ]
   *
   * @returns {Promise<Object[]>}
   */
  async getWorkflows() {
    const { data } = await api.get("/workflows");
    return data.map((wf) => ({
      id: wf.id,
      key: wf.key,
      label: wf.display_name,
      stages: wf.stages.map((s) => ({
        id: s.id,
        key: s.key,
        label: s.display_name,
      })),
    }));
  },
};

export default RolesService;
