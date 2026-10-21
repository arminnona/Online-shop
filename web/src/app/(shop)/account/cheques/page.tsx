"use client";

import type { ReactNode } from "react";

import Link from "next/link";

import { IconArrowLeft, IconClock, IconReceipt } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { useMyCheques, type MyCheque } from "@/lib/api/cheques-account";
import { errorMessage } from "@/lib/api/errors";
import { cn } from "@/lib/cn";
import { formatJalaliShort, toPersianDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * چک‌های من.
 *
 * **تا امروز این اطلاعات فقط در پنل ادمین بود.** سیستم پیامک یادآوری
 * می‌فرستاد، ولی مشتری‌ای که پیامک را از دست می‌داد هیچ‌جای سایت
 * نمی‌توانست ببیند چه چکی کی سررسید می‌شود — و چکِ فراموش‌شده هم برای او
 * گران تمام می‌شود و هم برای فروشگاه.
 *
 * **ترتیب، سررسید است و نه تاریخ ثبت**: کاری که زودتر باید انجام شود
 * بالاتر می‌نشیند. چک‌های تسویه‌شده ته فهرست می‌روند چون دیگر کاری
 * نمی‌خواهند — ولی حذف نمی‌شوند، چون سابقه‌اند.
 *
 * «روزهای مانده» از سرور می‌آید و نه از ساعت مرورگر: ساعتِ عقبِ یک
 * دستگاه می‌تواند «۲ روز مانده» را «گذشته» نشان دهد.
 */
export default function MyChequesPage() {
  const cheques = useMyCheques();

  if (cheques.isLoading) {
    return (
      <div className="space-y-3" aria-hidden>
        <div className="skeleton h-24 rounded-3xl" />
        {Array.from({ length: 3 }, (_, index) => (
          <div key={index} className="skeleton h-20 rounded-2xl" />
        ))}
      </div>
    );
  }

  if (cheques.isError) {
    return <Alert tone="error">{errorMessage(cheques.error)}</Alert>;
  }

  const rows = cheques.data?.cheques ?? [];
  const summary = cheques.data?.summary;

  if (rows.length === 0) {
    return (
      <div className="glass-card flex flex-col items-center gap-3 rounded-3xl px-6 py-12 text-center">
        <span className="bg-page-tint text-ink-muted/60 grid size-14 place-items-center rounded-full">
          <IconReceipt className="size-6" />
        </span>
        <p className="text-ink-muted text-sm">هنوز چکی ثبت نشده است.</p>
        <Link
          href="/cheque/terms"
          className="bg-brand inline-flex items-center gap-2 rounded-2xl px-4 py-2 text-sm font-bold text-white transition hover:gap-3"
        >
          شرایط خرید اعتباری
          <IconArrowLeft className="size-4" />
        </Link>
      </div>
    );
  }

  return (
    <div className="space-y-5">
      {summary !== undefined && summary.open_count > 0 && (
        <section className="glass-card grid gap-3 rounded-3xl p-4 sm:grid-cols-3 sm:p-5">
          <Figure label="چک در جریان" value={toPersianDigits(summary.open_count)} />
          <Figure label="مجموع مبلغ" value=<Money rial={summary.open_rial} /> />
          <Figure
            label="نزدیک‌ترین سررسید"
            value={
              summary.next_due_date === null
                ? "—"
                : formatJalaliShort(summary.next_due_date)
            }
          />
        </section>
      )}

      {summary !== undefined && summary.overdue_count > 0 && (
        <Alert tone="warning">
          {toPersianDigits(summary.overdue_count)} چک از سررسیدش گذشته است. چک برگشتی خرید
          چکی را می‌بندد، پس پیش از هر چیز تکلیف همین‌ها را روشن کنید.
        </Alert>
      )}

      <ul className="space-y-2.5">
        {rows.map((cheque) => (
          <li key={cheque.id}>
            <Row cheque={cheque} />
          </li>
        ))}
      </ul>
    </div>
  );
}

function Figure({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="bg-page-tint rounded-2xl px-4 py-3">
      <span className="text-ink-muted block text-xs">{label}</span>
      <span className="mt-0.5 block text-end text-lg font-bold" data-numeric>
        {value}
      </span>
    </div>
  );
}

/**
 * یک چک.
 *
 * **فوریت با رنگ و متن هر دو گفته می‌شود و نه فقط رنگ**؛ وگرنه برای
 * کسی که رنگ را متفاوت می‌بیند، «گذشته» و «یک ماه مانده» یک شکل‌اند.
 */
function Row({ cheque }: { cheque: MyCheque }) {
  const left = cheque.days_left;
  const overdue = cheque.is_open && left !== null && left < 0;
  const soon = cheque.is_open && left !== null && left >= 0 && left <= 7;

  return (
    <Link
      href={`/account/orders/${cheque.order_id}`}
      className={cn(
        "glass-card hover-lift flex flex-wrap items-center gap-x-3 gap-y-2 rounded-2xl p-3.5 text-sm",
        overdue && "border-rose-300 dark:border-rose-900",
        !cheque.is_open && "opacity-75",
      )}
    >
      <span className="font-bold" data-numeric>
        <Money rial={cheque.amount_rial} />
      </span>

      {cheque.status_label !== null && (
        <Badge tone={overdue ? "danger" : cheque.is_open ? "warning" : "success"}>
          {cheque.status_label}
        </Badge>
      )}

      {cheque.due_date !== null && (
        <span className="text-ink-muted flex items-center gap-1 text-xs">
          <IconClock className="size-3.5" />
          سررسید {formatJalaliShort(cheque.due_date)}
        </span>
      )}

      {cheque.is_open && left !== null && (
        <span
          className={cn(
            "text-xs font-medium",
            overdue
              ? "text-rose-600 dark:text-rose-400"
              : soon
                ? "text-amber-700 dark:text-amber-400"
                : "text-ink-muted",
          )}
        >
          {overdue
            ? `${toPersianDigits(Math.abs(left))} روز گذشته`
            : left === 0
              ? "امروز"
              : `${toPersianDigits(left)} روز مانده`}
        </span>
      )}

      <span className="text-ink-muted ms-auto flex items-center gap-2 text-xs">
        {cheque.bank !== null && <span>{cheque.bank}</span>}
        {cheque.order_number !== null && (
          <span dir="ltr" data-numeric>
            {cheque.order_number}
          </span>
        )}
        <IconArrowLeft className="size-4" />
      </span>
    </Link>
  );
}
