/**
 * لاگ تغییرات — SPEC بخش ۱۷.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/ActivityLogController.php
 */

import { useQuery } from "@tanstack/react-query";

import { api, type ApiMeta } from "@/lib/api/client";

export interface ActivityRow {
  id: number;
  created_at: string | null;
  log_name: string | null;
  description: string | null;
  event: string | null;
  subject_type: string | null;
  subject_id: number | null;
  causer_name: string | null;
  request_ip: string | null;
  before: Record<string, unknown> | null;
  after: Record<string, unknown> | null;
}

export interface ActivityFilters {
  logName?: string;
  page?: number;
}

export function useActivityLog(filters: ActivityFilters) {
  return useQuery({
    queryKey: ["activity-log", filters],
    queryFn: async () => {
      const result = await api.get<ActivityRow[]>("/admin/activity-log", {
        query: { log_name: filters.logName, page: filters.page },
      });

      return {
        rows: result.data,
        meta: result.meta ?? ({} as ApiMeta),
        logNames: (result.meta?.log_names ?? []) as string[],
      };
    },
  });
}
