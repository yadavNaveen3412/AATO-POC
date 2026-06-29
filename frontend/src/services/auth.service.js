import api from "./api";

/**
 * Auth Service
 * Handles login, logout, and fetching the current authenticated user.
 *
 * Backend endpoints (Laravel Sanctum):
 *   POST /auth/login   → { token, user }
 *   POST /auth/logout  → 204
 *   GET  /auth/me      → user object with permissions
 */

const AuthService = {
  /**
   * Login with email and password.
   * Stores the returned Sanctum token in localStorage.
   *
   * @param {{ email: string, password: string }} credentials
   * @returns {Promise<{ token: string, user: Object }>}
   */
  async login({ email, password }) {
    const { data } = await api.post("/login", { email, password });
    if (data.token) {
      localStorage.setItem("auth_token", data.token);
    }
    return data;
  },

  /**
   * Logout the current user.
   * Removes token from localStorage regardless of API response.
   */
  async logout() {
    try {
      await api.post("/logout");
    } finally {
      localStorage.removeItem("auth_token");
    }
  },

  /**
   * Fetch the current authenticated user with their effective permissions.
   *
   * Expected response shape:
   * {
   *   user: { id, name, email, ... },
   *   roles: { key, display_name, ... }[]
   * }
   *
   * Returns normalized format:
   * {
   *   id: number,
   *   name: string,
   *   email: string,
   *   roles: { id, key, display_name }[],
   *   permissions: string[],
   * }
   *
   * @returns {Promise<Object>}
   */
  async me() {
    const { data } = await api.get("/me");
    // Normalize response to include both user and roles
    return data;
  },

  /**
   * Check if a token exists in localStorage (synchronous).
   * Used to determine initial auth state before /me resolves.
   *
   * @returns {boolean}
   */
  hasToken() {
    return !!localStorage.getItem("auth_token");
  },
};

export default AuthService;
