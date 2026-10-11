"use client";

import { useState, type ReactNode } from "react";

import { Button, type ButtonProps } from "@/components/ui/button";
import { downloadApiFile } from "@/lib/api/download";
import { errorMessage } from "@/lib/api/errors";

/** دکمه دانلود فایل از API؛ خطای ۴۰۱ و ۴۰۳ کنار دکمه دیده می‌شود. */
export function DownloadButton({
  path,
  query,
  fallbackName,
  children,
  ...props
}: {
  path: string;
  query?: Record<string, string | number | boolean | undefined | null>;
  fallbackName?: string;
  children: ReactNode;
} & Omit<ButtonProps, "onClick" | "loading" | "asChild">) {
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  return (
    <span className="inline-flex flex-col items-start gap-1">
      <Button
        {...props}
        loading={loading}
        onClick={() => {
          setLoading(true);
          setError(null);
          downloadApiFile(path, query, fallbackName)
            .catch((caught: unknown) => setError(errorMessage(caught)))
            .finally(() => setLoading(false));
        }}
      >
        {children}
      </Button>
      {error !== null && (
        <span role="alert" className="text-xs text-red-700 dark:text-red-300">
          {error}
        </span>
      )}
    </span>
  );
}
