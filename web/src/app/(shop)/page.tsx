"use client";

import Link from "next/link";
import { useEffect, useState } from "react";

import { ChequeRail } from "@/components/shop/cheque-rail";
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
import { CardGrid, CardGridSkeleton } from "@/components/shop/product-card";
import { Rail, SectionHeader } from "@/components/shop/section";
import { Alert } from "@/components/ui/alert";
import { errorMessage } from "@/lib/api/errors";
import {
  itemHref,
  useBrand,
  useChequeItems,
  useFestival,
  useHome,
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
 * ترتیب بخش‌ها خودش یک تصمیم است: اول بنر و قول‌های فروشگاه (مشتری
 * تازه‌وارد باید بداند کجاست)، بعد دسته‌ها (کسی که می‌داند چه می‌خواهد)،
 * بعد تخفیف (چیزی که مشتری برایش برمی‌گردد)، بعد جدیدترین‌ها، و پکیج‌ها
 * آخر چون انتخاب سنگین‌تری هستند.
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
    <div className="space-y-12">
      <Hero
        name={brand.data?.name ?? "فروشگاه"}
        tagline={brand.data?.tagline ?? null}
        festivalEndsAt={festivalOn ? (festival.data?.ends_at ?? null) : null}
        signedIn={user !== null}
        topCategories={categories.slice(0, 3)}
      />

      <Promises />

      {home.isError && <Alert tone="error">{errorMessage(home.error)}</Alert>}

      {categories.length > 0 && (
        <section className="space-y-4">
          <SectionHeader
            title="خرید بر اساس دسته"
            hint="دسته‌بندی کامل کالاها"
            icon={<IconGrid className="size-5" />}
            href="/categories"
          />
          <CategoryRail categories={categories} />
        </section>
      )}

      {festivalOn && festival.data !== undefined && (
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
      )}

      <ChequeSection />

      <section className="space-y-4">
        <SectionHeader
          title="جدیدترین‌ها"
          hint="تازه‌ترین کالاهایی که به فروشگاه اضافه شده‌اند"
          icon={<IconSpark className="size-5" />}
          href="/categories"
          hrefLabel="همه دسته‌ها"
        />

        {home.isLoading ? (
          <CardGridSkeleton />
        ) : newest.length === 0 ? (
          <Alert tone="info">هنوز کالایی برای نمایش نیست.</Alert>
        ) : (
          <CardGrid items={newest} />
        )}
      </section>

      {categories.length >= 2 && <CategoryBanners categories={categories} />}

      {packages.length > 0 && (
        <section className="space-y-4">
          <SectionHeader
            title="پکیج‌ها"
            hint="قیمت پکیج مستقل از اجزای آن است و معمولاً کمتر"
            icon={<IconBox className="size-5" />}
            tone="amber"
          />
          <CardGrid items={packages} />
        </section>
      )}

      <HelpStrip phone={brand.data?.phone ?? null} signedIn={user !== null} />
    </div>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   خرید چکی
   ══════════════════════════════════════════════════════════════════════ */

/**
 * نوار «خرید چکی».
 *
 * **کل شرط نمایش را سرور می‌گوید.** مهمان، مشتریِ گروهِ بدون اجازه، و
 * مشتری با چک برگشتیِ تسویه‌نشده همگی `is_visible: false` می‌گیرند و بخش
 * اصلاً ساخته نمی‌شود. تکرار این شرط در فرانت یعنی روزی قیمتی را به کسی
 * نشان بدهیم که نباید ببیند — و این یکی از آن بخش‌هاست که اشتباهش گران
 * است.
 *
 * تا پیش از آمدن داده **هیچ جای خالی‌ای رزرو نمی‌شود**: برای بیشترِ
 * بازدیدکننده‌ها (مهمان‌ها) این نوار هرگز ساخته نمی‌شود، و اسکلتِ
 * نگه‌دارندهٔ جا یعنی همه یک پرشِ بی‌دلیل در چیدمان ببینند.
 */
function ChequeSection() {
  const cheque = useChequeItems(1, 12);

  if (cheque.data?.is_visible !== true) return null;

  const items = cheque.data.items;

  return (
    <ChequeRail items={items} total={Number(cheque.data.meta.total ?? items.length)} />
  );
}

/* ══════════════════════════════════════════════════════════════════════
   بنر
   ══════════════════════════════════════════════════════════════════════ */

type Slide = {
  key: string;
  title: string;
  body: string;
  cta: { href: string; label: string };
  extra?: React.ReactNode;
};

/**
 * بنر بالای صفحه.
 *
 * **اسلایدها از داده واقعی ساخته می‌شوند، نه از فهرستی دستی.** اسلاید
 * جشنواره فقط وقتی هست که جشنواره‌ای باشد، و اسلاید سوم برای مهمان و
 * مشتری واردشده فرق دارد. بنرِ همیشه‌ثابت با تصویر دکوری، بعد از دومین
 * بازدید نامرئی می‌شود.
 *
 * چرخش **خودکار** است ولی با نشانگر یا فوکوس می‌ایستد: اسلایدی که زیر
 * دست کاربر عوض شود، لینکش را از دستش می‌گیرد.
 */
function Hero({
  name,
  tagline,
  festivalEndsAt,
  signedIn,
  topCategories,
}: {
  name: string;
  tagline: string | null;
  festivalEndsAt: string | null;
  signedIn: boolean;
  topCategories: ShopCategory[];
}) {
  const slides: Slide[] = [
    {
      key: "brand",
      title: name,
      body:
        tagline !== null && tagline !== ""
          ? tagline
          : "خرید عمده تجهیزات پزشکی، با قیمت گروه خودتان.",
      cta: { href: "/categories", label: "شروع خرید" },
    },
  ];

  if (festivalEndsAt !== null) {
    slides.push({
      key: "festival",
      title: "جشنواره فروش",
      body: "قیمت‌های ویژه روی گروهی از کالاها، تا پایان مهلت جشنواره.",
      cta: { href: "/#festival", label: "دیدن تخفیف‌ها" },
      extra: (
        <span className="pill bg-white/15 text-white">
          <IconSpark className="size-3.5" />
          باقی‌مانده: <Countdown endsAt={festivalEndsAt} />
        </span>
      ),
    });
  }

  slides.push(
    signedIn
      ? {
          key: "credit",
          title: "کیف اعتبار شما",
          body: "از هر خرید، اعتباری برای خریدهای بعدی کنار گذاشته می‌شود.",
          cta: { href: "/account/credit", label: "دیدن اعتبار" },
        }
      : {
          key: "join",
          title: "قیمت عمده، مخصوص گروه شما",
          body: "با شماره موبایل وارد شوید تا قیمت گروه خودتان را ببینید.",
          cta: { href: "/login", label: "ورود یا ثبت‌نام" },
        },
  );

  const [index, setIndex] = useState(0);
  const [paused, setPaused] = useState(false);
  // توقف دستی کاربر، جدا از توقف موقت با ماوس و فوکوس.
  const [stopped, setStopped] = useState(false);

  const count = slides.length;
  const rotating = !paused && !stopped && count > 1;

  useEffect(() => {
    if (!rotating) return;

    const timer = window.setInterval(() => setIndex((old) => (old + 1) % count), 6500);
    return () => window.clearInterval(timer);
  }, [rotating, count]);

  const slide = slides[Math.min(index, count - 1)];

  return (
    <section className="grid gap-4 lg:grid-cols-[1fr_18rem]">
      <div
        className="brand-wash relative overflow-hidden rounded-3xl px-6 py-12 text-white sm:px-10 sm:py-16"
        onMouseEnter={() => setPaused(true)}
        onMouseLeave={() => setPaused(false)}
        onFocusCapture={() => setPaused(true)}
        onBlurCapture={() => setPaused(false)}
      >
        {/* سه حلقه نوری: عمق می‌دهند بدون اینکه تصویری بارگذاری شود. */}
        <div
          aria-hidden
          className="animate-float absolute -start-24 -top-28 size-80 rounded-full bg-white/10 blur-2xl"
        />
        <div
          aria-hidden
          className="absolute -end-20 -bottom-36 size-96 rounded-full bg-white/10 blur-3xl"
        />
        <div
          aria-hidden
          className="absolute end-1/3 top-1/4 size-40 rounded-full bg-white/5 blur-2xl"
        />

        <div
          key={slide.key}
          className="animate-fade-up relative max-w-2xl space-y-4"
          // وقتی خودکار می‌چرخد، هر ۶ ثانیه اعلام شدن متن صفحه‌خوان را اذیت
          // می‌کند؛ فقط وقتی می‌چرخد خاموش است.
          aria-live={rotating ? "off" : "polite"}
        >
          {slide.extra}

          <h1 className="text-2xl leading-9 font-bold sm:text-4xl sm:leading-tight">
            {slide.title}
          </h1>

          <p className="max-w-xl text-base leading-7 text-white/85">{slide.body}</p>

          <Link
            href={slide.cta.href}
            className="text-brand inline-flex items-center gap-2 rounded-2xl bg-white px-5 py-2.5 text-sm font-bold shadow-lg transition hover:gap-3"
          >
            {slide.cta.label}
            <IconArrowLeft className="size-4" />
          </Link>
        </div>

        {count > 1 && (
          <div className="absolute inset-x-6 bottom-5 flex items-center gap-2 sm:inset-x-10">
            {slides.map((one, position) => (
              <button
                key={one.key}
                type="button"
                aria-label={`اسلاید ${position + 1}: ${one.title}`}
                aria-current={position === index}
                onClick={() => setIndex(position)}
                className={cn(
                  "h-1.5 rounded-full transition-all",
                  position === index
                    ? "w-8 bg-white"
                    : "w-3 bg-white/40 hover:bg-white/70",
                )}
              />
            ))}

            <button
              type="button"
              aria-pressed={stopped}
              onClick={() => setStopped((old) => !old)}
              className="ms-auto rounded-full bg-white/15 px-3 py-1 text-xs text-white transition hover:bg-white/25"
            >
              {stopped ? "پخش خودکار" : "توقف اسلایدها"}
            </button>
          </div>
        )}
      </div>

      {/* ستون کناری: میان‌بر به سه دسته اول. روی گوشی پنهان می‌شود چون
          ریل دسته‌ها چند سانت پایین‌تر همین کار را می‌کند. */}
      {topCategories.length > 0 && (
        <ul className="hidden gap-3 lg:grid">
          {topCategories.map((category) => (
            <li key={category.id} className="flex">
              <Link
                href={`/categories/${encodeURIComponent(category.slug)}`}
                className="glass-card hover-lift brand-hover group flex w-full items-center gap-3 rounded-3xl p-4"
              >
                <span className="bg-page-tint size-12 shrink-0 overflow-hidden rounded-2xl">
                  {category.image !== null && (
                    // تصویرها با Caddy از دیسک API سرو می‌شوند.
                    // eslint-disable-next-line @next/next/no-img-element
                    <img
                      src={category.image.thumb_url}
                      alt=""
                      loading="lazy"
                      className="size-full object-cover"
                    />
                  )}
                </span>

                <span className="group-hover:text-brand-fg min-w-0 flex-1 truncate text-sm font-medium transition">
                  {category.name}
                </span>

                <IconArrowLeft className="text-ink-muted size-4 shrink-0" />
              </Link>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   قول‌های فروشگاه
   ══════════════════════════════════════════════════════════════════════ */

/**
 * چهار قول فروشگاه.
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
    <ul className="grid grid-cols-2 gap-3 lg:grid-cols-4">
      {items.map((one) => (
        <li
          key={one.title}
          className="glass-card flex items-center gap-3 rounded-3xl p-3.5 sm:p-4"
        >
          <span className="bg-brand-tint-2 text-brand-fg grid size-11 shrink-0 place-items-center rounded-2xl">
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
   دسته‌ها و بنرها
   ══════════════════════════════════════════════════════════════════════ */

/**
 * ریل دسته‌ها.
 *
 * دسته بدون تصویر، یک حرف اول رنگی می‌گیرد و نه یک مربع خالی: شبکه‌ای
 * که نیمش خالی باشد، شکسته به نظر می‌رسد نه ناقص.
 */
function CategoryRail({ categories }: { categories: ShopCategory[] }) {
  return (
    <Rail className="edge-fade">
      {categories.map((category) => (
        <Link
          key={category.id}
          href={`/categories/${encodeURIComponent(category.slug)}`}
          role="listitem"
          className="glass-card hover-lift brand-hover group flex w-28 flex-col items-center gap-2.5 rounded-3xl p-3 text-center sm:w-32"
        >
          <span className="bg-page-tint grid size-16 shrink-0 place-items-center overflow-hidden rounded-2xl sm:size-20">
            {category.image !== null ? (
              // تصویرها با Caddy از دیسک API سرو می‌شوند.
              // eslint-disable-next-line @next/next/no-img-element
              <img
                src={category.image.thumb_url}
                alt=""
                loading="lazy"
                className="size-full object-cover transition duration-300 group-hover:scale-105"
              />
            ) : (
              <span className="text-brand/70 text-xl font-bold">
                {category.name.slice(0, 1)}
              </span>
            )}
          </span>

          <span
            className="group-hover:text-brand-fg text-xs leading-4 font-medium transition"
            data-clamp="2"
          >
            {category.name}
          </span>
        </Link>
      ))}
    </Rail>
  );
}

/**
 * دو بنر میانی.
 *
 * به **دسته‌های واقعی** لینک می‌شوند و نه به کمپینی که وجود ندارد. نقش
 * واقعی‌شان شکستن یکنواختی صفحه است: پنج شبکه کارت پشت هم، صفحه را به
 * یک جدول بی‌پایان تبدیل می‌کند.
 */
function CategoryBanners({ categories }: { categories: ShopCategory[] }) {
  const two = categories.slice(0, 2);

  return (
    <ul className="grid gap-4 sm:grid-cols-2">
      {two.map((category, index) => (
        <li key={category.id}>
          <Link
            href={`/categories/${encodeURIComponent(category.slug)}`}
            className={cn(
              "shine group relative flex h-36 items-center overflow-hidden rounded-3xl p-6 text-white sm:h-40",
              index === 0
                ? "from-brand to-brand-soft bg-gradient-to-bl"
                : "bg-gradient-to-bl from-slate-700 to-slate-900",
            )}
          >
            <div
              aria-hidden
              className="absolute -end-10 -bottom-16 size-48 rounded-full bg-white/10 blur-2xl"
            />

            <div className="relative space-y-1.5">
              <span className="pill bg-white/15">دسته</span>
              <h3 className="text-lg font-bold">{category.name}</h3>
              <span className="flex items-center gap-1 text-sm text-white/85 transition group-hover:gap-2">
                دیدن کالاها
                <IconArrowLeft className="size-4" />
              </span>
            </div>
          </Link>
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
