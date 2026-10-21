"use client";

import { useEffect } from "react";

import { IconArrowRight } from "@/components/shop/icons";
import { SearchBox } from "@/components/shop/search-box";

/**
 * صفحهٔ جستجوی تمام‌صفحه روی گوشی.
 *
 * همان `SearchBox` دسکتاپ — با همان پیشنهاد دسته و کالا و همان تاریخچه —
 * فقط در صفحه‌ای که کل ارتفاعش مال نتیجه‌هاست. دو جستجوی جدا یعنی
 * روزی یکی پیشنهاد بدهد و دیگری نه.
 *
 * تا باز است صفحهٔ پشتش اسکرول نمی‌شود، و Escape (صفحه‌کلید بیرونی) و
 * دکمهٔ برگشت هر دو می‌بندندش.
 */
export function SearchSheet({ open, onClose }: { open: boolean; onClose: () => void }) {
  useEffect(() => {
    if (!open) return;

    const previous = document.body.style.overflow;
    document.body.style.overflow = "hidden";

    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") onClose();
    };

    document.addEventListener("keydown", onKey);

    return () => {
      document.body.style.overflow = previous;
      document.removeEventListener("keydown", onKey);
    };
  }, [open, onClose]);

  if (!open) return null;

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="جستجو"
      className="bg-page fixed inset-0 z-50 flex flex-col lg:hidden"
    >
      <div className="sheet-in flex items-start gap-2 px-3 pt-[max(0.75rem,env(safe-area-inset-top))] pb-3">
        <button
          type="button"
          aria-label="بستن جستجو"
          onClick={onClose}
          className="hover:bg-page-tint grid size-11 shrink-0 place-items-center rounded-2xl"
        >
          <IconArrowRight className="size-5" />
        </button>

        <SearchBox className="flex-1" autoFocus onDone={onClose} />
      </div>
    </div>
  );
}
