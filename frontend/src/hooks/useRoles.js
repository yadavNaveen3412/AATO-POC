import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { notifications } from "@mantine/notifications";
import RolesService from "../services/roles.service";

// ── Query Keys ─────────────────────────────────────────────────────────
export const ROLES_KEYS = {
  all: ["roles"],
  detail: (id) => ["roles", id],
  workflows: ["workflows"],
};

// ── Queries ────────────────────────────────────────────────────────────

/** Fetch all roles */
export function useRoles() {
  return useQuery({
    queryKey: ROLES_KEYS.all,
    queryFn: RolesService.getAll,
  });
}

/** Fetch a single role by id */
export function useRole(id) {
  return useQuery({
    queryKey: ROLES_KEYS.detail(id),
    queryFn: () => RolesService.getById(id),
  });
}

/** Fetch all workflow definitions with stages (used in role builder) */
export function useWorkflows() {
  return useQuery({
    queryKey: ROLES_KEYS.workflows,
    queryFn: RolesService.getWorkflows,
  });
}

// ── Mutations ──────────────────────────────────────────────────────────

/** Create a new role */
export function useCreateRole() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: RolesService.create,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ROLES_KEYS.all });
      notifications.show({
        title: "Role created",
        message: "The new role has been saved.",
        color: "green",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to create role",
        message: err.message,
        color: "red",
      });
    },
  });
}

/** Update an existing role */
export function useUpdateRole() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, ...payload }) => RolesService.update(id, payload),
    onSuccess: (_, { id }) => {
      qc.invalidateQueries({ queryKey: ROLES_KEYS.all });
      qc.invalidateQueries({ queryKey: ROLES_KEYS.detail(id) });
      notifications.show({
        title: "Role updated",
        message: "Changes have been saved.",
        color: "green",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to update role",
        message: err.message,
        color: "red",
      });
    },
  });
}

/** Delete a role */
export function useDeleteRole() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: RolesService.delete,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ROLES_KEYS.all });
      notifications.show({
        title: "Role deleted",
        message: "The role has been removed.",
        color: "orange",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to delete role",
        message: err.message,
        color: "red",
      });
    },
  });
}
