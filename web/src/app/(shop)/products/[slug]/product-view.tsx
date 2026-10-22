"use client";

import { BrandChip } from "@/components/shop/brand-chip";
import { ChequeBadge } from "@/components/shop/cheque-badge";

import Link from "next/link";
import { notFound } from "next/navigation";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { BuyBox } from "@/components/shop/buy-box";
import { Gallery } from "@/components/shop/gallery";
import { IconHeadset, IconShield, IconStar, IconTruck } from "@/components/shop/icons";
import { LikeButton } from "@/components/shop/like-button";
import { RecentlyViewed } from "@/components/shop/recently-viewed";
import { RelatedItems } from "@/components/shop/related-items";
import { ReviewsSection } from "@/components/shop/reviews-section";
import { Tabs, type Tab } from "@/components/shop/tabs";
import { Alert } from "@/components/ui/alert";
import { ApiError, errorMessage } from "@/lib/api/errors";
import { cn } from "@/lib/cn";
import { useShopProduct, type ShopProduct } from "@/lib/api/shop";
import { toPersianDigits } from "@/lib/format";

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
export function ProductView({
  slug,
  initialData,
}: {
  slug: string;
  initialData?: ShopProduct;
}) {
  const product = useShopProduct(slug, initialData);

  if (product.error instanceof ApiError && product.error.status === 404) {
    notFound();
  }

  if (product.isLoading) {
    return <ProductSkeleton />;
  }

  if (product.isError || product.data === undefined) {
    return (
      <div className="space-y-4">
        <Alert tone="error">
          {product.isError ? errorMessage(product.error) : "این محصول پیدا نشد."}
        </Alert>
        <Link href="/" className="text-brand-fg text-sm underline">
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
      body: <p className="text-sm leading-8 whitespace-pre-line">{item.description}</p>,
    },
    {
      key: "attributes",
      label: "مشخصات",
      when: attributes.length > 0,
      body: (
        <dl className="glass-card grid gap-x-10 gap-y-0 rounded-3xl p-2 sm:grid-cols-2">
          {attributes.map((row) => (
            <div
              key={row.name}
              className="border-line grid grid-cols-[11rem_1fr] items-center gap-6 border-b px-3 py-3.5 text-sm"
            >
              <dt className="text-ink-muted">{row.name}</dt>
              <dd className="min-w-0">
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
        /*
          عنوان و متن **دو ستون** هستند و نه دو تکه که کنار هم افتاده‌اند.
          قبلاً `flex` با `gap` کوچک بود: عنوان و توضیح چنان به هم
          می‌چسبیدند که در یک نگاه یک جمله دیده می‌شدند. حالا ستون عنوان
          عرض ثابت و سخاوتمند دارد و هر دو **عمودی وسط** می‌نشینند، پس
          توضیح چندخطی هم عنوان را بالا نمی‌کشد.
        */
        <ul className="glass-card divide-line divide-y rounded-3xl">
          {item.notes.map((note) => (
            <li
              key={note.title}
              className="hover:bg-brand-tint grid grid-cols-1 items-center gap-x-10 gap-y-1 px-5 py-4 text-sm transition-colors sm:grid-cols-[minmax(9rem,14rem)_1fr]"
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
      body: <ReviewsSection itemType="product" itemId={item.id} itemSlug={item.slug} />,
    },
  ];

  return (
    <div className="space-y-10">
      {/*
        سربرگ صفحه: مسیر، نام، امتیاز و نشان‌ها — همه **یک‌جا** و بالای
        هر دو ستون.

        قبلاً نام و امتیاز داخل ستون خرید بودند و بالای صفحه فقط یک
        خط مسیر ریز می‌ماند: صفحه از بالا خالی شروع می‌شد و نام محصول
        هم‌وزن قیمت دیده می‌شد، در حالی که نام **عنوان صفحه** است. حالا
        که بالا آمده، دو ستون زیرش هم از یک ارتفاع شروع می‌کنند.

        مسیر به همین دلیل **به نام محصول ختم نمی‌شود**: نام، یک خط
        پایین‌تر و درشت‌تر نوشته شده و تکرارش در انتهای مسیر فقط همان
        کلمه را دو بار پشت سر هم می‌گذارد. مسیر تا دسته می‌آید و نام،
        خودش قدم بعدی است.
      */}
      <header className="space-y-4">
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
          ]}
        />

        <div className="space-y-2.5">
          {/*
            دکمهٔ علاقه‌مندی **کنار نام** است و نه در لبهٔ دور سربرگ.
            با `justify-between` آن‌قدر از نام فاصله می‌گرفت که روی
            نمایشگر پهن اصلاً دیده نمی‌شد — دکمه‌ای که به یک چیز مشخص
            مربوط است باید کنار همان چیز بنشیند.
          */}
          <div className="flex min-w-0 items-center gap-3">
            <h1 className="min-w-0 text-xl leading-8 font-bold sm:text-2xl">
              {item.name}
            </h1>

            {item.cheque_available === true && (
              <ChequeBadge days={item.cheque_price?.max_cheque_days} />
            )}

            <LikeButton
              productId={item.id}
              productSlug={item.slug}
              isWishlisted={item.is_wishlisted}
            />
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

            {item.brand !== null && <BrandChip brand={item.brand} />}

            {/*
                موجودی اینجا هم می‌آید با اینکه جعبه خرید هم داردش: آن
                یکی کنار دکمه است و این یکی کنار نام — مشتری پیش از
                اسکرول باید بداند اصلاً خریدنی هست یا نه.
              */}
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

            {item.is_tax_exempt && (
              <span className="pill bg-page-tint text-ink-muted">معاف از مالیات</span>
            )}
          </div>
        </div>

        <hr className="rule-fade" />
      </header>

      {/*
        شبکهٔ دو ستونی با **جایگذاری صریح**.

        ستون خرید `row-span-2` است و از بالای گالری تا ته تب‌ها کشیده
        می‌شود؛ داخلش یک لایهٔ `sticky` می‌نشیند. نتیجه این است که جعبهٔ
        خرید **تا پایین تب‌ها همراه اسکرول می‌آید** و مشتری که نظرات را
        خوانده، برای زدن «افزودن به سبد» لازم نیست برگردد بالا. پیش از
        این تب‌ها بیرون شبکه بودند، پس به محض رسیدن به آن‌ها جعبهٔ خرید
        از صفحه بیرون می‌رفت.

        جایگذاری با `col-start`/`row-start` است و نه ترتیب طبیعی، چون
        ترتیب DOM باید **برای موبایل** درست بماند: عکس، بعد جعبهٔ خرید،
        بعد توضیحات. روی گوشی هیچ شبکه‌ای در کار نیست و همین ترتیب
        خوانده می‌شود — کاری که مشتری آمده انجام دهد، پیش از سه پاراگراف
        متن می‌آید.

        تب‌ها در ستون اول (`1fr`) هستند و نه زیر کل صفحه، پس عرضشان تا
        نزدیکی کارت قیمت می‌رسد و نه تا لبهٔ صفحه.
      */}
      <div className="lg:grid lg:grid-cols-[1fr_24rem] lg:gap-6">
        <div className="max-w-md space-y-6 lg:col-start-1 lg:row-start-1">
          <Gallery images={item.gallery} name={item.name} />

          {/*
            چند مشخصهٔ اول، همین‌جا زیر عکس.

            تکرار تبِ «مشخصات» است و عمدی: ستون چپ فقط یک عکس بود و
            کنار یک جعبه خرید بلند، خالی می‌ماند. مشتری هم معمولاً دو
            سه عدد کلیدی را می‌خواهد و نه کل جدول — بقیه‌اش یک کلیک
            پایین‌تر است.
          */}
          {attributes.length > 0 && <KeySpecs rows={attributes.slice(0, 5)} />}
        </div>

        <div
          id="buy"
          className="mt-6 lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:mt-0"
        >
          {/*
            `top-36` یعنی ۹rem: سربرگ چسبان فروشگاه روی دسکتاپ حدود
            ۷rem است (یک ردیف ۶۴ پیکسلی به‌علاوه نوار دسته‌ها)، پس با
            `top-28` کارت دقیقاً به منو می‌چسبید. این دو rem اضافه،
            همان فاصله‌ای است که کارت را از نوار جدا نگه می‌دارد.
          */}
          <div className="space-y-4 lg:sticky lg:top-36">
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
              priceTiers={item.price_tiers}
              chequePrice={item.cheque_price ?? null}
              chequeCanBuy={item.cheque_can_buy ?? true}
            />

            <TrustStrip />
          </div>
        </div>

        <div className="mt-10 lg:col-start-1 lg:row-start-2 lg:mt-10">
          <Tabs tabs={tabs} />
        </div>
      </div>

      {item.category !== null && (
        <RelatedItems
          categorySlug={item.category.slug}
          excludeType="product"
          excludeId={item.id}
        />
      )}

      <RecentlyViewed current={{ type: "product", id: item.id }} />
    </div>
  );
}

/**
 * چند مشخصهٔ کلیدی، زیر عکس.
 *
 * همان چیدمان دوستونیِ تبِ مشخصات را دارد تا دو جا دو زبان بصری
 * نداشته باشیم.
 */
function KeySpecs({
  rows,
}: {
  rows: { name: string; value: unknown; unit_label: string | null }[];
}) {
  return (
    <section className="glass-card rounded-3xl p-2">
      <h2 className="text-ink-muted px-3 pt-2 pb-1 text-xs font-medium">یک نگاه سریع</h2>

      <dl className="divide-line divide-y">
        {rows.map((row) => (
          <div
            key={row.name}
            className="grid grid-cols-[11rem_1fr] items-center gap-6 px-3 py-3 text-sm"
          >
            <dt className="text-ink-muted">{row.name}</dt>
            <dd className="min-w-0 font-medium">
              {formatValue(row.value)}
              {row.unit_label !== null && ` ${row.unit_label}`}
            </dd>
          </div>
        ))}
      </dl>
    </section>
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
          <one.icon className="text-brand-fg size-4.5 shrink-0" />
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
