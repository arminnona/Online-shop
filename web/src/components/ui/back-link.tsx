"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import type { ReactNode } from "react";

import { hasInAppHistory, noteBack } from "@/components/nav-tracker";

/**
 * دکمه «بازگشت» که به **صفحه قبلی** برمی‌گردد، نه به یک مقصد ثابت.
 *
 * کسی که از «میز چک» آمده باید به میز چک برگردد، نه داشبورد. اگر صفحه
 * قبلی داخل همین سایت نیست (لینک مستقیم، تب تازه، بارگذاری دوباره)،
 * به `fallback` می‌رود تا دکمه بی‌اثر نماند یا کاربر را از سایت بیرون
 * نبرد. هنوز یک لینک واقعی است: کلیک میانه، «باز کردن در تب جدید» و
 * صفحه‌خوان همان `fallback` را می‌بینند.
 */
export function BackLink({
  fallback,
  className,
  children,
}: {
  fallback: string;
  className?: string;
  children: ReactNode;
}) {
  const router = useRouter();

  return (
    <Link
      href={fallback}
      className={className}
      onClick={(event) => {
        // کلیک با کلید یا دکمه میانه کار مرورگر است.
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0)
          return;

        if (hasInAppHistory()) {
          event.preventDefault();
          noteBack();
          router.back();
        }
      }}
    >
      {children}
    </Link>
  );
}
