import { groupPermissionsByComponent } from "../utils/permission.utils";
import api from "./api";

/**
 * Permissions Service
 *
 * Backend endpoints:
 *   GET /permissions/matrix/role/:roleId   → matrix data for a role
 *   GET /permissions/matrix/user/:userId   → matrix data for a user
 *   GET /permissions/components            → available components + capabilities
 */

const PermissionsService = {
  /**
   * Fetch all permissions from backend.
   *
   * Response:
   * [
   *   { id: 1, component: "courses", capability: "view" },
   *   { id: 2, component: "courses", capability: "edit" },
   *   ...
   * ]
   *
   * @returns {Promise<Object[]>}
   */
  async getAll() {
    const { data } = await api.get("/permissions");
    return data.map((p) => ({
      ...p,
      key: `${p.component}.${p.capability}`,
      label: p.component.charAt(0).toUpperCase() + p.component.slice(1),
    }));
  },

  /**
   * Fetch permission matrix for a specific role.
   *
   * Response:
   * {
   *   role: { id, name },
   *   permissions: string[],   // e.g. ['courses.view', 'courses.edit']
   * }
   *
   * @param {number} roleId
   * @returns {Promise<Object>}
   */
  async getMatrixForRole(roleId) {
    const { data } = await api.get(`/permissions/matrix/role/${roleId}`);
    return data;
  },

  /**
   * Fetch effective permission matrix for a specific user.
   * Includes overrides applied.
   *
   * Response:
   * {
   *   user: { id, name },
   *   permissions: string[],
   *   overrides: { permission: string, type: 'grant'|'revoke' }[],
   * }
   *
   * @param {number} userId
   * @returns {Promise<Object>}
   */
  async getMatrixForUser(userId) {
    const { data } = await api.get(`/users/${userId}/effective-permissions`);
    const baseLookup = [];
    Object.entries(data ?? {}).forEach(([component, perms]) => {
      Object.entries(perms).forEach(([capablility, scope]) => {
        baseLookup.push(`${component}.${capablility}.${scope}`);
      });
    });
    // console.log(`baseLookup:`, baseLookup);
    return baseLookup;
  },

  /**
   * Fetch available permission components and their capabilities from backend.
   * Falls back to the local constants if endpoint unavailable.
   *
   * Response:
   * {
   *   component_name: { label: string, capabilities: string[] }
   * }
   *
   * @returns {Promise<Object>}
   */
  async getComponents() {
    const { data } = await api.get("/permissions/components");
    return data;
  },
};

export default PermissionsService;
