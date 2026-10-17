"use client";

import { useState } from "react";

import { inputClass } from "@/components/ui/field";
import { formatNumber, toEnglishDigits, toPersianDigits } from "@/lib/format";
import { TomanSign } from "@/components/ui/money";

/**
 * ورودی مبلغ، به **تومان**.
 *
 * مبالغ در API ریال و عدد صحیح‌اند. ادمین تومان می‌بیند و تومان می‌نویسد،
 * و تبدیل فقط همین‌جا انجام می‌شود — دقیقاً همان‌جا که نمایش است.
 *
 * ورودی با ارقام فارسی و جداکننده هزارگان هم پذیرفته می‌شود، چون ادمین
 * با صفحه‌کلید فارسی تایپ می‌کند.
 *
 * @see docs/ARCHITECTURE.md بخش ۵ — docs/DECISIONS.md تصمیم ۳۰
 */
const RIAL_PER_TOMAN = 10;

export function MoneyInput({
  valueRial,
  onChangeRial,
  id,
  disabled,
  ...aria
}: {
  valueRial: number | null;
  onChangeRial: (rial: number | null) => void;
  id?: string;
  disabled?: boolean;
  "aria-invalid"?: boolean;
  "aria-describedby"?: string;
}) {
  // متن خام ورودی جدا نگه داشته می‌شود تا وقتی کاربر وسط تایپ است،
  // قالب‌بندی دوباره مکان نشانگر را به هم نریزد.
  const [raw, setRaw] = useState<string | null>(null);

  const toman = valueRial === null ? null : Math.round(valueRial / RIAL_PER_TOMAN);

  const display =
    raw ?? (toman === null ? "" : toPersianDigits(formatNumber(toman, false)));

  return (
    <div className="relative">
      <input
        id={id}
        {...aria}
        type="text"
        inputMode="numeric"
        disabled={disabled}
        className={inputClass + " pe-16"}
        value={display}
        onChange={(event) => {
          const text = event.target.value;
          setRaw(text);

          const digits = toEnglishDigits(text).replace(/[^0-9]/g, "");

          onChangeRial(digits === "" ? null : Number(digits) * RIAL_PER_TOMAN);
        }}
        onBlur={() => setRaw(null)}
      />

      <span className="text-ink-muted pointer-events-none absolute inset-y-0 end-3 flex items-center text-sm">
        <TomanSign />
        <span className="sr-only">تومان</span>
      </span>
    </div>
  );
}
