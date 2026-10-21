"use client";

import { useEffect, useState } from "react";

/**
 * نشانی قابل نمایش برای فایلی که کاربر انتخاب کرده (پیش‌نمایش، برش).
 *
 * **Data URL با FileReader و نه `URL.createObjectURL`.** نشانی blob باید
 * دستی آزاد شود و آزاد کردنش در پاک‌سازی افکت، در حالت توسعهٔ React
 * (که افکت را دو بار اجرا می‌کند) نشانی را پیش از بارگذاری تصویر باطل
 * می‌کرد — ابزار برش خالی می‌ماند. Data URL چیزی برای آزاد کردن ندارد.
 */
export function useFileUrl(file: File | null): string | null {
  const [result, setResult] = useState<{ file: File; url: string } | null>(null);

  useEffect(() => {
    if (file === null) return;

    const reader = new FileReader();
    reader.onload = () => {
      if (typeof reader.result === "string") setResult({ file, url: reader.result });
    };
    reader.readAsDataURL(file);

    return () => reader.abort();
  }, [file]);

  // نتیجهٔ فایل قبلی، برای فایل تازه نشان داده نشود.
  return file !== null && result?.file === file ? result.url : null;
}
