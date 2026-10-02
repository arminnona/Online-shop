"use client";

import { IconSpark } from "@/components/shop/icons";
import { CardRail } from "@/components/shop/product-card";
import { SectionHeader } from "@/components/shop/section";
import { useCategoryPage } from "@/lib/api/shop";

/**
 * «کالاهای مشابه» — هم‌دسته‌های همین کالا.
 *
 * **داده واقعی است و نه فهرستی ساختگی:** همان درخواست صفحه دسته زده
 * می‌شود و خودِ کالا از نتیجه بیرون کشیده می‌شود. پس همه قاعده‌های
 * دیدن هم رعایت می‌شوند — کالای مخفی یا کالایی که گروه این مشتری
 * اجازه دیدنش را ندارد، اینجا هم نمی‌آید، بی آنکه شرطی دوباره نوشته
 * شود.
 *
 * این کامپوننت فقط وقتی رندر می‌شود که کالا دسته داشته باشد، پس
 * `useCategoryPage` هیچ‌وقت با نامک خالی صدا زده نمی‌شود — قاعده
 * هوک‌ها هم با همین جدا بودنِ کامپوننت رعایت می‌ماند.
 *
 * اگر بعد از حذف خودِ کالا چیزی نماند، بخش **کلاً** ساخته نمی‌شود:
 * سرتیتری با زیر خالی، بدتر از نبودن بخش است.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export function RelatedItems({
  categorySlug,
  excludeType,
  excludeId,
}: {
  categorySlug: string;
  excludeType: "product" | "package";
  excludeId: number;
}) {
  const result = useCategoryPage(categorySlug, {});

  const items = (result.data?.items ?? [])
    .filter((one) => !(one.type === excludeType && one.id === excludeId))
    .slice(0, 12);

  if (result.isLoading) {
    return (
      <div className="rail -mx-4 px-4" aria-hidden>
        {Array.from({ length: 5 }, (_, index) => (
          <div
            key={index}
            className="glass-card w-44 overflow-hidden rounded-3xl sm:w-52"
          >
            <div className="skeleton aspect-square" />
            <div className="space-y-2 p-3.5">
              <div className="skeleton h-4 rounded" />
              <div className="skeleton h-5 w-1/2 rounded" />
            </div>
          </div>
        ))}
      </div>
    );
  }

  if (items.length === 0) {
    return null;
  }

  return (
    <section className="space-y-4">
      <SectionHeader
        title="کالاهای مشابه"
        hint="از همین دسته"
        icon={<IconSpark className="size-5" />}
        href={`/categories/${encodeURIComponent(categorySlug)}`}
      />
      <CardRail items={items} />
    </section>
  );
}
