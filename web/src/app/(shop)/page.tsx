"use client";

import Link from "next/link";

import { discountPercent, Price } from "@/components/shop/price";
import { CardGrid, CardGridSkeleton } from "@/components/shop/product-card";
import { Alert } from "@/components/ui/alert";
import { errorMessage } from "@/lib/api/errors";
import { itemHref, useBrand, useFestival, useHome } from "@/lib/api/shop";
import { toPersianDigits } from "@/lib/format";

/**
 * صفحه اصلی: بنر، دسته‌ها، جشنواره، جدیدترین‌ها و پکیج‌ها.
 *
 * **بخش جشنواره فقط وقتی ساخته می‌شود که سرور بگوید.** شرطش پیچیده است
 * — دست‌کم یک کالای فعال و دیدنی و **موجود** در جشنواره — و سرور آن را
 * در یک پرچم خلاصه می‌کند. تکرار شرط در فرانت یعنی روزی بخشی خالی
 * نمایش داده شود.
 *
 * بخش‌ها ترتیب دارند و دلیلش هم ترتیب است: تخفیف اول، چون چیزی است که
 * مشتری برایش برمی‌گردد؛ بعد جدیدترین‌ها؛ پکیج‌ها آخر، چون انتخاب
 * سنگین‌تری هستند.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export default function HomePage() {
  const brand = useBrand();
  const home = useHome();
  const festival = useFestival();

  return (
    <div className="space-y-10">
      <Hero name={brand.data?.name ?? "فروشگاه"} tagline={brand.data?.tagline ?? null} />

      {home.isError && <Alert tone="error">{errorMessage(home.error)}</Alert>}

      {(home.data?.categories ?? []).length > 0 && (
        <Section title="دسته‌ها">
          <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            {(home.data?.categories ?? []).map((category) => (
              <li key={category.id}>
                <Link
                  href={`/categories/${encodeURIComponent(category.slug)}`}
                  className="glass-card flex h-full flex-col items-center gap-2 rounded-2xl p-3 text-center transition hover:-translate-y-0.5"
                >
                  <div className="bg-page-tint size-14 overflow-hidden rounded-xl">
                    {category.image !== null && (
                      // تصویرها با Caddy از دیسک API سرو می‌شوند.
                      // eslint-disable-next-line @next/next/no-img-element
                      <img
                        src={category.image.thumb_url}
                        alt={category.image.alt ?? category.name}
                        loading="lazy"
                        className="size-full object-cover"
                      />
                    )}
                  </div>
                  <span className="text-sm leading-5 font-medium">{category.name}</span>
                </Link>
              </li>
            ))}
          </ul>
        </Section>
      )}

      {festival.data?.is_visible === true && (
        <Section title="جشنواره" hint={endsHint(festival.data.ends_at)}>
          <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
            {festival.data.items.slice(0, 12).map((item) => {
              const off = discountPercent(item.unit_price_rial, item.compare_at_rial);

              return (
                <li key={`${item.type}-${item.id}`}>
                  <Link
                    href={itemHref(item)}
                    className="glass-card flex h-full flex-col gap-2 rounded-2xl p-3 transition hover:-translate-y-0.5"
                  >
                    <div className="flex items-start justify-between gap-2">
                      <h3 className="text-sm leading-5 font-medium" data-clamp="2">
                        {item.name}
                      </h3>
                      {off !== null && (
                        <span className="pill shrink-0 bg-rose-600/90 text-white">
                          {toPersianDigits(off)}٪
                        </span>
                      )}
                    </div>

                    <Price
                      className="mt-auto"
                      rial={item.unit_price_rial}
                      compareAtRial={item.compare_at_rial}
                    />
                  </Link>
                </li>
              );
            })}
          </ul>
        </Section>
      )}

      <Section title="جدیدترین‌ها">
        {home.isLoading ? (
          <CardGridSkeleton />
        ) : (home.data?.newest ?? []).length === 0 ? (
          <Alert tone="info">هنوز کالایی برای نمایش نیست.</Alert>
        ) : (
          <CardGrid items={home.data?.newest ?? []} />
        )}
      </Section>

      {(home.data?.packages ?? []).length > 0 && (
        <Section title="پکیج‌ها" hint="قیمت پکیج مستقل از اجزای آن است.">
          <CardGrid items={home.data?.packages ?? []} />
        </Section>
      )}
    </div>
  );
}

function Hero({ name, tagline }: { name: string; tagline: string | null }) {
  return (
    <section className="brand-wash relative overflow-hidden rounded-3xl px-6 py-12 text-white sm:px-10 sm:py-16">
      {/* دو حلقه نوری: عمق می‌دهند بدون اینکه تصویری بارگذاری شود. */}
      <div
        aria-hidden
        className="absolute -start-24 -top-24 size-72 rounded-full bg-white/10 blur-2xl"
      />
      <div
        aria-hidden
        className="absolute -end-16 -bottom-32 size-80 rounded-full bg-white/10 blur-3xl"
      />

      <div className="relative max-w-2xl space-y-3">
        <h1 className="text-2xl leading-9 font-bold sm:text-4xl sm:leading-tight">
          {name}
        </h1>
        <p className="text-base leading-7 text-white/85">
          {tagline !== null && tagline !== ""
            ? tagline
            : "خرید عمده تجهیزات پزشکی، با قیمت گروه خودتان."}
        </p>
      </div>
    </section>
  );
}

function Section({
  title,
  hint,
  children,
}: {
  title: string;
  hint?: string | null;
  children: React.ReactNode;
}) {
  return (
    <section className="space-y-3">
      <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
        <h2 className="text-lg font-bold">{title}</h2>
        {hint !== null && hint !== undefined && (
          <span className="text-ink-muted text-xs">{hint}</span>
        )}
      </div>

      {children}
    </section>
  );
}

/**
 * «تا پایان جشنواره».
 *
 * شمارش معکوس ثانیه‌به‌ثانیه نگذاشتیم: روی خرید عمده فشار ساختگی
 * می‌آورد و هر ثانیه یک رندر می‌خواهد. عدد روز کافی است.
 */
function endsHint(endsAt: string | null): string | null {
  if (endsAt === null) return null;

  const days = Math.ceil((new Date(endsAt).getTime() - Date.now()) / 86_400_000);

  if (days < 0) return null;
  if (days === 0) return "امروز تمام می‌شود";

  return `${toPersianDigits(days)} روز مانده`;
}
