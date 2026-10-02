"use client";

import Link from "next/link";
import { useParams } from "next/navigation";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { BuyBox, MobileBuyBar } from "@/components/shop/buy-box";
import { Gallery } from "@/components/shop/gallery";
import {
  IconArrowLeft,
  IconBox,
  IconHeadset,
  IconShield,
  IconTruck,
} from "@/components/shop/icons";
import { Tabs, type Tab } from "@/components/shop/tabs";
import { Alert } from "@/components/ui/alert";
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
 * فهرست اجزا **بالاتر از توضیح** می‌آید و تب اول است: چیزی که مشتری
 * پیش از هر چیز می‌خواهد بداند این است که داخل پکیج چیست.
 *
 * @see docs/SPEC.md بخش ۵ و ۱۸ — docs/DECISIONS.md تصمیم ۵۰
 */
export default function PackagePage() {
  const params = useParams<{ slug: string }>();
  const result = useShopPackage(decodeURIComponent(params.slug));

  if (result.isLoading) {
    return (
      <div className="grid gap-6 lg:grid-cols-[1fr_24rem]" aria-hidden>
        <div className="skeleton aspect-square rounded-3xl" />
        <div className="space-y-3">
          <div className="skeleton h-7 w-3/4 rounded" />
          <div className="skeleton h-48 rounded-3xl" />
        </div>
      </div>
    );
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

  const tabs: Tab[] = [
    {
      key: "items",
      label: "اجزای پکیج",
      when: item.items.length > 0,
      body: (
        <div className="space-y-3">
          <p className="text-ink-muted text-xs">
            ظرفیت پکیج را کم‌موجودترین جزئش تعیین می‌کند.
          </p>

          <ul className="glass-card divide-line max-w-2xl divide-y rounded-3xl">
            {item.items.map((row) => (
              <li
                key={row.product_slug}
                className="group flex items-center gap-3 px-4 py-3"
              >
                <span className="bg-brand-tint text-brand grid size-9 shrink-0 place-items-center rounded-xl">
                  <IconBox className="size-4.5" />
                </span>

                <Link
                  href={`/products/${encodeURIComponent(row.product_slug)}`}
                  className="group-hover:text-brand min-w-0 flex-1 truncate text-sm transition"
                >
                  {row.product_name}
                </Link>

                <span className="text-ink-muted shrink-0 text-sm" data-numeric>
                  {toPersianDigits(row.qty)} {row.unit_name ?? "عدد"}
                </span>

                <IconArrowLeft className="text-ink-muted size-4 shrink-0 opacity-0 transition group-hover:opacity-100" />
              </li>
            ))}
          </ul>
        </div>
      ),
    },
    {
      key: "description",
      label: "توضیح",
      when: item.description !== null && item.description !== "",
      body: (
        <p className="max-w-3xl text-sm leading-8 whitespace-pre-line">
          {item.description}
        </p>
      ),
    },
  ];

  return (
    <div className="space-y-10">
      <Breadcrumbs
        trail={[
          { label: "فروشگاه", href: "/" },
          { label: "پکیج‌ها", href: "/" },
          { label: item.name },
        ]}
      />

      <div className="grid gap-6 lg:grid-cols-[1fr_24rem] lg:items-start">
        <div className="space-y-6">
          <Gallery images={item.gallery} name={item.name} />
        </div>

        <div id="buy" className="space-y-4 lg:sticky lg:top-40">
          <header className="space-y-2">
            <span className="pill bg-brand/85 font-medium text-white">پکیج</span>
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

          <ul className="glass-card divide-line divide-y rounded-3xl">
            {[
              { icon: IconTruck, label: "ارسال به سراسر کشور" },
              { icon: IconShield, label: "اصالت کالا" },
              { icon: IconHeadset, label: "مشاوره پیش از خرید" },
            ].map((one) => (
              <li key={one.label} className="flex items-center gap-3 px-4 py-3">
                <one.icon className="text-brand size-4.5 shrink-0" />
                <span className="text-sm">{one.label}</span>
              </li>
            ))}
          </ul>
        </div>
      </div>

      <Tabs tabs={tabs} />

      <MobileBuyBar
        unitPriceRial={item.unit_price_rial}
        compareAtRial={item.compare_at_rial}
        isAvailable={item.is_available}
      />
    </div>
  );
}
