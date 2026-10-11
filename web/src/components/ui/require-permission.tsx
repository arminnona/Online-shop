"use client";

import type { ReactNode } from "react";

import { Alert } from "@/components/ui/alert";
import { useAuth } from "@/lib/auth";

/**
 * فرزندان را فقط برای کسی که **همه** دسترسی‌های خواسته‌شده را دارد نشان
 * می‌دهد؛ در غیر این صورت پیام روشن (یا `fallback`) می‌آید. این فقط برای
 * پنهان کردن بخش‌های بی‌فایده است؛ بررسی واقعی سمت API انجام می‌شود.
 */
export function RequirePermission({
  permission,
  fallback,
  children,
}: {
  permission: string | string[];
  fallback?: ReactNode;
  children: ReactNode;
}) {
  const { can } = useAuth();
  const needed = Array.isArray(permission) ? permission : [permission];

  if (needed.every(can)) {
    return <>{children}</>;
  }

  return (
    <>
      {fallback ?? (
        <Alert tone="warning">برای دیدن این بخش دسترسی لازم را ندارید.</Alert>
      )}
    </>
  );
}
