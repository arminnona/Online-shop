"use client";

import { Slot } from "@radix-ui/react-slot";
import type { ButtonHTMLAttributes } from "react";

import { cn } from "@/lib/cn";

type Variant = "primary" | "secondary" | "ghost" | "danger";
type Size = "sm" | "md";

const variants: Record<Variant, string> = {
  primary: "bg-brand text-white hover:bg-brand-soft",
  secondary: "border border-line bg-surface hover:bg-page-tint",
  ghost: "hover:bg-page-tint",
  danger:
    "border border-red-300 text-red-700 hover:bg-red-50 " +
    "dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950/40",
};

const sizes: Record<Size, string> = {
  sm: "h-8 px-3 text-xs",
  md: "h-10 px-4 text-sm",
};

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: Variant;
  size?: Size;
  /** دکمه‌ای که در حال کار است: غیرفعال می‌شود تا دو بار فرستاده نشود. */
  loading?: boolean;
  /** با true، استایل روی فرزند اعمال می‌شود (مثلاً یک Link). */
  asChild?: boolean;
}

export function Button({
  variant = "primary",
  size = "md",
  loading = false,
  asChild = false,
  className,
  disabled,
  children,
  ...props
}: ButtonProps) {
  const Component = asChild ? Slot : "button";

  return (
    <Component
      className={cn(
        "inline-flex items-center justify-center gap-2 rounded-xl font-medium",
        "transition disabled:cursor-not-allowed disabled:opacity-60",
        variants[variant],
        sizes[size],
        className,
      )}
      // جلوگیری از ثبت دوباره: دکمه در حال کار کلیک‌پذیر نیست.
      disabled={disabled === true || loading}
      {...props}
    >
      {loading && (
        <span
          aria-hidden
          className="size-3.5 animate-spin rounded-full border-2 border-current border-t-transparent"
        />
      )}
      {children}
    </Component>
  );
}
