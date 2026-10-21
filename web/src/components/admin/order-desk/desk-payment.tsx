"use client";

import { Badge } from "@/components/ui/badge";
import { Money } from "@/components/ui/money";
import type { DeskChequeQuote } from "@/lib/api/order-desk";
import { toPersianDigits } from "@/lib/format";

/**
 * سقف‌های چک مشتری — کارتی که ادمین هنگام تصمیم‌گیری می‌بیند.
 *
 * فقط می‌خواند و نمایش می‌دهد؛ پیشنهادها (سهم چکی، مدت، تاریخ‌ها) از
 * پیش‌نمایش سرور می‌آیند.
 */
export function ChequeLimits({ quote }: { quote: DeskChequeQuote }) {
  const used =
    quote.limit_rial > 0
      ? Math.min(100, (quote.used_rial / quote.limit_rial) * 100)
      : 100;

  return (
    <div className="bg-page-tint space-y-2 rounded-xl p-3 text-sm">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="font-medium">اعتبار چکی مشتری</span>
        {quote.eligible ? (
          <Badge tone="success">مجاز به خرید چکی</Badge>
        ) : (
          <Badge tone="danger">{quote.reason_label ?? "خرید چکی ممکن نیست"}</Badge>
        )}
      </div>

      <div
        className="bg-line h-1.5 overflow-hidden rounded-full"
        role="img"
        aria-label="سهم مصرف‌شدهٔ سقف چک"
      >
        <div className="bg-brand h-full" style={{ width: `${used}%` }} />
      </div>

      <dl className="grid grid-cols-3 gap-2 text-xs">
        <div>
          <dt className="text-ink-muted">سقف</dt>
          <dd className="font-medium">
            <Money rial={quote.limit_rial} />
          </dd>
        </div>
        <div>
          <dt className="text-ink-muted">مصرف‌شده</dt>
          <dd className="font-medium">
            <Money rial={quote.used_rial} />
          </dd>
        </div>
        <div>
          <dt className="text-ink-muted">باقی‌مانده</dt>
          <dd className="font-medium">
            <Money rial={quote.available_limit_rial} />
          </dd>
        </div>
      </dl>

      {quote.ceiling_days !== null && (
        <p className="text-ink-muted text-xs">
          حداکثر مدت چک این سبد {toPersianDigits(quote.ceiling_days)} روز و دورترین چک{" "}
          {toPersianDigits(quote.single_max_days ?? quote.ceiling_days)} روز است.
        </p>
      )}
    </div>
  );
}
