import api from "./api";

/**
 * Workflows Service
 *
 * Backend endpoints:
 *   GET /workflows             → Workflow[] with stages
 *   GET /workflows/:id         → single Workflow
 */

const WorkflowsService = {
  /**
   * Fetch all workflow definitions with their stages.
   *
   * Response:
   * [
   *   {
   *     id: number,
   *     name: string,        e.g. "Certificate Issuance"
   *     description: string,
   *     stages: [
   *       {
   *         id: number,
   *         name: string,    e.g. "TRM Sign-Off"
   *         order: number,
   *         role_ids: number[],
   *       }
   *     ]
   *   }
   * ]
   *
   * @returns {Promise<Object[]>}
   */
  async getAll() {
    const { data } = await api.get("/workflows");
    return data;
  },

  /**
   * Fetch a single workflow with its stages and assigned roles.
   *
   * @param {number} id
   * @returns {Promise<Object>}
   */
  async getById(id) {
    const { data } = await api.get(`/workflows/${id}`);
    return data;
  },
};

export default WorkflowsService;
