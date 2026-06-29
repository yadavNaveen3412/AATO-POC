import { useContext } from "react";
import { AuthContext } from "../context/AuthContext";

/**
 * Primary hook for consuming authentication state.
 *
 * Usage:
 *   const { user, isAuthenticated, login, logout, refreshUser } = useAuth()
 *
 * Throws if used outside <AuthProvider>.
 */
export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error("useAuth must be used within an <AuthProvider>");
  }
  return context;
}
