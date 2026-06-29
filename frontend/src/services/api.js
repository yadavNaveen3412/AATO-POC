import axios from "axios";

/**
 * Base Axios instance.
 * All services import and use this — never create raw axios calls elsewhere.
 */
const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || "/api",
  headers: {
    "Content-Type": "application/json",
    Accept: "application/json",
  },
  withCredentials: true,
});

// ── Request Interceptor ────────────────────────────────────────────────
// Attach Sanctum token from localStorage on every request
api.interceptors.request.use(
  (config) => {
    const token = localStorage.getItem("auth_token");
    if (token) {
      config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
  },
  (error) => Promise.reject(error),
);

// ── Response Interceptor ───────────────────────────────────────────────
// Normalize errors; redirect to login on 401
api.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error.response?.status;

    if (status === 401) {
      // Clear stale token and bounce to login
      localStorage.removeItem("auth_token");
      // Avoid circular dep — use window.location instead of router
      if (window.location.pathname !== "/login") {
        window.location.href = "/login";
      }
    }

    // Normalize error message for consumers
    const message =
      error.response?.data?.message ||
      error.response?.data?.error ||
      error.message ||
      "An unexpected error occurred";

    return Promise.reject({ ...error, message });
  },
);

export default api;
