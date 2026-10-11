"use client";

import { Field } from "@/components/ui/field";
import { JalaliDatePicker } from "@/components/ui/jalali-date-picker";
import { formatJalaliIso, jalaliIsoToGregorianIso, todayJalali } from "@/lib/jalali";

/** امروز به‌صورت «YYYY-MM-DD» شمسی، مقدار پیش‌فرض تاریخ برگشت. */
export function todayJalaliIso(): string {
  return formatJalaliIso(todayJalali());
}

/**
 * تاریخ برگشت را بررسی می‌کند و به میلادی تبدیل می‌کند؛ خطا → پیام فارسی.
 * ترتیب رشته‌های «YYYY-MM-DD» با ترتیب تاریخ یکی است، پس مقایسه مستقیم است.
 */
export function checkBounceDate(
  value: string,
): { ok: true; gregorian: string } | { ok: false; message: string } {
  const gregorian = jalaliIsoToGregorianIso(value);

  if (gregorian === null) return { ok: false, message: "تاریخ برگشت را انتخاب کنید." };
  if (value > todayJalaliIso()) {
    return { ok: false, message: "تاریخ برگشت نمی‌تواند در آینده باشد." };
  }

  return { ok: true, gregorian };
}

/**
 * انتخاب تاریخ برگشت چک. جریمه روزانه امتیاز از همین تاریخ شروع می‌شود و
 * تا تسویه بدهی ادامه دارد (docs/LOYALTY_PLAN.md فاز ۴).
 */
export function BounceDateField({
  value,
  onChange,
  error,
}: {
  value: string;
  onChange: (value: string) => void;
  error?: string;
}) {
  return (
    <div className="space-y-3">
      <Field label="تاریخ برگشت چک" required error={error}>
        {(props) => <JalaliDatePicker {...props} value={value} onChange={onChange} />}
      </Field>

      <p className="text-ink-muted text-xs leading-5">
        از این تاریخ، هر روز تا تسویه بدهی این چک، امتیاز منفی (جریمه) برای مشتری ثبت
        می‌شود و تا آن زمان از خرید چکی محروم است. تاریخ را می‌توانید بعداً ویرایش کنید.
      </p>
    </div>
  );
}
