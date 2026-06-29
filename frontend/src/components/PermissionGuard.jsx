import { usePermission } from "../hooks/usePermission";

/**
 * PermissionGuard
 *
 * Conditionally renders children based on the current user's permissions.
 *
 * Props:
 *   permission   {string}    Single permission key e.g. 'courses.edit'
 *   permissions  {string[]}  Require ALL of these (used with `require="all"`)
 *   require      {"all"|"any"}  Default: "all"
 *   adminOnly    {boolean}   Only render for admin users
 *   fallback     {ReactNode} What to render if the guard fails (default: null)
 *
 * Usage examples:
 *
 *   // Single permission
 *   <PermissionGuard permission="courses.edit">
 *     <EditButton />
 *   </PermissionGuard>
 *
 *   // Require any one of several permissions
 *   <PermissionGuard permissions={['finance.view', 'finance.export']} require="any">
 *     <FinanceSection />
 *   </PermissionGuard>
 *
 *   // Admin only
 *   <PermissionGuard adminOnly>
 *     <DeleteButton />
 *   </PermissionGuard>
 *
 *   // With fallback
 *   <PermissionGuard permission="courses.delete" fallback={<DisabledButton />}>
 *     <DeleteButton />
 *   </PermissionGuard>
 */
export function PermissionGuard({
  permission,
  permissions,
  require = "all",
  adminOnly = false,
  fallback = null,
  children,
}) {
  const { can, canAll, canAny, isAdmin } = usePermission();

  let allowed = false;

  if (adminOnly) {
    allowed = isAdmin;
  } else if (permission) {
    allowed = can(permission);
  } else if (permissions && permissions.length > 0) {
    allowed = require === "any" ? canAny(permissions) : canAll(permissions);
  } else {
    // No guard specified — always render
    allowed = true;
  }

  return allowed ? children : fallback;
}
