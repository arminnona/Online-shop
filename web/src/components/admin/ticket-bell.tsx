"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";

import { IconHeadset } from "@/components/shop/icons";
import { useAdminTicketSummary } from "@/lib/api/tickets";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * ایکون پشتیبانی در نوار بالای پنل ادمین.
 *
 * عدد روی ایکون = تیکت‌هایی که **پیام خوانده‌نشده** دارند (با باز کردن
 * تیکت کم می‌شود). با آمدن پیام تازه، ایکون چشمک می‌زند و یک حباب
 * کوتاه «پیام تازه» کنارش ظاهر می‌شود؛ بدون صدا، تا وسط کار مزاحم نشود.
 *
 * رنگ نقطه کوچک جدا از عدد است: عدد «چه چیزی را ندیده‌ام» و نقطه زرد
 * «چه چیزی هنوز بی‌پاسخ مانده» است. تیکتی که باز شد ولی جواب نگرفت،
 * عدد را صفر می‌کند ولی نقطه زرد می‌ماند.
 *
 * هر ۲۰ ثانیه از سرور می‌پرسد (`/admin/tickets/summary` سبک است).
 */
export function TicketBell() {
  const summary = useAdminTicketSummary();
  const unread = summary.data?.unread ?? 0;
  const waiting = summary.data?.awaiting_staff ?? 0;

  // حباب فقط وقتی شمارنده **بالا** می‌رود، نه با اولین بارگذاری صفحه.
  const previous = useRef<number | null>(null);
  const [bubble, setBubble] = useState(false);

  useEffect(() => {
    if (summary.data === undefined) return;

    const last = previous.current;
    previous.current = unread;

    if (last !== null && unread > last) {
      setBubble(true);
      const timer = window.setTimeout(() => setBubble(false), 8000);

      return () => window.clearTimeout(timer);
    }
  }, [summary.data, unread]);

  const label =
    unread > 0
      ? `پشتیبانی — ${toPersianDigits(unread)} پیام تازه`
      : waiting > 0
        ? `پشتیبانی — ${toPersianDigits(waiting)} تیکت بی‌پاسخ`
        : "پشتیبانی";

  return (
    <Link
      href="/admin/tickets"
      title={label}
      aria-label={label}
      onClick={() => setBubble(false)}
      className="relative grid size-9 place-items-center rounded-2xl text-white/80 transition hover:bg-white/10 hover:text-white"
    >
      <IconHeadset className={cn("size-5", unread > 0 && "animate-pulse-soft")} />

      {unread > 0 ? (
        <span
          className="absolute -end-0.5 -top-0.5 grid min-w-4.5 place-items-center rounded-full bg-red-500 px-1 text-[10px] leading-4.5 font-bold text-white ring-2 ring-white/20"
          data-numeric
        >
          {toPersianDigits(unread > 99 ? "99+" : unread)}
        </span>
      ) : (
        waiting > 0 && (
          <span
            aria-hidden
            className="absolute end-1 top-1 size-2.5 rounded-full bg-amber-400 ring-2 ring-white/20"
          />
        )
      )}

      {bubble && (
        <span
          role="status"
          className="absolute end-full top-1/2 me-2 -translate-y-1/2 rounded-xl bg-white px-3 py-1.5 text-xs font-medium whitespace-nowrap text-slate-800 shadow-lg"
        >
          پیام تازه در پشتیبانی
        </span>
      )}
    </Link>
  );
}
