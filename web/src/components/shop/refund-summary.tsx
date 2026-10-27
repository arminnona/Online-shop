import { Money } from "@/components/ui/money";
import type { OrderRefundBlock } from "@/lib/api/orders";
import { formatJalaliShort } from "@/lib/format";

/**
 * خلاصهٔ استرداد پول مرجوعی، مشترک پنل مشتری و ادمین (`ReturnRefund` در API).
 *
 * ارزش کالاهای مرجوعی و آنچه از آن کم شد (سهم اعتبار که به کیف برگشت،
 * اعتبار خرج‌شده، استردادهای قبلی)، و در آخر یک عدد برجسته: آنچه حسابدار باید
 * برگرداند. مشتری هم همین را می‌بیند تا بداند چرا عددش با ارزش کالا فرق دارد.
 */
export function RefundSummary({ refund }: { refund: OrderRefundBlock }) {
  return (
    <div className="space-y-3">
      <dl className="divide-line divide-y text-sm">
        <Row label="ارزش کالاهای مرجوعی" rial={refund.returned_rial} />
        {refund.owed_rial !== refund.returned_rial && (
          <Row label="پس از کسر بدهی باز سفارش" rial={refund.owed_rial} />
        )}
        {refund.credit_refunded_rial > 0 && (
          <Row
            label="سهم پرداخت‌شده با اعتبار هدیه (به کیف اعتبار برگشت)"
            rial={-refund.credit_refunded_rial}
          />
        )}
        {refund.credit_deducted_rial > 0 && (
          <Row label="کسر اعتبار هدیهٔ استفاده‌شده" rial={-refund.credit_deducted_rial} />
        )}
        {refund.refunded_rial > 0 && (
          <Row label="تا الان برگردانده شده" rial={-refund.refunded_rial} />
        )}
      </dl>

      {/* عددی که حسابدار باید به مشتری برگرداند؛ برجسته، جدا از جزئیات بالا. */}
      <div
        className={
          refund.due_rial > 0
            ? "flex items-center justify-between gap-3 rounded-xl bg-rose-600/10 px-4 py-3 text-rose-700 dark:text-rose-300"
            : "flex items-center justify-between gap-3 rounded-xl bg-emerald-600/10 px-4 py-3 text-emerald-800 dark:text-emerald-300"
        }
      >
        <span className="text-sm font-bold">
          {refund.due_rial > 0
            ? "باید به مشتری برگردانده شود"
            : "همهٔ مبلغ برگردانده شده"}
        </span>
        <span className="text-base font-black">
          <Money rial={refund.due_rial} />
        </span>
      </div>

      {refund.refunds.length > 0 && (
        <ul className="space-y-1.5 text-xs">
          {refund.refunds.map((one) => (
            <li
              key={one.id}
              className="bg-page-tint flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl px-3 py-2"
            >
              <span className="font-bold">
                <Money rial={one.amount_rial} />
              </span>
              <span>{one.method_label}</span>
              {one.reference !== null && (
                <span className="text-ink-muted" dir="ltr">
                  {one.reference}
                </span>
              )}
              <span className="text-ink-muted ms-auto">
                {formatJalaliShort(one.created_at)}
              </span>
              {one.note !== null && (
                <span className="text-ink-muted basis-full">{one.note}</span>
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

function Row({ label, rial }: { label: string; rial: number }) {
  return (
    <div className="flex items-center justify-between gap-3 py-2">
      <dt className="text-ink-muted">{label}</dt>
      <dd>
        <Money rial={rial} />
      </dd>
    </div>
  );
}
