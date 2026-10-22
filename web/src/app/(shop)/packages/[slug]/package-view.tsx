"use client";

import { ChequeBadge } from "@/components/shop/cheque-badge";

import Link from "next/link";
import { notFound } from "next/navigation";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { BuyBox } from "@/components/shop/buy-box";
import { Gallery } from "@/components/shop/gallery";
import {
  IconBox,
  IconHeadset,
  IconShield,
  IconStar,
  IconTruck,
} from "@/components/shop/icons";
import { RecentlyViewed } from "@/components/shop/recently-viewed";
import { ReviewsSection } from "@/components/shop/reviews-section";
import { Tabs, type Tab } from "@/components/shop/tabs";
import { Alert } from "@/components/ui/alert";
import { ApiError, errorMessage } from "@/lib/api/errors";
import { cn } from "@/lib/cn";
import { useShopPackage, type ShopPackage } from "@/lib/api/shop";
import { toPersianDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * صفحه پکیج: اجزا و ظرفیت.
 *
 * **ظرفیت از کمترین جزء درمی‌آید** و ستون دیتابیس نیست؛ سرور هر بار
 * حسابش می‌کند. پس «فقط N عدد باقی مانده» پکیج، در واقع می‌گوید از
 * کم‌موجودترین جزئش چند دست کامل درمی‌آید.
 *
 * **قیمت هر جزء در پکیج** کنارش می‌آید، با قیمت خودِ کالا در کاتالوگ
 * خط‌خورده بالایش — خواسته کاربر، ۱۴۰۵/۰۷/۱۲. عددی که اینجا می‌آید
 * همان تقسیم واقعی حسابداری است (`PackageShares`)، نه تخمینی جدا.
 *
 * فهرست اجزا **بالاتر از توضیح** می‌آید و تب اول است: چیزی که مشتری
 * پیش از هر چیز می‌خواهد بداند این است که داخل پکیج چیست.
 *
 * @see docs/SPEC.md بخش ۵ و ۱۸ — docs/DECISIONS.md تصمیم ۵۰
 */
export function PackageView({
  slug,
  initialData,
}: {
  slug: string;
  initialData?: ShopPackage;
}) {
  const result = useShopPackage(slug, initialData);

  if (result.error instanceof ApiError && result.error.status === 404) {
    notFound();
  }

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

          <ul className="glass-card divide-line divide-y rounded-3xl">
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

                {row.price_in_package_rial !== null && (
                  <span className="flex shrink-0 flex-col items-end text-sm" data-numeric>
                    <span className="text-ink-muted/70 text-xs line-through">
                      <Money rial={row.catalog_price_rial} />
                    </span>
                    <span className="text-brand font-bold">
                      <Money rial={row.price_in_package_rial} />
                    </span>
                  </span>
                )}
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
      body: <p className="text-sm leading-8 whitespace-pre-line">{item.description}</p>,
    },
    {
      key: "notes",
      label: "اطلاعات بیشتر",
      when: item.notes.length > 0,
      body: (
        <ul className="glass-card divide-line divide-y rounded-3xl">
          {item.notes.map((note) => (
            <li
              key={note.title}
              className="hover:bg-page-tint grid grid-cols-1 items-center gap-x-10 gap-y-1 px-5 py-4 text-sm transition-colors sm:grid-cols-[minmax(9rem,14rem)_1fr]"
            >
              <h3 className="font-bold">{note.title}</h3>
              <p className="text-ink-muted leading-7 whitespace-pre-line">{note.body}</p>
            </li>
          ))}
        </ul>
      ),
    },
    {
      key: "reviews",
      label: `نظرات (${toPersianDigits(item.rating.count)})`,
      when: true,
      body: <ReviewsSection itemType="package" itemId={item.id} itemSlug={item.slug} />,
    },
  ];

  return (
    <div className="space-y-10">
      {/*
        سربرگ، چیدمان و چسبندگیِ جعبهٔ خرید همان صفحهٔ محصول است — دو
        صفحه که یک کار می‌کنند نباید دو زبان بصری داشته باشند.
        @see src/app/(shop)/products/[slug]/product-view.tsx
      */}
      <header className="space-y-4">
        <Breadcrumbs
          trail={[
            { label: "فروشگاه", href: "/" },
            { label: "پکیج‌ها", href: "/" },
          ]}
        />

        <div className="space-y-2.5">
          <span className="pill bg-brand/85 font-medium text-white">پکیج</span>

          <div className="flex flex-wrap items-center gap-3">
            <h1 className="text-xl leading-8 font-bold sm:text-2xl">{item.name}</h1>

            {item.cheque_available === true && (
              <ChequeBadge days={item.cheque_price?.max_cheque_days} />
            )}
          </div>

          <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            {item.rating.count > 0 && (
              <span className="text-ink-muted flex items-center gap-1.5 text-sm">
                <IconStar className="size-4 fill-amber-400 text-amber-400" />
                {toPersianDigits(item.rating.average.toFixed(1))}
                <span className="opacity-70">
                  ({toPersianDigits(item.rating.count)} نظر)
                </span>
              </span>
            )}

            <span
              className={cn(
                "flex items-center gap-1.5 text-sm",
                item.is_available
                  ? "text-emerald-600 dark:text-emerald-400"
                  : "text-ink-muted",
              )}
            >
              <span
                aria-hidden
                className={cn(
                  "size-1.5 rounded-full",
                  item.is_available ? "bg-emerald-500" : "bg-ink-muted",
                )}
              />
              {item.is_available ? "موجود" : "ناموجود"}
            </span>

            <span className="text-ink-muted text-sm">
              {toPersianDigits(item.items.length)} جزء
            </span>
          </div>
        </div>

        <hr className="rule-fade" />
      </header>

      <div className="lg:grid lg:grid-cols-[1fr_24rem] lg:gap-6">
        <div className="max-w-md space-y-6 lg:col-start-1 lg:row-start-1">
          <Gallery images={item.gallery} name={item.name} />
        </div>

        <div
          id="buy"
          className="mt-6 lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:mt-0"
        >
          <div className="space-y-4 lg:sticky lg:top-36">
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
              chequePrice={item.cheque_price ?? null}
              chequeCanBuy={item.cheque_can_buy ?? true}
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

        <div className="mt-10 lg:col-start-1 lg:row-start-2">
          <Tabs tabs={tabs} />
        </div>
      </div>

      <RecentlyViewed current={{ type: "package", id: item.id }} />
    </div>
  );
}
