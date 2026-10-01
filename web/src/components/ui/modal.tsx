"use client";

import * as Dialog from "@radix-ui/react-dialog";
import type { ReactNode } from "react";

import { cn } from "@/lib/cn";

/**
 * پنجره گفتگو، بر پایه Radix.
 *
 * Radix خودش تله فوکوس، بستن با Escape و نقش‌های ARIA را دارد؛ ساختن
 * دستی این‌ها معمولاً یکی از آن‌ها را جا می‌گذارد.
 *
 * فرم‌های پرجزئیات زمینه ساده دارند (`plain-surface`)، نه شیشه‌ای، تا
 * خوانا بمانند.
 *
 * @see docs/SPEC.md بخش ۲۰
 */
export function Modal({
  open,
  title,
  description,
  size = "md",
  onClose,
  children,
  footer,
}: {
  open: boolean;
  title: string;
  description?: string;
  size?: "md" | "lg" | "xl";
  onClose: () => void;
  children: ReactNode;
  footer?: ReactNode;
}) {
  const widths = {
    md: "max-w-lg",
    lg: "max-w-2xl",
    xl: "max-w-4xl",
  } as const;

  return (
    <Dialog.Root open={open} onOpenChange={(next) => !next && onClose()}>
      <Dialog.Portal>
        <Dialog.Overlay className="fixed inset-0 z-40 bg-black/40 backdrop-blur-sm" />

        <Dialog.Content
          dir="rtl"
          className={cn(
            "plain-surface fixed inset-x-4 top-8 z-50 mx-auto max-h-[85vh]",
            "overflow-y-auto rounded-3xl p-5 shadow-2xl sm:p-6",
            widths[size],
          )}
        >
          <Dialog.Title className="text-brand text-lg font-bold">{title}</Dialog.Title>

          {description !== undefined && (
            <Dialog.Description className="text-ink-muted mt-1 text-sm">
              {description}
            </Dialog.Description>
          )}

          <div className="mt-5">{children}</div>

          {footer !== undefined && (
            <div className="border-line mt-6 flex flex-wrap justify-end gap-2 border-t pt-4">
              {footer}
            </div>
          )}
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
