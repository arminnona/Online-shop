"use client";

import Link from "next/link";
import { useParams } from "next/navigation";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { BuyBox, MobileBuyBar } from "@/components/shop/buy-box";
import { Gallery } from "@/components/shop/gallery";
import { IconHeadset, IconShield, IconTruck } from "@/components/shop/icons";
import { RelatedItems } from "@/components/shop/related-items";
import { Tabs, type Tab } from "@/components/shop/tabs";
import { Alert } from "@/components/ui/alert";
import { errorMessage } from "@/lib/api/errors";
import { useShopProduct } from "@/lib/api/shop";

/**
 * صفحه محصول.
 *
 * دو ستون روی دسکتاپ و یک ستون روی موبایل، با **جعبه خرید پیش از
 * توضیحات**: روی گوشی، چیزی که مشتری آمده انجام بدهد باید پیش از متن
 * بیاید، نه بعد از سه پاراگراف توضیح.
 *
 * توضیح و مشخصات و یادداشت‌ها **تب** شده‌اند و پشت سر هم نیستند. یک
 * کالای تجهیزات پزشکی می‌تواند بیست مشخصه و چند یادداشت داشته باشد؛
 * پشت هم چیدنشان یعنی صفحه‌ای که کسی تا تهش نمی‌رود. سه تب، سه سؤال
 * متفاوت‌اند و مشتری خودش می‌داند کدام را دارد.
 *
 * مشخصات و یادداشت‌ها هر دو از ادمین می‌آیند ولی جنسشان فرق دارد:
 * مشخصات ساختارمندند (دسته تعریفشان کرده و فیلتر رویشان کار می‌کند) و
 * یادداشت‌ها متن آزادند. پس جدا نشان داده می‌شوند.
 *
 * @see docs/SPEC.md بخش ۴ و ۱۸
 */
export default function ProductPage() {
  const params = useParams<{ slug: string }>();
  const product = useShopProduct(decodeURIComponent(params.slug));

  if (product.isLoading) {
    return <ProductSkeleton />;
  }

  if (product.isError || product.data === undefined) {
    return (
      <div className="space-y-4">
        <Alert tone="error">
          {product.isError ? errorMessage(product.error) : "این محصول پیدا نشد."}
        </Alert>
        <Link href="/" className="text-brand text-sm underline">
          بازگشت به فروشگاه
        </Link>
      </div>
    );
  }

  const item = product.data;
  const attributes = item.attributes.rows ?? [];

  const tabs: Tab[] = [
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
    {
      key: "attributes",
      label: "مشخصات",
      when: attributes.length > 0,
      body: (
        <dl className="glass-card divide-line max-w-2xl divide-y rounded-3xl">
          {attributes.map((row) => (
            <div key={row.name} className="flex gap-4 px-4 py-3 text-sm">
              <dt className="text-ink-muted w-36 shrink-0">{row.name}</dt>
              <dd className="min-w-0 flex-1">
                {formatValue(row.value)}
                {row.unit_label !== null && ` ${row.unit_label}`}
              </dd>
            </div>
          ))}
        </dl>
      ),
    },
    {
      key: "notes",
      label: "اطلاعات بیشتر",
      when: item.notes.length > 0,
      body: (
        <div className="grid max-w-4xl gap-3 sm:grid-cols-2">
          {item.notes.map((note) => (
            <article key={note.title} className="glass-card space-y-1.5 rounded-3xl p-4">
              <h3 className="text-sm font-bold">{note.title}</h3>
              <p className="text-ink-muted text-sm leading-7 whitespace-pre-line">
                {note.body}
              </p>
            </article>
          ))}
        </div>
      ),
    },
  ];

  return (
    <div className="space-y-10">
      <Breadcrumbs
        trail={[
          { label: "فروشگاه", href: "/" },
          ...(item.category !== null
            ? [
                {
                  label: item.category.name,
                  href: `/categories/${encodeURIComponent(item.category.slug)}`,
                },
              ]
            : []),
          { label: item.name },
        ]}
      />

      <div className="grid gap-6 lg:grid-cols-[1fr_24rem] lg:items-start">
        <div className="space-y-6">
          <Gallery images={item.gallery} name={item.name} />
        </div>

        <div id="buy" className="space-y-4 lg:sticky lg:top-40">
          <header className="space-y-2">
            <h1 className="text-xl leading-8 font-bold sm:text-2xl">{item.name}</h1>

            <div className="flex flex-wrap items-center gap-2">
              {item.brand !== null && (
                <span className="text-ink-muted text-sm">برند: {item.brand}</span>
              )}

              {item.is_tax_exempt && (
                <span className="pill bg-page-tint text-ink-muted">معاف از مالیات</span>
              )}
            </div>
          </header>

          <BuyBox
            itemType="product"
            itemId={item.id}
            unitPriceRial={item.unit_price_rial}
            compareAtRial={item.compare_at_rial}
            isAvailable={item.is_available}
            availableQty={item.available_qty}
            unitName={item.unit_name}
            salesUnits={item.sales_units}
            creditPerUnitRial={item.credit_per_unit_rial}
            remainingThisMonth={item.limits.remaining_this_month}
          />

          <TrustStrip />
        </div>
      </div>

      <Tabs tabs={tabs} />

      {item.category !== null && (
        <RelatedItems
          categorySlug={item.category.slug}
          excludeType="product"
          excludeId={item.id}
        />
      )}

      <MobileBuyBar
        unitPriceRial={item.unit_price_rial}
        compareAtRial={item.compare_at_rial}
        isAvailable={item.is_available}
      />
    </div>
  );
}

/**
 * سه قول زیر جعبه خرید.
 *
 * جایشان اینجاست و نه در پابرگ: مشتری همین‌جا مردد است و همین‌جا باید
 * جوابش را ببیند.
 */
function TrustStrip() {
  const items = [
    { icon: IconTruck, label: "ارسال به سراسر کشور" },
    { icon: IconShield, label: "اصالت کالا" },
    { icon: IconHeadset, label: "مشاوره پیش از خرید" },
  ];

  return (
    <ul className="glass-card divide-line divide-y rounded-3xl">
      {items.map((one) => (
        <li key={one.label} className="flex items-center gap-3 px-4 py-3">
          <one.icon className="text-brand size-4.5 shrink-0" />
          <span className="text-sm">{one.label}</span>
        </li>
      ))}
    </ul>
  );
}

function ProductSkeleton() {
  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_24rem]" aria-hidden>
      <div className="skeleton aspect-square rounded-3xl" />
      <div className="space-y-3">
        <div className="skeleton h-7 w-3/4 rounded" />
        <div className="skeleton h-4 w-1/3 rounded" />
        <div className="skeleton h-48 rounded-3xl" />
      </div>
    </div>
  );
}

/**
 * مقدار مشخصه می‌تواند متن، عدد، بله/خیر یا فهرست باشد.
 *
 * نوعش در تعریف دسته است و اینجا در دست نیست، پس از خود مقدار خوانده
 * می‌شود — همان کاری که پنل ادمین هم می‌کند.
 */
function formatValue(value: unknown): string {
  if (typeof value === "boolean") return value ? "دارد" : "ندارد";
  if (Array.isArray(value)) return value.join("، ");
  if (value === null || value === undefined) return "—";

  return String(value);
}
