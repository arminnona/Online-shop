/**
 * اطلاعات پرداخت که فروشگاه به مشتری می‌گوید (شماره کارت، نام صاحب چک،
 * راهنمای هر روش). عمومی است و در صفحه پرداخت و صفحه سفارش نشان داده می‌شود.
 */

import { useQuery } from "@tanstack/react-query";

import { api } from "@/lib/api/client";

export interface PaymentInfoMethod {
  method: string;
  label: string;
  card_number?: string | null;
  card_holder?: string | null;
  payee?: string | null;
  instructions?: string | null;
}

export const paymentInfoKey = ["shop", "payment-info"] as const;

export function usePaymentInfo() {
  return useQuery({
    queryKey: paymentInfoKey,
    // بسته به گروه مشتری فرق می‌کند؛ کش بلند بعد از ورود/خروج کهنه می‌ماند.
    staleTime: 30_000,
    queryFn: async () =>
      (await api.get<{ methods: PaymentInfoMethod[] }>("/shop/payment-info")).data
        .methods,
  });
}

/** روش‌های پرداخت غیر از اعتبار و برچسبشان، برای تنظیمات ادمین. */
export const PAYMENT_METHOD_LABELS: Record<string, string> = {
  receipt: "فیش بانکی",
  card_transfer: "کارت‌به‌کارت",
  cheque: "چک",
};

/** ۱۶ رقم را به شکل xxxx-xxxx-xxxx-xxxx درمی‌آورد. */
export function formatCardNumber(value: string): string {
  const digits = value.replace(/\D/g, "").slice(0, 16);
  return digits.replace(/(\d{4})(?=\d)/g, "$1-");
}
