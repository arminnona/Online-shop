/**
 * کاربران کارمند و نقش‌ها — SPEC بخش ۱۷.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/UserController.php
 * @see api/app/Http/Controllers/Api/V1/Admin/RoleController.php
 */

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api, type ApiMeta } from "@/lib/api/client";

/* ─── کاربران ─────────────────────────────────────────────────────────── */

export interface StaffUser {
  id: number;
  name: string;
  mobile: string;
  username: string | null;
  is_active: boolean;
  roles: string[];
  last_login_at: string | null;
}

export interface StaffUserInput {
  name?: string;
  mobile?: string;
  username?: string | null;
  password?: string;
  is_active?: boolean;
  roles?: string[];
}

export function useStaffUsers(filters: { search?: string; page?: number }) {
  return useQuery({
    queryKey: ["users", "list", filters],
    queryFn: async () => {
      const result = await api.get<StaffUser[]>("/admin/users", {
        query: { q: filters.search, page: filters.page },
      });

      return { rows: result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export function useRoleOptions() {
  return useQuery({
    queryKey: ["users", "role-options"],
    queryFn: async () =>
      (await api.get<{ id: number; name: string }[]>("/admin/users/role-options")).data,
  });
}

function useUserMutation<TInput, TOutput>(
  mutationFn: (input: TInput) => Promise<TOutput>,
) {
  const queryClient = useQueryClient();

  return useMutation<TOutput, unknown, TInput>({
    mutationFn,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["users"] });
    },
  });
}

export function useSaveStaffUser() {
  return useUserMutation<{ id: number | null; input: StaffUserInput }, StaffUser>(
    async ({ id, input }) =>
      (
        await (id === null
          ? api.post<{ user: StaffUser }>("/admin/users", input)
          : api.put<{ user: StaffUser }>(`/admin/users/${id}`, input))
      ).data.user,
  );
}

export function useDeactivateStaffUser() {
  return useUserMutation<number, StaffUser>(
    async (id) => (await api.delete<{ user: StaffUser }>(`/admin/users/${id}`)).data.user,
  );
}

/* ─── نقش‌ها ──────────────────────────────────────────────────────────── */

export interface Role {
  id: number;
  name: string;
  label: string;
  is_super_admin: boolean;
  permissions: string[];
  users_count: number;
}

export function useRoles() {
  return useQuery({
    queryKey: ["roles"],
    queryFn: async () => {
      const result = await api.get<Role[]>("/admin/roles");

      return {
        roles: result.data,
        allPermissions: (result.meta?.all_permissions ?? {}) as Record<
          string,
          Record<string, string>
        >,
      };
    },
  });
}

function useRoleMutation<TInput, TOutput>(
  mutationFn: (input: TInput) => Promise<TOutput>,
) {
  const queryClient = useQueryClient();

  return useMutation<TOutput, unknown, TInput>({
    mutationFn,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["roles"] });
    },
  });
}

export function useCreateRole() {
  return useRoleMutation<{ name: string; permissions: string[] }, Role>(
    async (input) => (await api.post<{ role: Role }>("/admin/roles", input)).data.role,
  );
}

export function useUpdateRolePermissions() {
  return useRoleMutation<{ id: number; permissions: string[] }, Role>(
    async ({ id, permissions }) =>
      (await api.put<{ role: Role }>(`/admin/roles/${id}`, { permissions })).data.role,
  );
}

export function useDeleteRole() {
  return useRoleMutation<number, void>(async (id) => {
    await api.delete(`/admin/roles/${id}`);
  });
}
