"use client";

import Link from "next/link";

import { IconArrowLeft, IconBox, IconCheck, IconClose } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Money } from "@/components/ui/money";
import { Pagination } from "@/components/ui/pagination";
import { errorMessage } from "@/lib/api/errors";
import {
  itemHref,
  listQuery,
  usePriceList,
  type ListFilters,
  type PriceListRow,
} from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";
import { useScrollHint } from "@/lib/use-scroll-hint";
import { BrandStrip } from "@/components/shop/brand-strip";
import { ZoomTable } from "@/components/shop/zoom-table";
import { useCompact } from "@/lib/use-compact";

/** ردیف‌های پشت‌سرهمِ یک برند (یا «بی‌برند») درون یک دسته. */
interface Group {
  key: string;
  brand: PriceListRow["brand"];
  label: string;
  rows: PriceListRow[];
}

/** یک دسته (یا «پکیج‌ها»/«سایر کالاها») با برندهایش، به ترتیبی که سرور داده. */
interface Section {
  key: string;
  label: string;
  groups: Group[];
}

/**
 * «لیست کالا» گروه‌گروه بر اساس دسته، و درون هر دسته برند به برند.
 *
 * بالای جدول نوار دایره‌ای برندها (`BrandStrip`) است. سرِ هر دسته یک ردیف
 * تمام‌عرض با نام دسته می‌آید؛ ستون برند (لوگوی کوچک و نام، یک خانه برای
 * ردیف‌های آن برند در آن دسته)، عکس کالا، نام و کد، قیمت و امکان خرید چکی.
 *
 * روی گوشی **همین جدول** است، نه کارت: جدول عرض خودش را نگه می‌دارد و افقی
 * اسکرول می‌شود. برای اینکه معلوم باشد ستون‌های بیشتری سمت چپ است، جدول کمی
 * بعد از باز شدن نرم به چپ می‌لغزد و برمی‌گردد، لبهٔ چپ محو است و تا مشتری
 * خودش نکشیده، نشان متحرک «به چپ بکشید» رویش می‌ماند.
 *
 * ترتیب را سرور می‌دهد (`PriceListService::groupByCategory`)، پس یک دسته
 * در صفحه‌ها پشت هم می‌ماند؛ اینجا فقط ردیف‌های پشت‌سرهم یکی می‌شوند.
 */
export function BrandPriceList({
  filters,
  perPage = 200,
  onPage,
  onBrands,
}: {
  filters: ListFilters;
  perPage?: number;
  onPage: (page: number) => void;
  /** نوار برندها فیلتر برند را عوض می‌کند. */
  onBrands: (brands: string[]) => void;
}) {
  const list = usePriceList({ filters, perPage });
  const rows = list.data?.items ?? [];
  const total = Number(list.data?.meta.total ?? 0);
  const sections = sectionRows(rows);

  return (
    <div className="space-y-4">
      <div className="flex justify-end">
        <a
          // همهٔ فیلترهای صفحه، تا PDF همان جدول فیلترشده باشد. PDF چاپِ همین
          // جدول در مرورگر سرور است (`price-list/pdf/route.ts`)، نه یک قالب جدا.
          href={`/price-list/pdf?${printQuery(filters)}`}
          target="_blank"
          rel="noopener"
          className="border-line hover:bg-page-tint inline-flex items-center rounded-xl border px-4 py-2 text-sm font-medium transition"
        >
          دانلود PDF
        </a>
      </div>

      <BrandStrip
        brands={list.data?.brands ?? []}
        selected={filters.brands}
        onPick={(name) =>
          onBrands(
            filters.brands.includes(name)
              ? filters.brands.filter((one) => one !== name)
              : [...filters.brands, name],
          )
        }
      />

      {list.isError && <Alert tone="error">{errorMessage(list.error)}</Alert>}

      {list.isLoading ? (
        <div className="skeleton h-96 rounded-3xl" />
      ) : rows.length === 0 ? (
        <Alert tone="info">کالایی با این فیلترها نیست.</Alert>
      ) : (
        <div
          className={cn(
            "space-y-5 transition-opacity duration-300",
            list.isPlaceholderData && "opacity-60",
          )}
        >
          <ScrollTable sections={sections} />

          <Pagination
            page={Number(list.data?.meta.page ?? 1)}
            lastPage={Number(list.data?.meta.last_page ?? 1)}
            total={total}
            noun="کالا"
            onChange={onPage}
          />
        </div>
      )}
    </div>
  );
}

/** پارامترهای فیلتر صفحه برای PDF (بی‌شمارهٔ صفحه). */
function printQuery(filters: ListFilters): string {
  const params = new URLSearchParams();

  for (const [key, value] of Object.entries({
    ...listQuery(filters),
    page: undefined,
    q: filters.q.trim() || undefined,
  })) {
    if (value !== undefined && value !== "") params.set(key, String(value));
  }

  return params.toString();
}

export function sectionRows(rows: PriceListRow[]): Section[] {
  const sections: Section[] = [];

  for (const row of rows) {
    const sectionKey =
      row.type === "package"
        ? "pkg"
        : row.category !== null
          ? `c:${row.category.id}`
          : "none";
    let section = sections[sections.length - 1];

    if (section === undefined || section.key !== sectionKey) {
      section = {
        key: sectionKey,
        label: row.type === "package" ? "پکیج‌ها" : (row.category?.name ?? "سایر کالاها"),
        groups: [],
      };
      sections.push(section);
    }

    const key = row.brand !== null ? `b:${row.brand.name}` : "none";
    const last = section.groups[section.groups.length - 1];

    if (last !== undefined && last.key === key) {
      last.rows.push(row);
    } else {
      section.groups.push({
        key,
        brand: row.brand,
        label: row.brand?.name ?? "—",
        rows: [row],
      });
    }
  }

  return sections;
}

/* ─── جدول ───────────────────────────────────────────────────────────── */

function ScrollTable({ sections }: { sections: Section[] }) {
  const compact = useCompact();
  const {
    ref: scrollRef,
    atEnd,
    hasMore,
    scrolled,
    onScroll,
    touched,
  } = useScrollHint(sections.length > 0, { oncePerSession: false, delay: 1200 });

  // گوشی: کل جدول تا عرض صفحه کوچک می‌شود و فقط خود جدول زوم می‌شود.
  if (compact) {
    return (
      <div className="border-line bg-surface overflow-hidden rounded-xl border shadow-sm">
        <ZoomTable>
          <PriceTable sections={sections} />
        </ZoomTable>
      </div>
    );
  }

  return (
    <div className="border-line bg-surface relative overflow-hidden rounded-xl border shadow-sm">
      <div
        ref={scrollRef}
        onScroll={onScroll}
        onPointerDown={touched}
        onTouchStart={touched}
        // `relative` لازم است تا متن مخفی صفحه‌خوان از قاب بیرون نزند.
        className="relative overflow-x-auto overscroll-x-contain"
      >
        <PriceTable sections={sections} />
      </div>

      {/* لبهٔ محو سمت چپ: «ستون‌های بیشتری آن طرف است». ته جدول که رسید، می‌رود. */}
      <span
        aria-hidden
        className={cn(
          "from-surface pointer-events-none absolute inset-y-0 end-0 w-12 bg-linear-to-r to-transparent transition-opacity duration-300",
          hasMore && !atEnd ? "opacity-100" : "opacity-0",
        )}
      />

      {/* نشان متحرک، تا مشتری خودش جدول را نکشیده. */}
      {hasMore && !scrolled && !atEnd && (
        <span
          aria-hidden
          className="bg-ink/85 text-page pointer-events-none absolute end-3 bottom-3 inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold shadow-lg backdrop-blur"
        >
          <IconArrowLeft className="animate-nudge-left size-4" />
          برای دیدن قیمت، به چپ بکشید
        </span>
      )}
    </div>
  );
}

/**
 * جدول: ردیف تیتر روی گرادیان رنگ تم (از رنگ تم به تیره‌اش) با نوشتهٔ سفید؛
 * سرِ هر دسته یک جداکنندهٔ وسط‌چین روی زمینهٔ کم‌رنگ تم. تیتر و نام دسته هم‌اندازه‌اند.
 * خط‌ها ممتد و تیز؛ ستون برند زمینهٔ کم‌رنگ دارد. همه وسط‌چین‌اند جز خانهٔ «کالا»
 * که عکس و نام را کنار هم و راست‌چین دارد، تا نام درست جلوی عکس بنشیند.
 *
 * PDF همین کامپوننت است: صفحهٔ `/print/price-list` همین جدول را می‌کشد و
 * Chromium سرور از آن PDF می‌گیرد، پس صفحه و PDF یکی‌اند.
 *
 * روی گوشی همین جدول است؛ اگر در عرض جا نشد، افقی اسکرول می‌شود (`ScrollTable`).
 */
const COLUMNS = ["برند", "کالا", "توضیحات", "قیمت", "خرید اعتباری"];

export function PriceTable({ sections }: { sections: Section[] }) {
  return (
    <table className="w-full min-w-[40rem] border-collapse text-center text-sm">
      <thead>
        {/*
          روی گوشی تک‌رنگ: مرورگر گوشی گرادیانِ ردیف جدول را جدا روی هر خانه
          می‌کشد و تیتر تکه‌تکه می‌شد. از sm به بالا (و در PDF) گرادیان یکپارچه است.
        */}
        <tr className="bg-brand sm:from-brand sm:to-brand-deep text-white sm:bg-linear-to-l">
          {COLUMNS.map((title) => (
            <th
              key={title}
              className={cn(
                "px-3 py-3 text-sm font-bold whitespace-nowrap",
                // ستون کالا پهنای ثابت دارد و توضیحات باقی را می‌گیرد، تا توضیحات
                // درست وسطِ بین کالا و قیمت بنشیند.
                title === "کالا" && "w-72 text-start",
              )}
            >
              {title}
            </th>
          ))}
        </tr>
      </thead>

      {sections.map((section) => (
        <tbody key={section.key}>
          <tr className="border-line border-t">
            <th
              colSpan={COLUMNS.length}
              scope="colgroup"
              className="bg-brand-tint/60 px-3 py-2.5"
            >
              <span className="flex items-center justify-center gap-3">
                <span
                  aria-hidden
                  className="to-brand/60 h-px max-w-40 flex-1 bg-linear-to-l from-transparent"
                />
                <span className="text-brand text-base font-bold">{section.label}</span>
                <span className="bg-brand rounded-full px-2 py-0.5 text-[11px] font-bold text-white">
                  {toPersianDigits(sectionCount(section))} کالا
                </span>
                <span
                  aria-hidden
                  className="to-brand/60 h-px max-w-40 flex-1 bg-linear-to-r from-transparent"
                />
              </span>
            </th>
          </tr>

          {section.groups.map((group) =>
            group.rows.map((row, index) => (
              <tr
                key={`${row.type}-${row.id}`}
                className="border-line hover:bg-brand-tint/30 border-t transition-colors"
              >
                {index === 0 && (
                  <td
                    rowSpan={group.rows.length}
                    className="bg-page-tint/70 border-line w-24 border-e px-2 py-3 align-middle"
                  >
                    <BrandCell group={group} />
                  </td>
                )}

                <td className="px-3 py-2">
                  <div className="flex items-center gap-2.5">
                    <Thumb row={row} />
                    <NameCell row={row} />
                  </div>
                </td>

                <td className="text-ink-muted px-3 py-2 text-xs leading-6">
                  {row.note ?? <span className="text-ink-muted/40">—</span>}
                </td>

                <td className="w-32 px-3 py-2 whitespace-nowrap">
                  <PriceCell row={row} />
                </td>

                <td className="w-32 px-2 py-2">
                  <ChequePill available={row.cheque_available} />
                </td>
              </tr>
            )),
          )}
        </tbody>
      ))}
    </table>
  );
}

function sectionCount(section: Section): number {
  return section.groups.reduce((sum, group) => sum + group.rows.length, 0);
}

function BrandCell({ group }: { group: Group }) {
  if (group.brand === null) {
    return <span className="text-ink-muted/50 block text-xs">—</span>;
  }

  const body = (
    <span className="flex flex-col items-center gap-1.5">
      <BrandLogo group={group} />
      <span className="text-ink line-clamp-2 text-xs font-bold">{group.label}</span>
    </span>
  );

  return group.brand.slug != null ? (
    <Link
      href={`/brands/${encodeURIComponent(group.brand.slug)}`}
      className="block transition hover:opacity-80"
    >
      {body}
    </Link>
  ) : (
    body
  );
}

function BrandLogo({ group }: { group: Group }) {
  const box = "size-11 rounded-lg";
  const logo = group.brand?.logo ?? null;

  return logo !== null ? (
    // لوگو کوچک و از سرور خودمان است.
    // eslint-disable-next-line @next/next/no-img-element
    <img
      src={logo.thumb_url}
      alt={group.label}
      className={cn(box, "bg-surface ring-line object-contain p-1 ring-1")}
    />
  ) : (
    <span
      aria-hidden
      className={cn(
        box,
        "bg-surface ring-line text-ink-muted grid place-items-center text-sm font-black ring-1",
      )}
    >
      {group.label.slice(0, 1)}
    </span>
  );
}

/* ─── خانه‌ها ────────────────────────────────────────────────────────── */

function Thumb({ row }: { row: PriceListRow }) {
  const box = "size-11 rounded-lg";

  return (
    <Link href={itemHref({ type: row.type, slug: row.slug })} className="shrink-0">
      {row.image !== null ? (
        // eslint-disable-next-line @next/next/no-img-element
        <img
          src={row.image}
          alt={row.name}
          loading="lazy"
          className={cn(
            box,
            "bg-surface ring-line object-cover ring-1 transition hover:scale-105",
          )}
        />
      ) : (
        <span
          aria-hidden
          className={cn(
            box,
            "bg-page-tint ring-line text-ink-muted/50 grid place-items-center ring-1",
          )}
        >
          <IconBox className="size-5" />
        </span>
      )}
    </Link>
  );
}

function NameCell({ row }: { row: PriceListRow }) {
  return (
    <div className="min-w-0 text-start">
      <Link
        href={itemHref({ type: row.type, slug: row.slug })}
        className="hover:text-brand text-ink block text-sm leading-6 font-bold transition"
      >
        {row.name}
      </Link>
      {row.contents !== null && row.contents.length > 0 && (
        <span className="text-ink-muted block text-[11px] leading-5">
          {row.contents
            .map((one) => `${one.name} × ${toPersianDigits(one.qty)}`)
            .join("، ")}
        </span>
      )}
      {row.stock <= 0 && (
        <span className="inline-block rounded-full bg-rose-600/10 px-2 text-[10px] font-bold text-rose-600">
          ناموجود
        </span>
      )}
    </div>
  );
}

function PriceCell({ row }: { row: PriceListRow }) {
  const discounted = row.compare_at_rial !== null && row.compare_at_rial > row.cash_rial;

  return (
    <span className="inline-flex flex-col items-center">
      {discounted && (
        <s className="text-ink-muted text-[11px] tabular-nums" data-numeric>
          <Money rial={row.compare_at_rial ?? 0} />
        </s>
      )}
      <b
        className={cn("text-sm tabular-nums", discounted ? "text-rose-600" : "text-ink")}
        data-numeric
      >
        <Money rial={row.cash_rial} />
      </b>
    </span>
  );
}

function ChequePill({ available }: { available: boolean }) {
  return available ? (
    <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-600/10 py-1 ps-1 pe-3 text-xs font-semibold text-emerald-800 dark:text-emerald-300">
      <span className="grid size-5 place-items-center rounded-full bg-emerald-700 text-white">
        <IconCheck className="size-3" />
      </span>
      دارد
    </span>
  ) : (
    <span className="bg-page-tint text-ink-muted inline-flex items-center gap-1.5 rounded-full py-1 ps-1 pe-3 text-xs font-semibold">
      <span className="bg-line/80 grid size-5 place-items-center rounded-full">
        <IconClose className="size-3" />
      </span>
      ندارد
    </span>
  );
}
