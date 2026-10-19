"use client";

import * as Dialog from "@radix-ui/react-dialog";
import type { ReactNode } from "react";

import { IconClose } from "@/components/shop/icons";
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
          // بدون توضیح، aria-describedby به عنصری اشاره می‌کند که وجود ندارد
          // و Radix هشدار می‌دهد؛ صریحاً undefined می‌دهیم.
          {...(description === undefined ? { "aria-describedby": undefined } : {})}
          className={cn(
            "plain-surface fixed inset-x-4 top-8 z-50 mx-auto flex max-h-[85vh] flex-col",
            "overflow-hidden rounded-3xl shadow-2xl",
            widths[size],
          )}
        >
          <div className="flex shrink-0 items-start justify-between gap-3 px-5 pt-5 sm:px-6 sm:pt-6">
            <Dialog.Title className="text-brand text-lg font-bold">{title}</Dialog.Title>

            <Dialog.Close
              aria-label="بستن"
              className="text-ink-muted hover:bg-surface-2 hover:text-ink -ms-1 -mt-1 grid size-9 shrink-0 place-items-center rounded-full transition focus-visible:outline-2 focus-visible:outline-offset-2"
            >
              <IconClose className="size-5" aria-hidden />
            </Dialog.Close>
          </div>

          {/* فقط بدنه اسکرول می‌خورد: عنوان و دکمه‌ها ثابت می‌مانند و
              اسکرول باریکِ داخل کادر است، نه چسبیده به لبه گرد. */}
          <div className="thin-scroll min-h-0 flex-1 overflow-y-auto px-5 pt-1 pb-5 sm:px-6 sm:pb-6">
            {description !== undefined && (
              <Dialog.Description className="text-ink-muted mt-1 text-sm">
                {description}
              </Dialog.Description>
            )}

            <div className="mt-5">{children}</div>
          </div>

          {footer !== undefined && (
            <div className="border-line flex shrink-0 flex-wrap justify-end gap-2 border-t px-5 py-4 sm:px-6">
              {footer}
            </div>
          )}
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
