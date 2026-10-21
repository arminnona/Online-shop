"use client";

import type { ReactNode } from "react";

import Link from "next/link";

import { AccountMenu } from "@/app/(shop)/account/account-shell";
import {
  IconArrowLeft,
  IconClock,
  IconReceipt,
  IconTruck,
  IconWallet,
} from "@/components/shop/icons";
import { LoyaltyCard } from "@/components/shop/loyalty-card";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { useAccountDashboard, useAccountOrders } from "@/lib/api/account";
import { useMyCheques } from "@/lib/api/cheques-account";
import { errorMessage } from "@/lib/api/errors";
import { stageTone } from "@/lib/api/orders";
import { cn } from "@/lib/cn";
import { formatJalaliShort, toPersianDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * داشبورد مشتری.
 *
 * چهار عدد، و هر چهار **کاری** است که ممکن است لازم باشد انجام شود:
 * منتظر پرداخت، معوق، در جریان، و اعتبار هدیهٔ قابل استفاده. «تعداد کل
 * سفارش‌ها» کاری نمی‌خواهد و جایش فهرست سفارش‌هاست.
 *
 * معوق اگر صفر نباشد پررنگ می‌شود: فوری‌ترین چیزی است که مشتری باید
 * ببیند. و اگر صفر باشد، **خاکستری عادی** می‌ماند و نه سبز — «صفر
 * معوق» دستاورد نیست، حالت عادی است، و رنگ سبز روی آن، رنگ را برای
 * جایی که واقعاً معنا دارد بی‌ارزش می‌کند.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export default function AccountDashboard() {
  const summary = useAccountDashboard();
  const orders = useAccountOrders(1);

  if (summary.isLoading) {
    return (
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-hidden>
        {Array.from({ length: 4 }, (_, index) => (
          <div key={index} className="skeleton h-28 rounded-3xl" />
        ))}
      </div>
    );
  }

  if (summary.isError) {
    return <Alert tone="error">{errorMessage(summary.error)}</Alert>;
  }

  const data = summary.data;
  const recent = (orders.data?.rows ?? []).slice(0, 5);
  const overdue = data?.overdue ?? 0;
  const pendingCredit = data?.credit_pending_rial ?? 0;

  return (
    <div className="space-y-6">
      {/* فقط گوشی: منوی لیستی بخش‌ها اول می‌آید و آمار و هشدارها زیرش. */}
      <AccountMenu />

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Stat
          icon={<IconClock />}
          label="منتظر پرداخت"
          value={toPersianDigits(data?.awaiting_payment ?? 0)}
          href="/account/orders"
        />
        <Stat
          icon={<IconReceipt />}
          label="معوق"
          value={toPersianDigits(overdue)}
          href="/account/orders"
          urgent={overdue > 0}
        />
        <Stat
          icon={<IconTruck />}
          label="در جریان"
          value={toPersianDigits(data?.in_progress ?? 0)}
          href="/account/orders"
        />
        <Stat
          icon={<IconWallet />}
          label="اعتبار هدیهٔ قابل استفاده"
          value=<Money rial={data?.credit_available_rial ?? 0} />
          hint={
            pendingCredit > 0 ? (
              <>
                <Money rial={pendingCredit} /> در انتظار
              </>
            ) : undefined
          }
          href="/account/credit"
        />
      </div>

      <ChequeDue />

      <LoyaltyCard />

      {overdue > 0 && (
        <Alert tone="warning">
          {toPersianDigits(overdue)} سفارش از مهلت پرداختش گذشته است. برای جلوگیری از لغو،
          فیش یا چک را ثبت کنید.
        </Alert>
      )}

      <section className="space-y-3">
        <div className="flex items-baseline justify-between">
          <h2 className="font-bold">سفارش‌های اخیر</h2>
          <Link
            href="/account/orders"
            className="text-brand flex items-center gap-1 text-sm hover:gap-1.5"
          >
            همه سفارش‌ها
            <IconArrowLeft className="size-3.5" />
          </Link>
        </div>

        {orders.isLoading ? (
          <div className="space-y-2" aria-hidden>
            {Array.from({ length: 3 }, (_, index) => (
              <div key={index} className="skeleton h-14 rounded-2xl" />
            ))}
          </div>
        ) : recent.length === 0 ? (
          <div className="glass-card flex flex-col items-center gap-3 rounded-3xl px-6 py-10 text-center">
            <span className="bg-page-tint text-ink-muted/60 grid size-14 place-items-center rounded-full">
              <IconReceipt className="size-6" />
            </span>
            <p className="text-ink-muted text-sm">هنوز سفارشی ثبت نکرده‌اید.</p>
            <Link
              href="/categories"
              className="bg-brand inline-flex items-center gap-2 rounded-2xl px-4 py-2 text-sm font-bold text-white transition hover:gap-3"
            >
              شروع خرید
              <IconArrowLeft className="size-4" />
            </Link>
          </div>
        ) : (
          <ul className="space-y-2">
            {recent.map((order) => (
              <li key={order.id}>
                <Link
                  href={`/account/orders/${order.id}`}
                  className="glass-card hover-lift flex flex-wrap items-center gap-3 rounded-2xl p-3.5 text-sm"
                >
                  <span className="font-medium" dir="ltr" data-numeric>
                    {order.number}
                  </span>

                  <Badge tone={stageTone(order.stage)}>{order.stage_label}</Badge>

                  {order.is_overdue && <Badge tone="danger">معوق</Badge>}

                  <span className="text-ink-muted ms-auto text-xs">
                    {formatJalaliShort(order.placed_at)}
                  </span>

                  <span className="font-bold" data-numeric>
                    <Money rial={order.total_rial} />
                  </span>

                  <IconArrowLeft className="text-ink-muted size-4" />
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

/**
 * هشدار چک، **فقط وقتی کاری در پیش است**.
 *
 * چکی که یک ماه دیگر سررسید دارد هشدار نیست؛ اگر هر چکی اینجا هشدار
 * می‌ساخت، مشتری یاد می‌گرفت این نوار را نبیند و آن روز که واقعاً فوری
 * بود هم نمی‌دید.
 *
 * داده را خودش می‌گیرد و نه از صفحه: کوئری همان کوئریِ صفحهٔ «چک‌های
 * من» است و React Query یک بار بیشتر نمی‌گیردش.
 */
function ChequeDue() {
  const cheques = useMyCheques();
  const info = cheques.data?.summary;

  if (info === undefined || info.open_count === 0) return null;

  const soon =
    (cheques.data?.cheques ?? []).filter(
      (one) => one.is_open && one.days_left !== null && one.days_left <= 7,
    ).length - info.overdue_count;

  if (info.overdue_count === 0 && soon <= 0) return null;

  return (
    <Alert tone={info.overdue_count > 0 ? "warning" : "info"}>
      {info.overdue_count > 0
        ? `${toPersianDigits(info.overdue_count)} چک از سررسیدش گذشته است.`
        : `${toPersianDigits(soon)} چک تا یک هفته آینده سررسید می‌شود.`}{" "}
      <Link href="/account/cheques" className="text-brand-fg font-medium underline">
        دیدن چک‌های من
      </Link>
    </Alert>
  );
}

function Stat({
  icon,
  label,
  value,
  hint,
  href,
  urgent = false,
}: {
  icon: React.ReactNode;
  label: string;
  value: ReactNode;
  hint?: ReactNode;
  href: string;
  urgent?: boolean;
}) {
  return (
    <Link
      href={href}
      className={cn(
        "glass-card hover-lift flex flex-col gap-2 rounded-3xl p-4",
        urgent && "border-rose-300 dark:border-rose-900",
      )}
    >
      <span
        className={cn(
          "grid size-9 place-items-center rounded-2xl",
          urgent
            ? "bg-rose-500/12 text-rose-600 dark:text-rose-400"
            : "bg-brand-tint text-brand",
        )}
      >
        {icon}
      </span>

      <span className="text-ink-muted text-xs">{label}</span>

      <span
        className={cn(
          "self-end text-xl leading-7 font-bold",
          urgent && "text-rose-600 dark:text-rose-400",
        )}
        data-numeric
      >
        {value}
      </span>

      {hint !== undefined && <span className="text-ink-muted text-xs">{hint}</span>}
    </Link>
  );
}
