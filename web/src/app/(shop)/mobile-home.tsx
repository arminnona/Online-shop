"use client";

import Link from "next/link";
import type { ReactNode } from "react";

import { BannerCarousel } from "@/components/shop/banner-carousel";
import { ChequeRail, chequeView } from "@/components/shop/cheque-rail";
import { Countdown } from "@/components/shop/countdown";
import {
  IconArrowLeft,
  IconGrid,
  IconHeadset,
  IconPhone,
  IconReceipt,
  IconShield,
  IconSpark,
  IconTruck,
  IconWallet,
} from "@/components/shop/icons";
import { FestivalTile } from "@/components/shop/festival-tile";
import { CardRail } from "@/components/shop/product-card";
import { RailPanel, RailTile } from "@/components/shop/rail-panel";
import { RecentlyViewed } from "@/components/shop/recently-viewed";
import { Alert } from "@/components/ui/alert";
import { Reveal } from "@/components/ui/reveal";
import type { ShopBanner } from "@/lib/api/banners";
import { errorMessage } from "@/lib/api/errors";
import {
  useBrand,
  useChequeItems,
  useFestival,
  useHome,
  type ShopCategory,
} from "@/lib/api/shop";
import { useAuth } from "@/lib/auth";
import { useHydrated } from "@/lib/use-hydrated";

/**
 * صفحهٔ اصلی روی گوشی — از صفر، نه نسخهٔ فشردهٔ دسکتاپ.
 *
 * ترتیب همان منطق دسکتاپ را دارد (بنر، دسته‌ها، جدیدترین‌ها، پکیج‌ها،
 * چکی)، ولی هر بخش برای انگشت و عرض ۳۶۰ تا ۴۳۰ پیکسل ساخته شده:
 *
 *   • دسته‌ها **یک ردیفِ کشیدنی** است، نه شبکهٔ چندردیفه.
 *   • زیر «جدیدترین کالاها» یک ردیف **میان‌بر** برای سه کار پرتکرارِ خریدار
 *     عمده: خرید اعتباری، پیگیری سفارش، تماس.
 *   • همهٔ فهرست‌های کالا **ریل افقی**‌اند و نه شبکه: شبکهٔ دوستونه یعنی
 *     برای دیدن هشت پکیج، چهار صفحه اسکرول.
 *
 * داده همان پرسش‌های دسکتاپ است؛ React Query یکی‌شان می‌کند و دو
 * درخواست نمی‌رود.
 */
export function MobileHome() {
  const brand = useBrand();
  const home = useHome();
  const festival = useFestival();
  const cheque = useChequeItems(1, 12);
  const { user } = useAuth();
  // اطلاعات فروشگاه را `ThemeApplier` زودتر می‌گیرد و گاهی پیش از هیدریشن
  // می‌رسد (روی Safari آیفون همیشه)؛ بی این دروازه نام فروشگاه در `<h1>` با
  // HTML سرور («فروشگاه») نمی‌خواند. همان کاری که `ShopShell` می‌کند.
  const brandData = useHydrated() ? brand.data : undefined;

  const categories = home.data?.categories ?? [];
  const newest = home.data?.newest ?? [];
  const packages = home.data?.packages ?? [];
  const phone = brandData?.phone ?? null;

  return (
    <div className="space-y-7">
      <h1 className="sr-only">{brandData?.name ?? "فروشگاه"}</h1>

      <Hero banners={home.data?.banners ?? []} loading={home.isLoading} />

      <CategoryGrid categories={categories} loading={home.isLoading} />

      {home.isError && <Alert tone="error">{errorMessage(home.error)}</Alert>}

      {(home.isLoading || newest.length > 0) && (
        <Reveal>
          <RailPanel
            title="جدیدترین کالاها"
            icon={<IconSpark className="size-6 shrink-0" />}
            href="/categories"
            hrefLabel="همه"
          >
            {home.isLoading
              ? Array.from({ length: 4 }, (_, index) => (
                  <div key={index} className="bg-surface w-36 shrink-0 p-2.5">
                    <div className="skeleton aspect-square rounded-xl" />
                    <div className="skeleton mt-2 h-3 rounded" />
                    <div className="skeleton mt-2 h-4 w-2/3 rounded" />
                  </div>
                ))
              : newest.map((item) => (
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
      )}

      <Shortcuts phone={phone} />

      {festival.data?.is_visible === true && (
        <Reveal>
          <Section
            title="جشنواره"
            hint={
              festival.data.ends_at !== null ? (
                <>
                  باقی‌مانده:{" "}
                  <Countdown endsAt={festival.data.ends_at} className="font-bold" />
                </>
              ) : (
                "قیمت‌های ویژه این دوره"
              )
            }
          >
            <ul className="rail edge-fade -mx-4 px-4">
              {festival.data.items.slice(0, 12).map((item) => {
                return (
                  <li key={`${item.type}-${item.id}`} className="flex w-44">
                    <FestivalTile item={item} variant="rail" />
                  </li>
                );
              })}
            </ul>
          </Section>
        </Reveal>
      )}

      {packages.length > 0 && (
        <Reveal>
          <Section title="پکیج‌ها" hint="قیمت پکیج معمولاً کمتر از جمع اجزای آن است">
            <CardRail items={packages} />
          </Section>
        </Reveal>
      )}

      {cheque.data?.is_visible === true && (
        <Reveal>
          <ChequeRail
            items={cheque.data.items}
            total={Number(cheque.data.meta.total ?? cheque.data.items.length)}
            view={chequeView(cheque.data.signed_in, cheque.data.can_see_prices)}
          />
        </Reveal>
      )}

      <RecentlyViewed />

      <Reveal>
        <Promises />
      </Reveal>

      {user === null && (
        <Reveal>
          <LoginInvite />
        </Reveal>
      )}
    </div>
  );
}

/* ─── بنر ─────────────────────────────────────────────────────────── */

/**
 * بنر، داخل یک قاب گرد با فاصله از لبه‌ها.
 *
 * بنرهای تنظیمات با تصویر گوشی‌شان (یا دسکتاپ، اگر تصویر گوشی ندارند).
 * تا بنری ساخته نشده، تصویر پیش‌فرض در قاب ۲ به ۱: بنرِ لبه‌تالبه روی
 * گوشی نوار باریکی می‌شد (نسبت ۸ به ۳).
 */
function Hero({ banners, loading }: { banners: ShopBanner[]; loading: boolean }) {
  if (loading) {
    return <div aria-hidden className="skeleton aspect-[2/1] rounded-3xl" />;
  }

  return (
    <BannerCarousel
      banners={banners}
      variant="mobile"
      className="shadow-soft rounded-3xl"
      fallback={
        <div className="shadow-soft overflow-hidden rounded-3xl">
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src="/banners/hero-sm.webp"
            alt="ویلچر، پایه سرم، کیف کمک‌های اولیه و گوشی پزشکی در ویترین تجهیزات پزشکی"
            width={1024}
            height={384}
            fetchPriority="high"
            className="aspect-[2/1] w-full object-cover object-[64%_50%]"
          />
        </div>
      }
    />
  );
}

/* ─── دسته‌ها ─────────────────────────────────────────────────────── */

/**
 * دسته‌ها در **یک ردیف** که با انگشت کشیده می‌شود. همهٔ دسته‌ها هستند و
 * نه هشت‌تای اول؛ خانهٔ آخر «همه» است. ردیف دوم ارتفاع صفحهٔ اول را
 * می‌خورد، و لبهٔ نیمه‌دیدهٔ خانه بعدی خودش می‌گوید ادامه دارد.
 */
function CategoryGrid({
  categories,
  loading,
}: {
  categories: ShopCategory[];
  loading: boolean;
}) {
  if (loading) {
    return (
      <div aria-hidden className="rail -mx-4 px-4">
        {Array.from({ length: 6 }, (_, index) => (
          <div key={index} className="flex w-[4.5rem] flex-col items-center gap-2">
            <div className="skeleton aspect-square w-full rounded-2xl" />
            <div className="skeleton h-2.5 w-3/4 rounded" />
          </div>
        ))}
      </div>
    );
  }

  if (categories.length === 0) return null;

  const tile =
    "flex w-[4.5rem] flex-col items-center gap-1.5 text-center transition active:scale-95";

  return (
    <nav aria-label="دسته‌بندی کالاها">
      <ul className="rail -mx-4 px-4">
        {categories.map((category) => (
          <li key={category.id}>
            <Link
              href={`/categories/${encodeURIComponent(category.slug)}`}
              className={tile}
            >
              <span className="bg-page-tint grid aspect-square w-full place-items-center overflow-hidden rounded-2xl">
                {category.image === null ? (
                  <span className="text-brand/70 text-xl font-bold">
                    {category.name.slice(0, 1)}
                  </span>
                ) : (
                  // eslint-disable-next-line @next/next/no-img-element
                  <img
                    src={category.image.thumb_url}
                    alt=""
                    loading="lazy"
                    className="size-full object-cover"
                  />
                )}
              </span>
              <span className="text-[11px] leading-4 font-medium" data-clamp="2">
                {category.name}
              </span>
            </Link>
          </li>
        ))}

        <li>
          <Link href="/categories" className={tile}>
            <span className="brand-wash grid aspect-square w-full place-items-center rounded-2xl shadow-none [--wash-ring:28px]">
              <IconGrid className="size-7" />
            </span>
            <span className="text-brand-fg text-[11px] leading-4 font-bold">
              همه دسته‌ها
            </span>
          </Link>
        </li>
      </ul>
    </nav>
  );
}

/* ─── میان‌برها ───────────────────────────────────────────────────── */

function Shortcuts({ phone }: { phone: string | null }) {
  const items = [
    { href: "/cheque", label: "خرید اعتباری", icon: IconWallet },
    { href: "/account/orders", label: "پیگیری سفارش", icon: IconReceipt },
    phone !== null && phone !== ""
      ? { href: `tel:${phone}`, label: "تماس با ما", icon: IconPhone }
      : { href: "/account/tickets", label: "پشتیبانی", icon: IconHeadset },
  ];

  const className =
    "bg-surface ring-line/70 flex flex-col items-center gap-2 rounded-2xl px-2 py-3.5 text-center ring-1 transition active:scale-[0.97]";

  return (
    <ul className="grid grid-cols-3 gap-2.5">
      {items.map((item) => {
        const inner = (
          <>
            <span className="bg-brand-tint-2 text-brand-fg grid size-10 place-items-center rounded-xl">
              <item.icon className="size-5" />
            </span>
            <span className="text-xs font-bold">{item.label}</span>
          </>
        );

        return (
          <li key={item.label}>
            {item.href.startsWith("tel:") ? (
              <a href={item.href} className={className}>
                {inner}
              </a>
            ) : (
              <Link href={item.href} className={className}>
                {inner}
              </Link>
            )}
          </li>
        );
      })}
    </ul>
  );
}

/* ─── سرتیتر بخش ──────────────────────────────────────────────────── */

function Section({
  title,
  hint,
  children,
}: {
  title: string;
  hint?: ReactNode;
  children: ReactNode;
}) {
  return (
    <section className="space-y-3">
      <header className="flex items-center gap-2.5">
        <span aria-hidden className="bg-brand h-6 w-1.5 rounded-full" />
        <div className="min-w-0">
          <h2 className="text-base leading-6 font-bold">{title}</h2>
          {hint !== undefined && <p className="text-ink-muted text-xs">{hint}</p>}
        </div>
      </header>
      {children}
    </section>
  );
}

/* ─── قول‌ها ──────────────────────────────────────────────────────── */

/**
 * چهار قول، در شبکهٔ ۲×۲ و بدون متن دوم: روی گوشی همان عنوانِ کوتاه
 * کافی است و جملهٔ توضیحی فقط بریده می‌شد.
 */
function Promises() {
  const items = [
    { icon: IconTruck, title: "ارسال به سراسر کشور" },
    { icon: IconShield, title: "اصالت کالا" },
    { icon: IconWallet, title: "اعتبار از هر خرید" },
    { icon: IconHeadset, title: "پشتیبانی تخصصی" },
  ];

  return (
    <ul className="bg-line/60 ring-line/70 grid grid-cols-2 gap-px overflow-hidden rounded-3xl ring-1">
      {items.map((one) => (
        <li key={one.title} className="bg-surface flex items-center gap-2.5 p-3.5">
          <span className="bg-brand-tint text-brand-fg grid size-9 shrink-0 place-items-center rounded-xl">
            <one.icon className="size-4.5" />
          </span>
          <span className="text-xs leading-5 font-medium">{one.title}</span>
        </li>
      ))}
    </ul>
  );
}

/* ─── دعوت به ورود ───────────────────────────────────────────────── */

function LoginInvite() {
  return (
    <section className="bg-brand-tint border-brand-line space-y-3 rounded-3xl border p-5">
      <h2 className="font-bold">قیمت گروه خودتان را ببینید</h2>
      <p className="text-ink-muted text-sm leading-7">
        قیمت‌ها بر اساس گروه مشتری است. با شماره موبایل وارد شوید؛ اگر حساب ندارید،
        همان‌جا ساخته می‌شود.
      </p>
      <Link
        href="/login"
        className="btn-brand flex h-12 items-center justify-center gap-2 rounded-2xl text-sm font-bold"
      >
        ورود یا ثبت‌نام
        <IconArrowLeft className="size-4" />
      </Link>
    </section>
  );
}
