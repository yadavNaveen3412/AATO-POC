import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { notifications } from "@mantine/notifications";
import UsersService from "../services/users.service";

// ── Query Keys ─────────────────────────────────────────────────────────
export const USERS_KEYS = {
  all: ["users"],
  detail: (id) => ["users", id],
  matrix: (id) => ["permissions", "matrix", "user", id],
};

// ── Queries ────────────────────────────────────────────────────────────

export function useUsers() {
  return useQuery({
    queryKey: USERS_KEYS.all,
    queryFn: UsersService.getAll,
  });
}

export function useUser(id) {
  return useQuery({
    queryKey: USERS_KEYS.detail(id),
    queryFn: () => UsersService.getById(id),
    enabled: !!id,
  });
}

// ── Mutations ──────────────────────────────────────────────────────────

export function useCreateUser() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: UsersService.create,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: USERS_KEYS.all });
      notifications.show({
        title: "User created",
        message: "The new user account has been created.",
        color: "green",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to create user",
        message: err.message,
        color: "red",
      });
    },
  });
}

export function useUpdateUser() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, ...payload }) => UsersService.update(id, payload),
    onSuccess: (_, { id }) => {
      qc.invalidateQueries({ queryKey: USERS_KEYS.all });
      qc.invalidateQueries({ queryKey: USERS_KEYS.detail(id) });
      notifications.show({
        title: "User updated",
        message: "User details have been saved.",
        color: "green",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to update user",
        message: err.message,
        color: "red",
      });
    },
  });
}

export function useDeleteUser() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: UsersService.delete,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: USERS_KEYS.all });
      notifications.show({
        title: "User deleted",
        message: "The user has been removed.",
        color: "orange",
      });
    },
    onError: (err) => {
      notifications.show({
        title: "Failed to delete user",
        message: err.message,
        color: "red",
      });
    },
  });
}

export function usePermissionOverride() {
  const qc = useQueryClient();

  return useMutation({
    mutationFn: ({ id, ...payload }) =>
      UsersService.permissionOverride(id, payload),

    onSuccess: (_, { id }) => {
      qc.invalidateQueries({ queryKey: USERS_KEYS.all });
      qc.invalidateQueries({ queryKey: USERS_KEYS.detail(id) });
      qc.invalidateQueries({ queryKey: USERS_KEYS.matrix(id) });

      notifications.show({
        title: "Permission overrides updated",
        message: "User permission overrides have been saved.",
        color: "green",
      });
    },

    onError: (err) => {
      notifications.show({
        title: "Failed to update permission overrides",
        message: err.message,
        color: "red",
      });
    },
  });
}
