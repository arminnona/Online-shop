"use client";

import Link from "next/link";

import { IconArrowLeft } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { errorMessage } from "@/lib/api/errors";
import { useAccountLoyalty } from "@/lib/api/loyalty-account";
import { toPersianDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * سطح و امتیاز مشتری، پیشرفت تا پلهٔ بعد و سقف چک.
 *
 * **فاصله تا پلهٔ بعد به ریالِ خرید نوشته می‌شود و نه فقط به امتیاز.**
 * «۴۰ امتیاز مانده» عددی است که مشتری نمی‌تواند با آن کاری کند؛ «۴
 * میلیون تومان خرید دیگر» همان حرف است به زبانی که تصمیم‌پذیر است.
 * تبدیلش در سرور انجام می‌شود تا این صفحه و صفحهٔ شرایط دو عدد متفاوت
 * نگویند.
 *
 * **متن «چرا نمی‌توانم» هم از سرور می‌آید.** سه دلیلِ متفاوت وجود دارد
 * (گروه، چک برگشتی، سقف پر) و هر کدام راه‌حل خودش را دارد؛ نوشتنشان در
 * فرانت یعنی هر صفحه‌ای یک جور بگوید و با اضافه شدن دلیل چهارم، یکی‌شان
 * جا بماند.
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
            className="bg-brand h-full rounded-full transition-[width] duration-500"
            style={{ width: `${percent}%` }}
          />
        </div>

        {next === null ? (
          <p className="text-ink-muted text-xs">شما در بالاترین سطح هستید.</p>
        ) : (
          <p className="text-ink-muted text-xs leading-5">
            {next.purchase_to_go_rial === null ? (
              <>
                {toPersianDigits(next.points_to_go)} امتیاز تا سطح «{next.name}»
              </>
            ) : (
              <>
                حدود{" "}
                <b className="text-ink" data-numeric>
                  <Money rial={next.purchase_to_go_rial} />
                </b>{" "}
                خرید دیگر تا سطح «{next.name}»
                {next.cheque_limit_rial > 0 && (
                  <>
                    {" "}
                    — سقف چک <Money rial={next.cheque_limit_rial} />
                  </>
                )}
              </>
            )}
          </p>
        )}
      </div>

      {showCheque && (
        <div className="border-line space-y-3 border-t pt-4">
          <div className="flex items-baseline justify-between gap-2">
            <h3 className="text-sm font-bold">سقف چک</h3>
            <Link
              href="/cheque/terms"
              className="text-brand-fg flex items-center gap-1 text-xs hover:gap-1.5"
            >
              شرایط و محاسبه
              <IconArrowLeft className="size-3.5" />
            </Link>
          </div>

          <dl className="grid grid-cols-3 gap-2 text-center text-sm">
            <Cell label="کل سقف" rial={data.cheque_limit_rial} />
            <Cell label="مصرف‌شده" rial={data.cheque_used_rial} />
            <Cell label="باقی‌مانده" rial={data.cheque_available_rial} strong />
          </dl>

          {data.reason !== null && (
            <Alert tone={data.reason === "bounced_unsettled" ? "warning" : "info"}>
              <p className="leading-7">
                <b>{data.reason_label}</b>
                {data.reason_hint !== null && <> {data.reason_hint}</>}
              </p>

              {data.reason === "bounced_unsettled" ? (
                <Link
                  href="/account/cheques"
                  className="text-brand-fg mt-2 inline-flex items-center gap-1 text-sm font-medium hover:gap-1.5"
                >
                  دیدن چک‌های من
                  <IconArrowLeft className="size-3.5" />
                </Link>
              ) : (
                data.reason_terms_help && (
                  <Link
                    href="/cheque/terms"
                    className="text-brand-fg mt-2 inline-flex items-center gap-1 text-sm font-medium hover:gap-1.5"
                  >
                    دیدن پله‌ها و محاسبه
                    <IconArrowLeft className="size-3.5" />
                  </Link>
                )
              )}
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
        <Money rial={rial} />
      </dd>
    </div>
  );
}
