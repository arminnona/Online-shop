"use client";

import Link from "next/link";
import { useParams } from "next/navigation";

import { BuyBox } from "@/components/shop/buy-box";
import { Gallery } from "@/components/shop/gallery";
import { Alert } from "@/components/ui/alert";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { useShopPackage } from "@/lib/api/shop";
import { toPersianDigits } from "@/lib/format";

/**
 * صفحه پکیج: اجزا و ظرفیت.
 *
 * **ظرفیت از کمترین جزء درمی‌آید** و ستون دیتابیس نیست؛ سرور هر بار
 * حسابش می‌کند. پس «فقط N عدد باقی مانده» پکیج، در واقع می‌گوید از
 * کم‌موجودترین جزئش چند دست کامل درمی‌آید.
 *
 * **قیمت اجزا نشان داده نمی‌شود.** قیمت پکیج مستقل از اجزای آن است و
 * جمع قیمت اجزا عدد بی‌معنایی است که مشتری با قیمت پکیج مقایسه‌اش
 * می‌کند و نتیجه گمراه‌کننده می‌گیرد.
 *
 * @see docs/SPEC.md بخش ۵ و ۱۸ — docs/DECISIONS.md تصمیم ۵۰
 */
export default function PackagePage() {
  const params = useParams<{ slug: string }>();
  const result = useShopPackage(decodeURIComponent(params.slug));

  if (result.isLoading) {
    return <LoadingBlock />;
  }

  if (result.isError || result.data === undefined) {
    return (
      <div className="space-y-4">
        <Alert tone="error">
          {result.isError ? errorMessage(result.error) : "این پکیج پیدا نشد."}
        </Alert>
        <Link href="/" className="text-brand text-sm underline">
          بازگشت به فروشگاه
        </Link>
      </div>
    );
  }

  const item = result.data;

  return (
    <div className="space-y-8">
      <div className="grid gap-6 lg:grid-cols-[1fr_22rem] lg:items-start">
        <div className="space-y-6">
          <Gallery images={item.gallery} name={item.name} />
        </div>

        <div className="space-y-4 lg:sticky lg:top-24">
          <header className="space-y-1">
            <span className="pill bg-brand/85 text-white">پکیج</span>
            <h1 className="text-xl leading-8 font-bold sm:text-2xl">{item.name}</h1>
          </header>

          <BuyBox
            itemType="package"
            itemId={item.id}
            unitPriceRial={item.unit_price_rial}
            compareAtRial={item.compare_at_rial}
            isAvailable={item.is_available}
            availableQty={item.available_qty}
            unitName="پکیج"
            creditPerUnitRial={item.credit_per_unit_rial}
            remainingThisMonth={item.limits.remaining_this_month}
          />
        </div>
      </div>

      <section className="space-y-3">
        <div className="flex flex-wrap items-baseline gap-x-3">
          <h2 className="text-lg font-bold">این پکیج چه چیزهایی دارد</h2>
          <span className="text-ink-muted text-xs">
            ظرفیت پکیج را کم‌موجودترین جزئش تعیین می‌کند.
          </span>
        </div>

        <ul className="glass-card divide-line max-w-2xl divide-y rounded-2xl">
          {item.items.map((row) => (
            <li
              key={row.product_slug}
              className="flex items-center gap-3 px-4 py-3 text-sm"
            >
              <Link
                href={`/products/${encodeURIComponent(row.product_slug)}`}
                className="min-w-0 flex-1 truncate hover:underline"
              >
                {row.product_name}
              </Link>

              <span className="text-ink-muted shrink-0" data-numeric>
                {toPersianDigits(row.qty)} {row.unit_name ?? "عدد"}
              </span>
            </li>
          ))}
        </ul>
      </section>

      {item.description !== null && item.description !== "" && (
        <section className="space-y-2">
          <h2 className="text-lg font-bold">توضیح</h2>
          <p className="max-w-3xl text-sm leading-7 whitespace-pre-line">
            {item.description}
          </p>
        </section>
      )}
    </div>
  );
}
