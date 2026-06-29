import { useQuery } from "@tanstack/react-query";
import PermissionsService from "../services/permissions.service";

// ── Query Keys ─────────────────────────────────────────────────────────
export const PERMISSIONS_KEYS = {
  matrixForRole: (roleId) => ["permissions", "matrix", "role", roleId],
  matrixForUser: (userId) => ["permissions", "matrix", "user", userId],
  components: ["permissions", "components"],
};

/**
 * Fetch all permissions from backend.
 * Response shape: [{ component: string, capability: string }]
 */
export function useAllPermissions() {
  return useQuery({
    queryKey: ["permissions", "all"],
    queryFn: () => PermissionsService.getAll(),
    staleTime: Infinity, // permissions rarely change
  });
}

/**
 * Fetch permission matrix data for a given role.
 * Only fires when roleId is truthy.
 */
export function useRoleMatrix(roleId) {
  return useQuery({
    queryKey: PERMISSIONS_KEYS.matrixForRole(roleId),
    queryFn: () => PermissionsService.getMatrixForRole(roleId),
    enabled: !!roleId,
  });
}

/**
 * Fetch effective permission matrix for a given user (includes overrides).
 * Only fires when userId is truthy.
 */
export function useUserMatrix(userId) {
  return useQuery({
    queryKey: PERMISSIONS_KEYS.matrixForUser(userId),
    queryFn: () => PermissionsService.getMatrixForUser(userId),
    enabled: !!userId,
  });
}

/**
 * Fetch available permission components from backend.
 */
export function usePermissionComponents() {
  return useQuery({
    queryKey: PERMISSIONS_KEYS.components,
    queryFn: async () => {
      return await PermissionsService.getComponents();
    },
    staleTime: Infinity, // components rarely change
  });
}
