"use client";

import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { useEffect, useState } from "react";

import { setUnauthenticatedHandler } from "@/lib/api/client";

import { ApiError } from "@/lib/api/errors";

/**
 * TanStack Query برای داده سمت کاربر (پنل‌ها). صفحه‌های فروشگاه سمت سرور
 * رندر می‌شوند و از این عبور نمی‌کنند.
 *
 * @see docs/ARCHITECTURE.md بخش ۱
 */
export function QueryProvider({ children }: { children: React.ReactNode }) {
  // یک client به‌ازای هر بار mount، تا داده کاربری بین درخواست‌های
  // سمت سرور به اشتراک گذاشته نشود.
  const [client] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: {
            staleTime: 30_000,
            refetchOnWindowFocus: false,
            retry(failureCount, error) {
              // خطای کاربر (۴xx) با تلاش دوباره درست نمی‌شود.
              if (error instanceof ApiError && error.status < 500) {
                return false;
              }
              return failureCount < 2;
            },
          },
          mutations: {
            // ثبت سفارش و تأیید پرداخت هیچ‌وقت خودکار دوباره فرستاده
            // نمی‌شوند؛ تکرار با Idempotency-Key دست خود کد است.
            retry: false,
          },
        },
      }),
  );

  useEffect(() => {
    // نشست وسط کار تمام شد: کاربر را از کش برمی‌داریم تا رابط «وارد نشده» را
    // نشان دهد. refetch نمی‌کنیم، چون خودِ /me هم ۴۰۱ می‌دهد و حلقه می‌شد.
    setUnauthenticatedHandler(() => {
      if (client.getQueryData(["auth", "me"]) != null) {
        client.setQueryData(["auth", "me"], null);
      }
    });

    return () => setUnauthenticatedHandler(null);
  }, [client]);

  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}
