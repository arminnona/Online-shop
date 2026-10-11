/**
 * ورود و خروج اکسل محصولات، قیمت‌ها و موجودی.
 *
 * خروجی با fetch و Blob دانلود می‌شود (کوکی احراز هویت همراه می‌رود) تا
 * خطای ۴۰۱ و ۴۰۳ به‌جای صفحه JSON، کنار دکمه نشان داده شود.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/ExcelController.php — docs/SPEC.md بخش ۱۸
 */

import { useMutation, useQueryClient } from "@tanstack/react-query";

import { api } from "@/lib/api/client";

export type ExcelKind = "products" | "prices" | "inventory";

/** مسیر دانلود، برای `DownloadButton` (fetch با Blob، نه لینک مستقیم). */
export function excelExportPath(kind: ExcelKind): string {
  return `/admin/excel/${kind}`;
}

export interface ExcelImportResult {
  created: number;
  updated: number;
  failed: number;
  errors: { row: number; message: string }[];
}

export function useImportExcel(kind: ExcelKind) {
  const queryClient = useQueryClient();

  return useMutation<ExcelImportResult, unknown, { file: File; reason?: string }>({
    mutationFn: async ({ file, reason }) => {
      const body = new FormData();
      body.append("file", file);

      if (reason !== undefined) {
        body.append("reason", reason);
      }

      return (await api.post<ExcelImportResult>(`/admin/excel/${kind}`, body)).data;
    },
    onSuccess: () => {
      // هر سه نوع ممکن است محصول، قیمت یا موجودی را عوض کرده باشند.
      void queryClient.invalidateQueries({ queryKey: ["catalog"] });
      void queryClient.invalidateQueries({ queryKey: ["inventory"] });
      void queryClient.invalidateQueries({ queryKey: ["pricing"] });
    },
  });
}
