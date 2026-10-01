"use client";

import { useId, type ReactNode } from "react";

import { cn } from "@/lib/cn";

/**
 * یک ردیف فرم: برچسب، ورودی، راهنما و خطا.
 *
 * خطا **زیر همان ورودی** نشان داده می‌شود و ورودی را با `aria-invalid`
 * علامت می‌زند، تا صفحه‌خوان هم بفهمد کدام فیلد مشکل دارد.
 */
export function Field({
  label,
  hint,
  error,
  required,
  children,
  className,
}: {
  label: string;
  hint?: string;
  error?: string;
  required?: boolean;
  children: (props: {
    id: string;
    "aria-invalid": boolean;
    "aria-describedby"?: string;
  }) => ReactNode;
  className?: string;
}) {
  const id = useId();
  const messageId = `${id}-message`;
  const hasMessage = error !== undefined || hint !== undefined;

  return (
    <div className={cn("space-y-1.5", className)}>
      <label htmlFor={id} className="block text-sm font-medium">
        {label}
        {required === true && (
          <span aria-hidden className="mr-1 text-red-600">
            *
          </span>
        )}
      </label>

      {children({
        id,
        "aria-invalid": error !== undefined,
        "aria-describedby": hasMessage ? messageId : undefined,
      })}

      {hasMessage && (
        <p
          id={messageId}
          className={cn(
            "text-xs leading-5",
            error !== undefined ? "text-red-700 dark:text-red-300" : "text-ink-muted",
          )}
        >
          {error ?? hint}
        </p>
      )}
    </div>
  );
}

/** کلاس مشترک ورودی‌ها. فرم‌های پرجزئیات زمینه ساده دارند تا خوانا بمانند. */
export const inputClass =
  "w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm " +
  "outline-none transition placeholder:text-ink-muted/60 " +
  "focus:border-accent-500 focus:ring-2 focus:ring-accent-500/20 " +
  "aria-[invalid=true]:border-red-500 aria-[invalid=true]:focus:ring-red-500/20 " +
  "disabled:cursor-not-allowed disabled:opacity-60";
