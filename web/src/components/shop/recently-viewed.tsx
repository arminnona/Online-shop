"use client";

import { useEffect } from "react";

import { IconClock } from "@/components/shop/icons";
import { CardRail } from "@/components/shop/product-card";
import { SectionHeader } from "@/components/shop/section";
import { useShopCards, type ItemType } from "@/lib/api/shop";
import {
  clearViewed,
  parseRecent,
  rememberViewed,
  useRecentlyViewedRaw,
} from "@/lib/recently-viewed";

/**
 * «بازدیدهای اخیر»: ریل کالاهایی که همین بیننده اخیراً باز کرده.
 *
 * با `current` (صفحهٔ کالا یا پکیج) همان کالا ثبت می‌شود و خودش در ریل نمی‌آید.
 * تا چیزی برای نشان دادن نباشد، بخش ساخته نمی‌شود.
 */
export function RecentlyViewed({
  current,
}: {
  current?: { type: ItemType; id: number };
}) {
  const raw = useRecentlyViewedRaw();
  const currentType = current?.type;
  const currentId = current?.id;
  const currentKey = current === undefined ? null : `${currentType}:${currentId}`;
  const keys = parseRecent(raw).filter((key) => key !== currentKey);
  const cards = useShopCards(keys);

  useEffect(() => {
    if (currentType !== undefined && currentId !== undefined) {
      rememberViewed(currentType, currentId);
    }
  }, [currentType, currentId]);

  // پیش‌نمایش پرسش قبلی ممکن است کالایی تازه‌کنارگذاشته را هنوز داشته باشد.
  const items = (cards.data ?? []).filter((card) =>
    keys.includes(`${card.type}:${card.id}`),
  );

  if (keys.length === 0 || items.length === 0) return null;

  return (
    <section className="space-y-4" aria-label="بازدیدهای اخیر">
      <div className="flex items-center justify-between gap-3">
        <SectionHeader
          title="بازدیدهای اخیر"
          hint="کالاهایی که اخیراً دیدید"
          icon={<IconClock className="size-5" />}
        />
        <button
          type="button"
          onClick={clearViewed}
          className="text-ink-muted hover:text-ink hover:bg-page-tint shrink-0 rounded-xl px-3 py-1.5 text-xs transition"
        >
          پاک کردن
        </button>
      </div>
      <CardRail items={items} />
    </section>
  );
}
