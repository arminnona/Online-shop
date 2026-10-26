/**
 * پنل شریک — فقط داده خود شریکِ واردشده؛ API شریک را از حساب پیدا می‌کند.
 *
 * @see api/app/Http/Controllers/Api/V1/Partner/PartnerController.php
 */

import { useQuery } from "@tanstack/react-query";

import { api } from "@/lib/api/client";
import type { DateRange, PartnerProfitDetail } from "@/lib/api/reports";

export interface PartnerSettlement {
  id: number;
  created_at: string;
  amount_rial: number;
  method: string | null;
  reference: string | null;
}

export function usePartnerStatement(range: DateRange, enabled = true) {
  return useQuery({
    enabled,
    queryKey: ["partner", "statement", range],
    queryFn: async () =>
      (
        await api.get<PartnerProfitDetail>("/partner/statement", {
          query: { from: range.from, to: range.to },
        })
      ).data,
    retry: false,
  });
}

export function usePartnerSettlements(enabled = true) {
  return useQuery({
    enabled,
    queryKey: ["partner", "settlements"],
    queryFn: async () =>
      (await api.get<PartnerSettlement[]>("/partner/settlements")).data,
    retry: false,
  });
}
