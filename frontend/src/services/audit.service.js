import api from "./api";

/**
 * Audit Service
 *
 * Backend endpoints (admin-only):
 *   GET  /audit/status?tables[]=users&tables[]=user_roles  → { [table]: bool }
 *   POST /audit/toggle  { tables: string[], enabled: bool } → { message, audit: { [table]: bool } }
 */

const AuditService = {
  /**
   * Fetch the current audit_enabled status for one or more tables.
   *
   * @param {string[]} tables  e.g. ['users', 'user_roles']
   * @returns {Promise<Record<string, boolean>>}
   */
  async getStatus(tables) {
    const params = new URLSearchParams();
    tables.forEach((t) => params.append("tables[]", t));
    const { data } = await api.get(`/audit/status?${params.toString()}`);
    return data;
  },

  /**
   * Enable or disable audit trail for one or more tables.
   *
   * @param {string[]} tables   e.g. ['users', 'user_roles']
   * @param {boolean}  enabled
   * @returns {Promise<{ message: string, audit: Record<string, boolean> }>}
   */
  async toggle(tables, enabled) {
    const { data } = await api.post("/audit/toggle", { tables, enabled });
    return data;
  },
};

export default AuditService;
