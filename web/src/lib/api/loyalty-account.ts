/**
 * سطح، امتیاز و سقف چک مشتری (فقط خواندنی).
 *
 * @see api/app/Http/Controllers/Api/V1/Account/LoyaltyController.php
 * @see docs/LOYALTY_PLAN.md فاز ۵
 */

import { useQuery } from "@tanstack/react-query";

import { api } from "@/lib/api/client";

export interface AccountLoyalty {
  level: { name: string; min_points: number };
  /** null یعنی بالاترین سطح. */
  next_level: { name: string; min_points: number } | null;
  points: number;
  cheque_limit_rial: number;
  cheque_used_rial: number;
  cheque_available_rial: number;
  eligible: boolean;
  reason: "group_not_allowed" | "bounced_unsettled" | "no_limit" | null;
  reason_label: string | null;
}

export const loyaltyKeys = {
  mine: ["account", "loyalty"] as const,
};

export function useAccountLoyalty() {
  return useQuery({
    queryKey: loyaltyKeys.mine,
    queryFn: async () => (await api.get<AccountLoyalty>("/account/loyalty")).data,
  });
}
