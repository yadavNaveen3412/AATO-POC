import { useAuth } from "./useAuth";
import {
  hasPermission,
  hasAllPermissions,
  hasAnyPermission,
  hasWorkflowAccess,
  isSidebarItemVisible,
} from "../utils/permission.utils";

/**
 * Permission hook — binds all permission utilities to the current user.
 *
 * Usage:
 *   const { can, canAll, canAny, isAdmin, checkSidebar } = usePermission()
 *
 *   can('courses.edit')               → boolean
 *   canAll(['courses.edit', 'courses.delete'])  → boolean
 *   canAny(['finance.view', 'finance.export'])  → boolean
 *   isAdmin                           → boolean
 *   hasWorkflow                       → boolean
 *   checkSidebar(sidebarItem)         → boolean
 */
export function usePermission() {
  const { user } = useAuth();

  return {
    /** Check a single permission string */
    can: (permission) => hasPermission(user, permission),

    /** Check that ALL permissions in the array are granted */
    canAll: (permissions) => hasAllPermissions(user, permissions),

    /** Check that AT LEAST ONE permission in the array is granted */
    canAny: (permissions) => hasAnyPermission(user, permissions),

    /** True if user is an admin (bypasses all permission checks) */
    isAdmin: !!user?.is_admin,

    /** True if user has workflow stage assignments or workflow permissions */
    hasWorkflow: hasWorkflowAccess(user),

    /** Evaluate sidebar item visibility for the current user */
    checkSidebar: (item) => isSidebarItemVisible(item, user),

    /** Raw permissions array (useful for matrix rendering) */
    permissions: user?.permissions ?? [],
  };
}
