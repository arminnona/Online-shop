"use client";

import { Alert } from "@/components/ui/alert";
import type { ChequeQuote } from "@/lib/api/cart";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";
import { usePaymentMode, type PaymentMode } from "@/lib/payment-mode";

import { Money } from "@/components/ui/money";
/**
 * گزینه‌های خرید اعتباری از روی `cheque` سبد/پرداخت.
 *
 * - `visible`: مشتری اصلاً قیمت چکی می‌بیند و نوع پرداخت معنا دارد (گروه
 *   بدون چک اینجا چیزی نمی‌بیند؛ برایشان چیزی برای انتخاب نیست).
 * - `usable`: گزینه چکی انتخاب‌شدنی است.
 * - `missing`: نام کالاهای بدون قیمت چکی؛ **بی‌صدا به نقدی برنمی‌گردند**،
 *   دلیل نشان داده می‌شود و مشتری خودش تصمیم می‌گیرد.
 *
 * سرور موقع ثبت سفارش دوباره همه را می‌سنجد؛ این فقط راهنمای نمایش است.
 */
export function chequeAvailability(cheque: ChequeQuote | null | undefined) {
  const visible = cheque != null && cheque.reason !== "group_not_allowed";
  const missing =
    cheque?.lines.filter((line) => !line.cheque_available).map((line) => line.name) ?? [];
  const usable =
    visible &&
    cheque.eligible &&
    cheque.cheque_total_rial !== null &&
    cheque.max_portion_rial >= 1;

  return { visible, usable, missing };
}

/** حالت مؤثر: اگر چکی انتخاب شده ولی دیگر ممکن نیست، نقدی. */
export function useEffectivePaymentMode(
  cheque: ChequeQuote | null | undefined,
): [PaymentMode, (mode: PaymentMode) => void] {
  const [mode, setMode] = usePaymentMode();
  const { usable } = chequeAvailability(cheque);

  return [mode === "cheque" && usable ? "cheque" : "cash", setMode];
}

/** دلیل فارسی غیرفعال بودن خرید اعتباری (یا null اگر دلیلی نیست). */
export function ChequeReasonNote({ cheque }: { cheque: ChequeQuote }) {
  const { missing } = chequeAvailability(cheque);

  if (cheque.reason === "bounced_unsettled") {
    return (
      <Alert tone="warning">
        به‌دلیل چک برگشتی تسویه‌نشده، خرید اعتباری برای شما غیرفعال است. پس از تسویه بدهی
        فعال می‌شود.
      </Alert>
    );
  }

  if (cheque.reason === "no_limit") {
    return (
      <Alert tone="warning">
        {cheque.limit_rial > 0 ? "سقف چک شما تمام شده است." : "سقف چک ندارید."} سقف
        باقی‌مانده: <Money rial={cheque.available_limit_rial} />
      </Alert>
    );
  }

  if (missing.length > 0 && cheque.eligible) {
    return (
      <Alert tone="info">
        <p>این کالاها قیمت چکی ندارند و خرید اعتباری برای سبد فعلی ممکن نیست:</p>
        <ul className="mt-1 list-inside list-disc">
          {missing.map((name) => (
            <li key={name}>{name}</li>
          ))}
        </ul>
        <p className="mt-1">برای خرید اعتباری آن‌ها را از سبد حذف کنید.</p>
      </Alert>
    );
  }

  return null;
}

/**
 * انتخاب نقدی / چکی.
 */
export function PaymentModeSwitch({
  cheque,
  showHints = true,
  bare = false,
}: {
  cheque: ChequeQuote | null | undefined;
  /** توضیح سقف و سررسید زیر انتخاب؛ در صفحه پرداخت خاموش است. */
  showHints?: boolean;
  /** بدون قاب کارت: وقتی داخل کارت بزرگ‌تری (سبد) می‌نشیند. */
  bare?: boolean;
}) {
  const { visible, usable } = chequeAvailability(cheque);
  const [mode, setMode] = useEffectivePaymentMode(cheque);

  if (!visible || cheque == null) return null;

  const options: { value: PaymentMode; label: string; disabled: boolean }[] = [
    { value: "cash", label: "نقدی", disabled: false },
    { value: "cheque", label: "چکی", disabled: !usable },
  ];

  return (
    <div className={cn("space-y-3", !bare && "glass-card rounded-3xl p-4")}>
      <h2 className="font-bold">نوع پرداخت</h2>

      <div role="radiogroup" aria-label="نوع پرداخت" className="grid grid-cols-2 gap-2">
        {options.map((option) => {
          const on = mode === option.value;

          return (
            <button
              key={option.value}
              type="button"
              role="radio"
              aria-checked={on}
              disabled={option.disabled}
              onClick={() => setMode(option.value)}
              className={cn(
                "rounded-2xl border px-3 py-2.5 text-sm font-medium transition disabled:cursor-not-allowed disabled:opacity-50",
                on
                  ? "border-brand bg-brand-tint text-brand-fg"
                  : "border-line hover:border-brand/40 hover:bg-page-tint",
              )}
            >
              {option.label}
            </button>
          );
        })}
      </div>

      {usable ? (
        showHints && (
          <ul className="text-ink-muted space-y-1 text-xs leading-6">
            <li>
              سقف باقی‌مانده چک شما:{" "}
              <span className="text-ink font-medium" data-numeric>
                <Money rial={cheque.available_limit_rial} />
              </span>
            </li>
            {cheque.max_cheque_days !== null && (
              <li>
                مدت چک این سبد تا {toPersianDigits(cheque.max_cheque_days)} روز است
                (میانگین سقف کالاها به نسبت مبلغ)؛ با انتخاب «چکی»، مدت را روی نمودار
                انتخاب کنید.
              </li>
            )}
          </ul>
        )
      ) : (
        <ChequeReasonNote cheque={cheque} />
      )}
    </div>
  );
}
