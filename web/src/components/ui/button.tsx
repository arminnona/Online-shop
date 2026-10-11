"use client";

import { Slot } from "@radix-ui/react-slot";
import type { ButtonHTMLAttributes } from "react";

import { cn } from "@/lib/cn";

type Variant = "primary" | "secondary" | "ghost" | "danger";
type Size = "sm" | "md";

const variants: Record<Variant, string> = {
  primary: "btn-primary bg-brand text-white hover:bg-brand-soft",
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
  const off = disabled === true || loading;

  const classes = cn(
    "inline-flex items-center justify-center gap-2 rounded-xl font-medium",
    "transition disabled:cursor-not-allowed disabled:opacity-60",
    variants[variant],
    sizes[size],
    className,
  );

  // حالت asChild مسیر جداگانه دارد و نه فقط یک تگ متفاوت، به دو دلیل:
  //
  // یک، Slot دقیقاً **یک** فرزند می‌خواهد. اگر اسپینر را اینجا هم کنار
  // children بگذاریم، `loading && …` در حالت false مقدار false می‌دهد و
  // Slot دو فرزند می‌بیند و برنامه می‌افتد — نه فقط وقتی loading روشن است.
  //
  // دو، فرزند معمولاً یک <a> است و صفت disabled روی <a> هیچ کاری نمی‌کند؛
  // لینکِ به‌ظاهر خاموش همچنان باز می‌شود. پس غیرفعال بودن با
  // aria-disabled و بستن رویداد اشاره‌گر و خارج کردن از ترتیب tab گفته
  // می‌شود تا هم دیده شود و هم واقعاً کار نکند.
  if (asChild) {
    return (
      <Slot
        className={cn(classes, off && "pointer-events-none opacity-60")}
        aria-disabled={off || undefined}
        tabIndex={off ? -1 : undefined}
        {...props}
      >
        {children}
      </Slot>
    );
  }

  return (
    <button className={classes} disabled={off} {...props}>
      {loading && (
        <span
          aria-hidden
          className="size-3.5 animate-spin rounded-full border-2 border-current border-t-transparent"
        />
      )}
      {children}
    </button>
  );
}
