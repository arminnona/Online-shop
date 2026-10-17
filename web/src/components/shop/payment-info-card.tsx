"use client";

import { useState } from "react";

import { usePaymentInfo, type PaymentInfoMethod } from "@/lib/api/payment-info";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/** دکمه کپی؛ اگر clipboard در دسترس نبود، بی‌صدا هیچ نمی‌کند. */
export function CopyButton({ text, label = "کپی" }: { text: string; label?: string }) {
  const [done, setDone] = useState(false);

  return (
    <button
      type="button"
      className="border-line hover:bg-page-tint rounded-lg border px-2 py-0.5 text-xs"
      onClick={async () => {
        try {
          await navigator.clipboard.writeText(text);
          setDone(true);
          setTimeout(() => setDone(false), 1500);
        } catch {
          // دسترسی به clipboard داده نشد
        }
      }}
    >
      {done ? "کپی شد" : label}
    </button>
  );
}

/** متن اطلاعات پرداخت یک روش؛ null اگر چیزی برای گفتن نباشد. */
export function PaymentInfoBody({ info }: { info: PaymentInfoMethod }) {
  const card = info.card_number?.replace(/\D/g, "") ?? "";

  if (!card && !info.payee && !info.instructions) return null;

  return (
    <div className="space-y-1.5 text-sm leading-7">
      {card !== "" && (
        <div className="flex flex-wrap items-center gap-2">
          <span className="text-ink-muted">شماره کارت:</span>
          <span className="font-bold tracking-wider" dir="ltr" data-numeric>
            {toPersianDigits(card.replace(/(\d{4})(?=\d)/g, "$1-"))}
          </span>
          <CopyButton text={card} />
          {info.card_holder && (
            <span className="text-ink-muted">به نام {info.card_holder}</span>
          )}
        </div>
      )}

      {info.payee && (
        <p>
          <span className="text-ink-muted">چک به نام: </span>
          <span className="font-medium">{info.payee}</span>
        </p>
      )}

      {info.instructions && (
        <p className="text-ink-muted whitespace-pre-line">{info.instructions}</p>
      )}
    </div>
  );
}

/**
 * کارت اطلاعات پرداخت.
 *
 * `method` اگر داده شود فقط همان روش نشان داده می‌شود، وگرنه همه روش‌ها.
 */
export function PaymentInfoCard({
  method,
  allowedMethods,
  amounts,
  title = "اطلاعات پرداخت",
  className,
}: {
  method?: string;
  /** اگر داده شود، فقط همین روش‌ها نشان داده می‌شوند (مثلاً بدون چک برای گروه بی‌چک). */
  allowedMethods?: string[];
  /** مبلغ هر روش (مثلاً سفارش ترکیبی: «مبلغ نقدی» و «مبلغ چک») کنار برچسبش. */
  amounts?: Record<string, { title: string; rial: number }>;
  title?: string;
  className?: string;
}) {
  const info = usePaymentInfo();

  if (info.data === undefined) return null;

  const shown = info.data.filter(
    (one) =>
      (method === undefined || one.method === method) &&
      (allowedMethods === undefined || allowedMethods.includes(one.method)) &&
      (one.card_number || one.payee || one.instructions),
  );

  if (shown.length === 0) return null;

  return (
    <div className={cn("bg-brand-tint space-y-3 rounded-2xl p-3.5", className)}>
      <h4 className="text-sm font-bold">{title}</h4>

      {shown.map((one) => (
        <div key={one.method} className="space-y-1">
          {method === undefined && (
            <p className="text-xs font-medium">
              {one.label}
              {amounts?.[one.method] !== undefined && (
                <>
                  {" — "}
                  {amounts[one.method].title}:{" "}
                  <span data-numeric>
                    <Money rial={amounts[one.method].rial} />
                  </span>
                </>
              )}
            </p>
          )}
          <PaymentInfoBody info={one} />
        </div>
      ))}
    </div>
  );
}
