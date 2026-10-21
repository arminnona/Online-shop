/**
 * «میز چک»: چک‌های تأییدشده‌ی نقدنشده، به ترتیب سررسید.
 *
 * تغییر وضعیت چک (به بانک رفت، پاس شد، برگشت) همان `useUpdateChequeStatus`
 * پنل سفارش است؛ اینجا فقط فهرست می‌آید.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/ChequeController.php
 */

import { useQuery } from "@tanstack/react-query";

import { api, type ApiMeta } from "@/lib/api/client";
import type { ChequeReview } from "@/components/admin/cheque-review";
import type { ChequeStatus } from "@/lib/api/orders";

export type ChequeBucket =
  "review" | "all" | "overdue" | "today" | "week" | "later" | "bounced";

export interface ChequeRow {
  id: number;
  order_id: number;
  order_number: string;
  order_stage: string;
  order_stage_label: string;
  customer_name: string;
  customer_mobile: string;

  amount_rial: number;
  cheque_number: string | null;
  cheque_sayad_id: string | null;
  cheque_bank: string | null;
  cheque_due_date: string | null;
  /** منفی = گذشته. */
  days_to_due: number | null;

  cheque_status: ChequeStatus | null;
  cheque_status_label: string | null;
  next_statuses: ChequeStatus[];
  bounced_at: string | null;
  order_outstanding_rial: number;
  /** با پاس شدن همین چک، سفارش تحویل‌شده خودکار بسته می‌شود. */
  will_close_order: boolean;

  document_url: string | null;
  document_thumb_url: string | null;

  /** وضعیت بررسی پرداخت: pending | approved | rejected */
  status?: string;
  /** مرحله‌ها و خط زمانی تصمیم‌ها */
  review?: ChequeReview;
}

export interface ChequeSummary {
  count: number;
  total_rial: number;
}

export interface ChequesMeta extends ApiMeta {
  summary?: Record<ChequeBucket, ChequeSummary>;
}

export const chequeKeys = { all: ["admin", "cheques"] as const };

export function useCheques(
  bucket: ChequeBucket,
  search: string,
  page = 1,
  enabled = true,
) {
  return useQuery({
    enabled,
    queryKey: [...chequeKeys.all, bucket, search, page],
    queryFn: async () => {
      const result = await api.get<ChequeRow[]>("/admin/cheques", {
        query: { bucket, search, page },
      });

      return { rows: result.data, meta: (result.meta ?? {}) as ChequesMeta };
    },
  });
}
