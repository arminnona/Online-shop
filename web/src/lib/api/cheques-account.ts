/**
 * چک‌های مشتری و سررسیدشان.
 *
 * @see api/app/Http/Controllers/Api/V1/Account/ChequeController.php
 */

import { useQuery } from "@tanstack/react-query";

import { api } from "@/lib/api/client";

export interface MyCheque {
  id: number;
  order_id: number;
  order_number: string | null;
  amount_rial: number;
  bank: string | null;
  number: string | null;
  due_date: string | null;
  /** روزهای مانده تا سررسید؛ منفی یعنی گذشته. سرور حسابش می‌کند. */
  days_left: number | null;
  status: string | null;
  status_label: string | null;
  /** هنوز نقد نشده و کاری در انتظارش است. */
  is_open: boolean;
}

export interface MyChequesSummary {
  open_count: number;
  open_rial: number;
  overdue_count: number;
  next_due_date: string | null;
}

export const chequeKeys = {
  mine: ["account", "cheques"] as const,
};

export function useMyCheques() {
  return useQuery({
    queryKey: chequeKeys.mine,
    queryFn: async () =>
      (
        await api.get<{ cheques: MyCheque[]; summary: MyChequesSummary }>(
          "/account/cheques",
        )
      ).data,
  });
}
