"use client";

import Link from "next/link";

import { ChequeRail, chequeView } from "@/components/shop/cheque-rail";
import { Countdown } from "@/components/shop/countdown";
import {
  IconArrowLeft,
  IconBox,
  IconGrid,
  IconHeadset,
  IconPhone,
  IconShield,
  IconSpark,
  IconTag,
  IconTruck,
  IconWallet,
} from "@/components/shop/icons";
import { discountPercent, Price } from "@/components/shop/price";
import { CardGrid } from "@/components/shop/product-card";
import { RailPanel, RailTile } from "@/components/shop/rail-panel";
import { SectionHeader } from "@/components/shop/section";
import { Alert } from "@/components/ui/alert";
import { Reveal } from "@/components/ui/reveal";
import { errorMessage } from "@/lib/api/errors";
import {
  itemHref,
  useBrand,
  useChequeItems,
  useFestival,
  useHome,
  type ShopCard,
  type ShopCategory,
} from "@/lib/api/shop";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * صفحه اصلی.
 *
 * **بخش جشنواره فقط وقتی ساخته می‌شود که سرور بگوید.** شرطش پیچیده است
 * — دست‌کم یک کالای فعال و دیدنی و **موجود** در جشنواره — و سرور آن را
 * در یک پرچم خلاصه می‌کند. تکرار شرط در فرانت یعنی روزی بخشی خالی
 * نمایش داده شود.
 *
 * ترتیب بخش‌ها خودش یک تصمیم است: اول بنر (فروشگاه چه می‌فروشد)، بعد
 * دسته‌ها (کسی که می‌داند چه می‌خواهد، همان‌جا منشعب می‌شود)، بعد
 * جدیدترین‌ها (دلیلِ برگشتن)، و بعد قول‌ها و بخش‌های شرطی. پکیج‌ها پیش
 * از نوار چکی می‌آیند: هر دو انتخاب سنگین‌ترند، ولی پکیج را هر
 * بازدیدکننده‌ای می‌تواند بخرد و نوار چکی فقط برای بخشی از آن‌ها عدد
 * دارد.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export default function HomePage() {
  const brand = useBrand();
  const home = useHome();
  const festival = useFestival();
  const { user } = useAuth();

  const categories = home.data?.categories ?? [];
  const newest = home.data?.newest ?? [];
  const packages = home.data?.packages ?? [];

  const festivalOn = festival.data?.is_visible === true;

  return (
    <div className="space-y-10 sm:space-y-14">
      <HeroBanner name={brand.data?.name ?? "فروشگاه"} />

      <CategoryCircles categories={categories} loading={home.isLoading} />

      {home.isError && <Alert tone="error">{errorMessage(home.error)}</Alert>}

      <NewestRail items={newest} loading={home.isLoading} />

      <Reveal>
        <Promises />
      </Reveal>

      {festivalOn && festival.data !== undefined && (
        <Reveal>
          <section id="festival" className="scroll-mt-32 space-y-4">
            <SectionHeader
              title="جشنواره"
              hint={
                festival.data.ends_at !== null
                  ? "تا پایان جشنواره فرصت دارید"
                  : "قیمت‌های ویژه این دوره"
              }
              icon={<IconTag className="size-5" />}
              tone="rose"
            />

            {festival.data.ends_at !== null && (
              <div className="flex items-center gap-2 rounded-2xl bg-rose-500/10 px-4 py-2.5 text-sm text-rose-700 dark:text-rose-300">
                <IconSpark className="size-4 shrink-0" />
                باقی‌مانده:{" "}
                <Countdown endsAt={festival.data.ends_at} className="font-bold" />
              </div>
            )}

            <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
              {festival.data.items.slice(0, 12).map((item) => {
                const off = discountPercent(item.unit_price_rial, item.compare_at_rial);

                return (
                  <li key={`${item.type}-${item.id}`} className="flex">
                    <Link
                      href={itemHref(item)}
                      className="glass-card hover-lift brand-hover flex w-full flex-col gap-2 rounded-2xl p-3"
                    >
                      <div className="flex items-start justify-between gap-2">
                        <h3 className="text-sm leading-5 font-medium" data-clamp="2">
                          {item.name}
                        </h3>
                        {off !== null && (
                          <span className="pill shrink-0 bg-rose-600/90 font-bold text-white">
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
          </section>
        </Reveal>
      )}

      {packages.length > 0 && (
        <Reveal>
          <section className="space-y-4">
            <SectionHeader
              title="پکیج‌ها"
              hint="قیمت پکیج مستقل از اجزای آن است و معمولاً کمتر"
              icon={<IconBox className="size-5" />}
              tone="amber"
            />
            <CardGrid items={packages} />
          </section>
        </Reveal>
      )}

      <ChequeSection />

      <Reveal>
        <HelpStrip phone={brand.data?.phone ?? null} signedIn={user !== null} />
      </Reveal>
    </div>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   بنر
   ══════════════════════════════════════════════════════════════════════ */

/**
 * بنر بالای صفحه.
 *
 * **تصویر، بدون متنِ روی آن.** متنِ قبلی («تجهیزات پزشکی…») حالا
 * سرتیتر بخش جدیدترین کالاهاست؛ نوشتن دوبارهٔ همان حرف روی بنر، دو بار
 * گفتنِ یک چیز در یک نگاه بود. تیتر صفحه فقط برای صفحه‌خوان و موتور
 * جستجو می‌ماند.
 *
 * عرضش از لبه تا لبهٔ نمایشگر است و `-mt-6` فاصلهٔ بالای `main` را پس
 * می‌زند تا بنر دقیقاً زیر هدر بنشیند — بنرِ تمام‌عرض با یک نوار خالی
 * بالای سرش، معلق به نظر می‌رسد.
 *
 * **هیچ بریدگی‌ای ندارد**: ارتفاع از نسبتِ خودِ تصویر می‌آید، پس هرچه
 * در فایل هست دیده می‌شود. روی نمایشگر عریض یعنی بنرِ بلند — که
 * خواستهٔ همین بنر است — و `width`/`height` باعث می‌شوند جای آن پیش از
 * رسیدن فایل رزرو شود و صفحه نپرد.
 */
function HeroBanner({ name }: { name: string }) {
  return (
    <section className="full-bleed -mt-6">
      <h1 className="sr-only">{name}</h1>

      {/*
        تصویر از `public` می‌آید و نه از API، پس `next/image` هم ممکن بود؛
        ولی بنر باید در همان اولین رنگ‌آمیزی سر جایش باشد و دو نسخهٔ
        آماده (دسکتاپ و گوشی) همین کار را بدون لایهٔ اضافه می‌کنند.
      */}
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img
        src="/banners/hero.webp"
        srcSet="/banners/hero-sm.webp 1024w, /banners/hero.webp 2048w"
        sizes="100vw"
        alt="ویلچر، پایه سرم، کیف کمک‌های اولیه و گوشی پزشکی در ویترین تجهیزات پزشکی"
        width={2048}
        height={768}
        fetchPriority="high"
        className="h-auto w-full"
      />
    </section>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   دسته‌ها
   ══════════════════════════════════════════════════════════════════════ */

/**
 * دسته‌ها، گرد.
 *
 * **بدون سرتیتر**: خودِ دایره‌ها می‌گویند چه هستند، و یک تیتر بالای
 * سرشان فقط یک سطر دیگر بین بنر و کالاها می‌شد. به‌جای لینکِ «دیدن
 * همه»، آخرین دایره خودش در «همه دسته‌ها» است.
 *
 * از `md` به بعد **شبکه** است و نه ردیف وسط‌چین: ده دایرهٔ چسبیده به هم
 * در وسط یک ستون ۱۶۰۰ پیکسلی، دو طرفش را خالی می‌گذاشت. شبکه عرض را
 * تقسیم می‌کند، پس ردیف دسته‌ها دقیقاً هم‌عرض شبکهٔ کالاهای زیرش است.
 *
 * روی گوشی ریلِ کشیدنی می‌ماند: ده ستون روی عرض ۳۶۰ پیکسل یعنی دایره‌ای
 * به اندازهٔ یک ناخن.
 */
function CategoryCircles({
  categories,
  loading,
}: {
  categories: ShopCategory[];
  loading: boolean;
}) {
  if (loading) {
    return (
      <div
        aria-hidden
        className="rail gap-4 max-md:-mx-4 max-md:px-4 md:grid md:grid-cols-5 md:overflow-visible xl:grid-cols-10"
      >
        {Array.from({ length: 10 }, (_, index) => (
          <div key={index} className="flex flex-col items-center gap-2 max-md:w-20">
            <div className="skeleton size-16 rounded-full xl:size-20" />
            <div className="skeleton h-3 w-12 rounded" />
          </div>
        ))}
      </div>
    );
  }

  if (categories.length === 0) return null;

  return (
    <nav aria-label="دسته‌بندی کالاها">
      <ul className="rail max-md:edge-fade gap-4 max-md:-mx-4 max-md:px-4 md:grid md:grid-cols-5 md:gap-y-7 md:overflow-visible xl:grid-cols-10">
        {categories.map((category, index) => (
          <li key={category.id} className="flex max-md:w-20 max-md:shrink-0">
            <Reveal delay={index * 60} className="flex w-full">
              <CategoryCircle
                href={`/categories/${encodeURIComponent(category.slug)}`}
                name={category.name}
              >
                {category.image === null ? (
                  <span className="text-brand/70 text-xl font-bold">
                    {category.name.slice(0, 1)}
                  </span>
                ) : (
                  /*
                  تصویر **تمام دایره** را پر می‌کند و زمینهٔ پاستیلی‌اش
                  خودش زمینهٔ دایره می‌شود؛ آیکون وسطش از قبل حاشیه
                  دارد، پس به لبه نمی‌چسبد.

                  تصویرها با Caddy از دیسک API سرو می‌شوند.
                */
                  // eslint-disable-next-line @next/next/no-img-element
                  <img
                    src={category.image.thumb_url}
                    alt=""
                    loading="lazy"
                    className="size-full object-cover"
                  />
                )}
              </CategoryCircle>
            </Reveal>
          </li>
        ))}

        <li className="flex max-md:w-20 max-md:shrink-0">
          <Reveal delay={categories.length * 60} className="flex w-full">
            <CategoryCircle href="/categories" name="همه دسته‌ها">
              <IconGrid className="text-brand-fg size-7" />
            </CategoryCircle>
          </Reveal>
        </li>
      </ul>
    </nav>
  );
}

/**
 * یک دایرهٔ دسته.
 *
 * دایره کوچک‌تر از عرضِ خانهٔ شبکه است و وسطش می‌نشیند؛ همین فاصلهٔ
 * بینشان را می‌سازد، بدون اینکه ردیف از عرض محتوا کوتاه‌تر شود.
 */
function CategoryCircle({
  href,
  name,
  children,
}: {
  href: string;
  name: string;
  children: React.ReactNode;
}) {
  return (
    <Link
      href={href}
      className="group flex w-full flex-col items-center gap-2.5 text-center"
    >
      {/*
        بازخورد هاور یک **سایهٔ درونی** است، نه حاشیه و نه بزرگ شدنِ
        تصویر: تصویری که داخل قابِ گردِ بریده‌شده بزرگ شود، اول و آخر
        انیمیشن دوباره رسم می‌شود و زیرپیکسلی جابه‌جا می‌شود — همان لرزش.

        سایهٔ درونی روی خودِ دایره نمی‌نشیند چون تصویر آن را می‌پوشاند؛
        پس روی یک لایهٔ شفافِ بالای تصویر (`after`) کشیده می‌شود. آرام‌تر
        از واکنش‌های دیگر (۵۰۰ میلی‌ثانیه) می‌آید چون چیزی منتظرش نیست.
      */}
      <span className="bg-page-tint relative grid size-16 shrink-0 place-items-center overflow-hidden rounded-full after:pointer-events-none after:absolute after:inset-0 after:rounded-full after:shadow-[inset_0_0_16px_0_rgb(68_101_111/0)] after:transition-shadow after:duration-500 group-hover:after:shadow-[inset_0_0_16px_0_rgb(68_101_111/0.32)] xl:size-20">
        {children}
      </span>

      <span
        className="group-hover:text-brand-fg text-xs leading-4 font-medium transition"
        data-clamp="2"
      >
        {name}
      </span>
    </Link>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   جدیدترین کالاها
   ══════════════════════════════════════════════════════════════════════ */

/**
 * جدیدترین کالاها.
 *
 * **همان پوستهٔ بنر برندی، حالا یک ویترین.** رنگ برند به‌جای اینکه یک
 * بلوک تزئینی باشد، مرز یک بخش واقعی را می‌کشد و عنوان در کنار ریل
 * می‌نشیند نه بالای سرش — ارتفاعی که یک سرتیتر جداگانه می‌گرفت، اینجا
 * صرف خود کالاها می‌شود.
 *
 * اسکلت بارگذاری **دقیقاً** هم‌اندازهٔ کاشی‌های واقعی است؛ ریلی که بعد از
 * آمدن داده قدش عوض شود، همان پرشی است که اسکلت قرار بود جلویش را
 * بگیرد.
 */
function NewestRail({ items, loading }: { items: ShopCard[]; loading: boolean }) {
  if (!loading && items.length === 0) return null;

  return (
    <Reveal>
      <RailPanel
        title="جدیدترین کالاها"
        icon={<IconSpark className="size-7 shrink-0 sm:size-9" />}
        href="/categories"
        hrefLabel="همه دسته‌ها"
      >
        {loading
          ? Array.from({ length: 8 }, (_, index) => (
              <div
                key={index}
                className="bg-surface w-36 shrink-0 rounded-2xl p-2.5 sm:w-40"
              >
                <div className="skeleton aspect-square rounded-xl" />
                <div className="skeleton mt-2 h-3 rounded" />
                <div className="skeleton mt-2 h-4 w-2/3 rounded" />
              </div>
            ))
          : items.map((item) => (
              <RailTile
                key={`${item.type}-${item.id}`}
                item={item}
                price={item.unit_price_rial}
                compareAt={item.compare_at_rial}
                inRail
              />
            ))}
      </RailPanel>
    </Reveal>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   خرید چکی
   ══════════════════════════════════════════════════════════════════════ */

/**
 * نوار «خرید چکی».
 *
 * **بخش برای همه ساخته می‌شود؛ قیمت‌ها نه.** سرور تصمیم می‌گیرد که عددِ
 * چکی در پاسخ باشد یا نباشد، و فرانت فقط حالت را می‌خواند. تکرار این
 * شرط اینجا یعنی روزی قیمتی را به کسی نشان بدهیم که نباید ببیند — و
 * این یکی از آن جاهاست که اشتباهش گران است.
 *
 * `is_visible` فقط می‌گوید اصلاً کالای چکی‌ای هست یا نه؛ اگر نباشد، بخش
 * ساخته نمی‌شود.
 *
 * تا پیش از آمدن داده **هیچ جای خالی‌ای رزرو نمی‌شود**: اسکلتِ
 * نگه‌دارندهٔ جا یعنی همه یک پرشِ بی‌دلیل در چیدمان ببینند.
 */
function ChequeSection() {
  const cheque = useChequeItems(1, 12);

  if (cheque.data?.is_visible !== true) return null;

  const items = cheque.data.items;

  return (
    <Reveal>
      <ChequeRail
        items={items}
        total={Number(cheque.data.meta.total ?? items.length)}
        view={chequeView(cheque.data.signed_in, cheque.data.can_see_prices)}
      />
    </Reveal>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   قول‌های فروشگاه
   ══════════════════════════════════════════════════════════════════════ */

/**
 * چهار قول فروشگاه.
 *
 * **یک نوار، نه چهار کارت.** چهار کارتِ هم‌اندازهٔ کنار هم، همان چیدمانی
 * است که هر سایتی دارد؛ و مهم‌تر از آن، چهار قاب برای محتوایی می‌سازد
 * که اصلاً سلسله‌مراتب ندارد. یک نوار با خط‌های نازکِ جداکننده همان
 * اطلاعات را با یک‌چهارم شلوغی می‌دهد.
 *
 * متنشان **عمداً بی‌عدد** است. «ارسال رایگان بالای یک میلیون» قولی است
 * که سیستم هنوز نمی‌تواند نگه دارد — هزینه ارسال از تنظیمات می‌آید و
 * قاعده رایگان شدن هنوز وجود ندارد. وقتی ساخته شد، همین متن از تنظیمات
 * خوانده می‌شود.
 */
function Promises() {
  const items = [
    { icon: IconTruck, title: "ارسال به سراسر کشور", body: "با باربری و پست پیشتاز" },
    { icon: IconShield, title: "اصالت کالا", body: "خرید مستقیم از واردکننده" },
    { icon: IconWallet, title: "اعتبار خرید", body: "از هر خرید، اعتبار بعدی" },
    { icon: IconHeadset, title: "پشتیبانی تخصصی", body: "راهنمایی پیش و پس از خرید" },
  ];

  return (
    <ul className="glass-card grid grid-cols-2 gap-y-5 rounded-4xl px-2 py-5 sm:grid-cols-4 sm:gap-y-0">
      {items.map((one, index) => (
        <li
          key={one.title}
          className={cn(
            "flex items-center gap-3 px-3 sm:px-5",
            index > 0 && "sm:border-line sm:border-s",
          )}
        >
          <span className="bg-brand-tint-2 text-brand-fg grid size-10 shrink-0 place-items-center rounded-full">
            <one.icon />
          </span>
          <span className="min-w-0">
            <span className="block text-sm leading-5 font-medium">{one.title}</span>
            <span className="text-ink-muted block truncate text-xs">{one.body}</span>
          </span>
        </li>
      ))}
    </ul>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   نوار راهنما
   ══════════════════════════════════════════════════════════════════════ */

/**
 * نوار پایانی صفحه.
 *
 * دو کار: تماس تلفنی برای خریدار مردد، و دعوت به ورود برای مهمان. در
 * خرید عمده، بیشترِ سؤال‌ها («این مدل با آن چه فرقی دارد؟») تلفنی حل
 * می‌شوند و پنهان کردن شماره در پابرگ یعنی از دست دادن همان مشتری.
 */
function HelpStrip({ phone, signedIn }: { phone: string | null; signedIn: boolean }) {
  return (
    <section className="glass-card grid gap-5 rounded-4xl p-6 sm:grid-cols-2 sm:p-8">
      <div className="space-y-2">
        <h2 className="text-lg font-bold">کمک می‌خواهید؟</h2>
        <p className="text-ink-muted text-sm leading-7">
          برای انتخاب مدل مناسب، استعلام موجودی یا سفارش حجم بالا، تماس بگیرید.
        </p>

        {phone !== null && phone !== "" && (
          <a
            href={`tel:${phone}`}
            className="bg-brand inline-flex items-center gap-2 rounded-2xl px-5 py-2.5 text-sm font-bold text-white transition hover:gap-3"
            dir="ltr"
            data-numeric
          >
            <IconPhone className="size-4" />
            {toPersianDigits(phone)}
          </a>
        )}
      </div>

      {!signedIn && (
        <div className="border-line space-y-2 border-t pt-5 sm:border-s sm:border-t-0 sm:ps-8 sm:pt-0">
          <h2 className="text-lg font-bold">قیمت گروه خودتان را ببینید</h2>
          <p className="text-ink-muted text-sm leading-7">
            قیمت‌ها بر اساس گروه مشتری تعیین می‌شوند. با شماره موبایل وارد شوید — اگر حساب
            نداشته باشید، همان‌جا ساخته می‌شود.
          </p>
          <Link
            href="/login"
            className="border-line hover:bg-page-tint inline-flex items-center gap-2 rounded-2xl border px-5 py-2.5 text-sm font-bold transition"
          >
            ورود یا ثبت‌نام
            <IconArrowLeft className="size-4" />
          </Link>
        </div>
      )}
    </section>
  );
}
