"use client";

import { Alert } from "@/components/ui/alert";
import { errorMessage } from "@/lib/api/errors";
import { useAccountLoyalty } from "@/lib/api/loyalty-account";
import { formatToman, toPersianDigits } from "@/lib/format";

/**
 * سطح و امتیاز مشتری، پیشرفت تا سطح بعد و سقف چک.
 *
 * همه عددها از سرور می‌آیند؛ فقط درصد نوار پیشرفت اینجا از دو عدد
 * سرور درمی‌آید (نمایشی، ذخیره نمی‌شود).
 */
export function LoyaltyCard() {
  const loyalty = useAccountLoyalty();

  if (loyalty.isLoading) {
    return <div className="skeleton h-44 rounded-3xl" aria-hidden />;
  }

  if (loyalty.isError) {
    return <Alert tone="error">{errorMessage(loyalty.error)}</Alert>;
  }

  const data = loyalty.data;

  if (data === undefined) return null;

  const next = data.next_level;
  const span = next === null ? 0 : next.min_points - data.level.min_points;
  const percent =
    next === null || span <= 0
      ? 100
      : Math.min(100, Math.max(0, ((data.points - data.level.min_points) / span) * 100));
  const remaining = next === null ? 0 : Math.max(0, next.min_points - data.points);

  // گروهی که چک ندارد، بخش چک برایش بی‌معناست.
  const showCheque = data.reason !== "group_not_allowed";

  return (
    <section className="glass-card space-y-4 rounded-3xl p-4 sm:p-5">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="font-bold">
          سطح شما: <span className="text-brand-fg">{data.level.name}</span>
        </h2>
        <span className="text-ink-muted text-sm">
          امتیاز:{" "}
          <span className="text-ink font-bold" data-numeric>
            {toPersianDigits(data.points)}
          </span>
        </span>
      </div>

      <div className="space-y-1.5">
        <div
          className="bg-page-tint h-2.5 overflow-hidden rounded-full"
          role="progressbar"
          aria-label="پیشرفت تا سطح بعد"
          aria-valuemin={0}
          aria-valuemax={100}
          aria-valuenow={Math.round(percent)}
        >
          <div
            className="bg-brand h-full rounded-full"
            style={{ width: `${percent}%` }}
          />
        </div>

        <p className="text-ink-muted text-xs">
          {next === null
            ? "شما در بالاترین سطح هستید."
            : `${toPersianDigits(remaining)} امتیاز تا سطح «${next.name}» (${toPersianDigits(next.min_points)} امتیاز)`}
        </p>
      </div>

      {showCheque && (
        <div className="border-line space-y-3 border-t pt-4">
          <h3 className="text-sm font-bold">سقف چک</h3>

          <dl className="grid grid-cols-3 gap-2 text-center text-sm">
            <Cell label="کل سقف" rial={data.cheque_limit_rial} />
            <Cell label="مصرف‌شده" rial={data.cheque_used_rial} />
            <Cell label="باقی‌مانده" rial={data.cheque_available_rial} strong />
          </dl>

          {data.reason === "bounced_unsettled" && (
            <Alert tone="warning">
              به‌دلیل چک برگشتی تسویه‌نشده، خرید چکی برای شما غیرفعال است. پس از تسویه
              بدهی فعال می‌شود.
            </Alert>
          )}

          {data.reason === "no_limit" && (
            <Alert tone="info">
              {data.cheque_limit_rial > 0 ? "سقف چک شما تمام شده است." : "سقف چک ندارید."}{" "}
              با آزاد شدن چک‌ها یا رسیدن به سطح بعد، سقف باقی‌مانده بیشتر می‌شود.
            </Alert>
          )}
        </div>
      )}
    </section>
  );
}

function Cell({
  label,
  rial,
  strong = false,
}: {
  label: string;
  rial: number;
  strong?: boolean;
}) {
  return (
    <div className="bg-page-tint rounded-2xl px-2 py-2.5">
      <dt className="text-ink-muted text-xs">{label}</dt>
      <dd className={strong ? "text-brand-fg font-bold" : "font-medium"} data-numeric>
        {formatToman(rial)}
      </dd>
    </div>
  );
}
