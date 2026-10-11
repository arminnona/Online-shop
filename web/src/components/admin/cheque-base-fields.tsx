"use client";

import { Field, inputClass } from "@/components/ui/field";
import { MoneyInput } from "@/components/ui/money-input";
import { toEnglishDigits } from "@/lib/format";

/**
 * قیمت پایه چکی و حداکثر مدت چک.
 *
 * هر دو با هم می‌آیند یا با هم خالی‌اند (قاعده سرور). خالی یعنی «قیمت چکی
 * ندارد»: کالا در حالت چکی قابل خرید نیست.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۲ — api/app/Http/Requests/Admin/PricingRequest.php
 */
export function ChequeBaseFields({
  priceRial,
  days,
  onPriceChange,
  onDaysChange,
  priceError,
  daysError,
}: {
  priceRial: number | null;
  days: number | null;
  onPriceChange: (rial: number | null) => void;
  onDaysChange: (days: number | null) => void;
  priceError?: string;
  daysError?: string;
}) {
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      <Field
        label="قیمت چکی"
        hint="قیمت پایه برای خرید چکی (شامل مالیات). خالی یعنی این کالا قیمت چکی ندارد و با چک خریده نمی‌شود."
        error={priceError}
      >
        {(props) => (
          <MoneyInput {...props} valueRial={priceRial} onChangeRial={onPriceChange} />
        )}
      </Field>

      <Field
        label="حداکثر مدت چک (روز)"
        hint="بین ۱ تا ۳۶۵ روز؛ همراه قیمت چکی لازم است."
        error={daysError}
      >
        {(props) => (
          <input
            {...props}
            type="text"
            inputMode="numeric"
            dir="ltr"
            className={inputClass}
            placeholder="—"
            value={days ?? ""}
            onChange={(event) => {
              const digits = toEnglishDigits(event.target.value).replace(/\D/g, "");
              onDaysChange(digits === "" ? null : Number(digits));
            }}
          />
        )}
      </Field>
    </div>
  );
}

/** پیام خطای کلاینت برای جفت قیمت و مدت چک؛ بدون خطا → undefined. */
export function chequeBaseError(
  priceRial: number | null,
  days: number | null,
): string | undefined {
  if ((priceRial === null) !== (days === null)) {
    return "قیمت چکی و حداکثر مدت چک باید با هم وارد شوند یا هر دو خالی بمانند.";
  }

  if (days !== null && (days < 1 || days > 365)) {
    return "حداکثر مدت چک باید بین ۱ تا ۳۶۵ روز باشد.";
  }

  return undefined;
}
