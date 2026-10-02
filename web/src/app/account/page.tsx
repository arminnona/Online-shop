"use client";

import Link from "next/link";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { LoadingBlock } from "@/components/ui/spinner";
import { useAccountDashboard, useAccountOrders } from "@/lib/api/account";
import { stageTone } from "@/lib/api/orders";
import { errorMessage } from "@/lib/api/errors";
import { formatJalaliShort, formatToman, toPersianDigits } from "@/lib/format";

/**
 * داشبورد مشتری.
 *
 * چهار عدد، و هر چهار **کاری** است که ممکن است لازم باشد انجام شود:
 * منتظر پرداخت، معوق، در جریان، و اعتبار قابل استفاده. «تعداد کل
 * سفارش‌ها» کاری نمی‌خواهد و جایش فهرست سفارش‌هاست.
 *
 * معوق اگر صفر نباشد پررنگ می‌شود: فوری‌ترین چیزی است که مشتری باید
 * ببیند.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export default function AccountDashboard() {
  const summary = useAccountDashboard();
  const orders = useAccountOrders(1);

  if (summary.isLoading) {
    return <LoadingBlock />;
  }

  if (summary.isError) {
    return <Alert tone="error">{errorMessage(summary.error)}</Alert>;
  }

  const data = summary.data;
  const recent = (orders.data?.rows ?? []).slice(0, 5);

  return (
    <div className="space-y-6">
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Stat
          label="منتظر پرداخت"
          value={toPersianDigits(data?.awaiting_payment ?? 0)}
          href="/account/orders"
        />
        <Stat
          label="معوق"
          value={toPersianDigits(data?.overdue ?? 0)}
          href="/account/orders"
          urgent={(data?.overdue ?? 0) > 0}
        />
        <Stat
          label="در جریان"
          value={toPersianDigits(data?.in_progress ?? 0)}
          href="/account/orders"
        />
        <Stat
          label="اعتبار قابل استفاده"
          value={formatToman(data?.credit_available_rial ?? 0)}
          hint={
            (data?.credit_pending_rial ?? 0) > 0
              ? `${formatToman(data?.credit_pending_rial ?? 0)} در انتظار`
              : undefined
          }
          href="/account/credit"
        />
      </div>

      <section className="space-y-3">
        <div className="flex items-baseline justify-between">
          <h2 className="font-bold">سفارش‌های اخیر</h2>
          <Link href="/account/orders" className="text-brand text-sm hover:underline">
            همه سفارش‌ها
          </Link>
        </div>

        {orders.isLoading ? (
          <LoadingBlock />
        ) : recent.length === 0 ? (
          <Alert tone="info">
            هنوز سفارشی ندارید.{" "}
            <Link href="/" className="font-medium underline">
              رفتن به فروشگاه
            </Link>
          </Alert>
        ) : (
          <ul className="space-y-2">
            {recent.map((order) => (
              <li key={order.id}>
                <Link
                  href={`/account/orders/${order.id}`}
                  className="glass-card flex flex-wrap items-center gap-3 rounded-2xl p-3 text-sm transition hover:-translate-y-0.5"
                >
                  <span className="font-medium" dir="ltr" data-numeric>
                    {order.number}
                  </span>

                  <Badge tone={stageTone(order.stage)}>{order.stage_label}</Badge>

                  {order.is_overdue && <Badge tone="danger">معوق</Badge>}

                  <span className="text-ink-muted ms-auto">
                    {formatJalaliShort(order.placed_at)}
                  </span>

                  <span className="font-bold" data-numeric>
                    {formatToman(order.total_rial)}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

function Stat({
  label,
  value,
  hint,
  href,
  urgent = false,
}: {
  label: string;
  value: string;
  hint?: string;
  href: string;
  urgent?: boolean;
}) {
  return (
    <Link
      href={href}
      className="glass-card flex flex-col gap-1 rounded-2xl p-4 transition hover:-translate-y-0.5"
    >
      <span className="text-ink-muted text-xs">{label}</span>
      <span
        className={
          urgent
            ? "text-xl font-bold text-rose-600 dark:text-rose-400"
            : "text-xl font-bold"
        }
        data-numeric
      >
        {value}
      </span>
      {hint !== undefined && <span className="text-ink-muted text-xs">{hint}</span>}
    </Link>
  );
}
