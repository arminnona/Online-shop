"use client";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { LoadingBlock } from "@/components/ui/spinner";
import { useWallet, type CreditEntryRow } from "@/lib/api/account";
import { errorMessage } from "@/lib/api/errors";
import { formatBasisPoints, formatJalaliShort, formatToman } from "@/lib/format";

/**
 * کیف اعتبار.
 *
 * **دو عدد جدا، و این عمدی است:** «قابل استفاده» و «در انتظار». جمع
 * کردنشان در یک عدد به مشتری وعده پولی می‌دهد که هنوز نمی‌تواند خرج
 * کند — اعتبار خرید تا بسته شدن سفارش باز نمی‌شود (ACCOUNTING بخش ۶).
 *
 * مانده **جمع زده می‌شود و ذخیره نمی‌شود** (تصمیم ۴۸)، پس همیشه با
 * دفتری که زیرش است جور است.
 *
 * مصرف اعتبار فاز ۲ است؛ این صفحه فعلاً فقط نشان می‌دهد و همین را هم
 * صریح می‌گوید، تا مشتری دنبال دکمه‌ای که نیست نگردد.
 *
 * @see docs/SPEC.md بخش ۱۵ — docs/ACCOUNTING.md بخش ۶
 */
export default function CreditPage() {
  const wallet = useWallet();

  if (wallet.isLoading) {
    return <LoadingBlock />;
  }

  if (wallet.isError) {
    return <Alert tone="error">{errorMessage(wallet.error)}</Alert>;
  }

  const data = wallet.data;

  return (
    <div className="space-y-6">
      <div className="grid gap-3 sm:grid-cols-3">
        <div className="glass-card rounded-2xl p-4">
          <p className="text-ink-muted text-xs">قابل استفاده</p>
          <p
            className="text-2xl font-bold text-emerald-700 dark:text-emerald-400"
            data-numeric
          >
            {formatToman(data?.available_rial ?? 0)}
          </p>
        </div>

        <div className="glass-card rounded-2xl p-4">
          <p className="text-ink-muted text-xs">در انتظار</p>
          <p className="text-2xl font-bold" data-numeric>
            {formatToman(data?.pending_rial ?? 0)}
          </p>
          <p className="text-ink-muted mt-1 text-xs">پس از بسته شدن سفارش باز می‌شود.</p>
        </div>

        <div className="glass-card rounded-2xl p-4">
          <p className="text-ink-muted text-xs">نرخ اعتبار شما</p>
          <p className="text-2xl font-bold" data-numeric>
            {formatBasisPoints(data?.rate_bp ?? 0)}
          </p>
        </div>
      </div>

      <Alert tone="info">
        اعتبار فعلاً قابل مشاهده است. استفاده از آن در سفارش بعدی در مرحله بعدی سامانه
        فعال می‌شود.
      </Alert>

      <section className="space-y-2">
        <h2 className="font-bold">دفتر اعتبار</h2>

        {(data?.entries ?? []).length === 0 ? (
          <Alert tone="info">هنوز اعتباری ثبت نشده است.</Alert>
        ) : (
          <ul className="glass-card divide-line divide-y rounded-2xl">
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
    <li className="flex flex-wrap items-center gap-2 p-3 text-sm">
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
        {formatToman(entry.amount_rial)}
      </span>
    </li>
  );
}
