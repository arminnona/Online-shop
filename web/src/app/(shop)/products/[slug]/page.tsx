"use client";

import Link from "next/link";
import { useParams } from "next/navigation";

import { BuyBox } from "@/components/shop/buy-box";
import { Gallery } from "@/components/shop/gallery";
import { Alert } from "@/components/ui/alert";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { useShopProduct } from "@/lib/api/shop";

/**
 * صفحه محصول.
 *
 * دو ستون روی دسکتاپ و یک ستون روی موبایل، با **جعبه خرید پیش از
 * توضیحات**: روی گوشی، چیزی که مشتری آمده انجام بدهد باید پیش از متن
 * بیاید، نه بعد از سه پاراگراف توضیح.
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
    return <LoadingBlock />;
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

  return (
    <div className="space-y-8">
      <nav className="text-ink-muted flex flex-wrap items-center gap-1 text-xs">
        <Link href="/" className="hover:underline">
          فروشگاه
        </Link>
        {item.category !== null && (
          <>
            <span aria-hidden>/</span>
            <Link
              href={`/categories/${encodeURIComponent(item.category.slug)}`}
              className="hover:underline"
            >
              {item.category.name}
            </Link>
          </>
        )}
      </nav>

      <div className="grid gap-6 lg:grid-cols-[1fr_22rem] lg:items-start">
        <div className="space-y-6">
          <Gallery images={item.gallery} name={item.name} />
        </div>

        <div className="space-y-4 lg:sticky lg:top-24">
          <header className="space-y-1">
            <h1 className="text-xl leading-8 font-bold sm:text-2xl">{item.name}</h1>

            {item.brand !== null && (
              <p className="text-ink-muted text-sm">برند: {item.brand}</p>
            )}

            {item.is_tax_exempt && (
              <span className="pill bg-page-tint text-ink-muted">معاف از مالیات</span>
            )}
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
        </div>
      </div>

      {item.description !== null && item.description !== "" && (
        <section className="space-y-2">
          <h2 className="text-lg font-bold">توضیح</h2>
          <p className="max-w-3xl text-sm leading-7 whitespace-pre-line">
            {item.description}
          </p>
        </section>
      )}

      {attributes.length > 0 && (
        <section className="space-y-3">
          <h2 className="text-lg font-bold">مشخصات</h2>

          <dl className="glass-card divide-line max-w-2xl divide-y rounded-2xl">
            {attributes.map((row) => (
              <div key={row.name} className="flex gap-4 px-4 py-2.5 text-sm">
                <dt className="text-ink-muted w-36 shrink-0">{row.name}</dt>
                <dd className="min-w-0 flex-1">
                  {formatValue(row.value)}
                  {row.unit_label !== null && ` ${row.unit_label}`}
                </dd>
              </div>
            ))}
          </dl>
        </section>
      )}

      {item.notes.length > 0 && (
        <section className="space-y-3">
          <h2 className="text-lg font-bold">اطلاعات بیشتر</h2>

          <div className="grid max-w-4xl gap-3 sm:grid-cols-2">
            {item.notes.map((note) => (
              <article key={note.title} className="glass-card space-y-1 rounded-2xl p-4">
                <h3 className="text-sm font-medium">{note.title}</h3>
                <p className="text-ink-muted text-sm leading-6 whitespace-pre-line">
                  {note.body}
                </p>
              </article>
            ))}
          </div>
        </section>
      )}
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
