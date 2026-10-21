"use client";

import { IconWallet } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { useWallet, type CreditEntryRow } from "@/lib/api/account";
import { errorMessage } from "@/lib/api/errors";
import { formatBasisPoints, formatJalaliShort } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * اعتبار هدیه.
 *
 * **دو عدد جدا، و این عمدی است:** «قابل استفاده» و «در انتظار». جمع
 * کردنشان در یک عدد به مشتری وعده پولی می‌دهد که هنوز نمی‌تواند خرج
 * کند — اعتبار خرید تا بسته شدن سفارش باز نمی‌شود (ACCOUNTING بخش ۶).
 *
 * مانده **جمع زده می‌شود و ذخیره نمی‌شود** (تصمیم ۴۸)، پس همیشه با
 * دفتری که زیرش است جور است.
 *
 * مصرف اعتبار از صفحه خود سفارش انجام می‌شود («اعتبار» کنار فیش و
 * چک، در فرم پرداخت) و نه اینجا — این صفحه فقط مانده و دفتر را نشان
 * می‌دهد، چون مصرف بدون یک سفارش مشخص برای پرداخت معنا ندارد.
 *
 * @see docs/SPEC.md بخش ۱۵ — docs/ACCOUNTING.md بخش ۶
 */
export default function CreditPage() {
  const wallet = useWallet();

  if (wallet.isLoading) {
    return (
      <div className="space-y-3" aria-hidden>
        <div className="skeleton h-36 rounded-4xl" />
        <div className="skeleton h-48 rounded-3xl" />
      </div>
    );
  }

  if (wallet.isError) {
    return <Alert tone="error">{errorMessage(wallet.error)}</Alert>;
  }

  const data = wallet.data;

  return (
    <div className="space-y-6">
      {/*
        کارت اصلی کیف: عدد «قابل استفاده» بزرگ و تنها می‌ماند. دو عدد
        دیگر زیرش و کوچک‌ترند، چون جنسشان فرق دارد — یکی پولی است که
        هست، دوتای دیگر وعده و نرخ‌اند.
      */}
      <section className="brand-wash relative overflow-hidden rounded-3xl p-6 text-white sm:p-8">
        <div
          aria-hidden
          className="absolute -end-12 -top-16 size-56 rounded-full bg-white/10 blur-3xl"
        />

        <div className="relative space-y-5">
          <div className="flex items-center gap-2 text-sm text-white/85">
            <IconWallet className="size-4.5" />
            اعتبار هدیهٔ قابل استفاده
          </div>

          <p className="text-2xl leading-tight font-bold sm:text-4xl" data-numeric>
            <Money rial={data?.available_rial ?? 0} />
          </p>

          <dl className="flex flex-wrap gap-x-8 gap-y-3 border-t-2 border-white/10 pt-4 text-sm">
            <div>
              <dt className="text-xs text-white/70">در انتظار</dt>
              <dd className="font-bold" data-numeric>
                <Money rial={data?.pending_rial ?? 0} />
              </dd>
            </div>

            <div>
              <dt className="text-xs text-white/70">نرخ اعتبار هدیهٔ شما</dt>
              <dd className="font-bold" data-numeric>
                {formatBasisPoints(data?.rate_bp ?? 0)}
              </dd>
            </div>
          </dl>

          <p className="text-xs leading-6 text-white/70">
            اعتبار «در انتظار» پس از بسته شدن سفارش باز می‌شود.
          </p>
        </div>
      </section>

      <section className="space-y-2">
        <h2 className="font-bold">دفتر اعتبار</h2>

        {(data?.entries ?? []).length === 0 ? (
          <Alert tone="info">هنوز اعتباری ثبت نشده است.</Alert>
        ) : (
          <ul className="glass-card divide-line divide-y rounded-3xl">
            {(data?.entries ?? []).map((entry) => (
              <Row key={entry.id} entry={entry} />
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

function Row({ entry }: { entry: CreditEntryRow }) {
  const tone =
    entry.status === "available"
      ? "success"
      : entry.status === "pending"
        ? "warning"
        : "neutral";

  return (
    <li className="flex flex-wrap items-center gap-2 p-3.5 text-sm">
      <Badge tone={tone}>{entry.status_label}</Badge>

      {entry.order_number !== null && (
        <span className="text-ink-muted text-xs" dir="ltr" data-numeric>
          {entry.order_number}
        </span>
      )}

      {entry.reason !== null && (
        <span className="text-ink-muted min-w-0 flex-1 truncate text-xs">
          {entry.reason}
        </span>
      )}

      {entry.created_at !== null && (
        <span className="text-ink-muted ms-auto text-xs">
          {formatJalaliShort(entry.created_at)}
        </span>
      )}

      {/* مبلغ منفی یعنی خرج شده؛ علامتش باید دیده شود. */}
      <span
        className={
          entry.amount_rial < 0
            ? "font-bold text-rose-600 dark:text-rose-400"
            : "font-bold"
        }
        data-numeric
      >
        <Money rial={entry.amount_rial} />
      </span>
    </li>
  );
}
