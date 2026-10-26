"use client";

import Link from "next/link";

import { IconArrowLeft, IconBox, IconCheck, IconClose } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Money } from "@/components/ui/money";
import { Pagination } from "@/components/ui/pagination";
import { apiUrl } from "@/lib/api/client";
import { errorMessage } from "@/lib/api/errors";
import {
  itemHref,
  usePriceList,
  type ListFilters,
  type PriceListRow,
} from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";
import { useScrollHint } from "@/lib/use-scroll-hint";

/** ردیف‌های پشت‌سرهمِ یک برند (یا «بی‌برند»/«پکیج‌ها») در همین صفحه. */
interface Group {
  key: string;
  brand: PriceListRow["brand"];
  label: string;
  rows: PriceListRow[];
}

/**
 * «لیست کالا» گروه‌گروه بر اساس برند.
 *
 * جدول با ستون برند در کنار (لوگو، نام و تعداد کالا، یک خانه برای همهٔ
 * ردیف‌های آن برند)، عکس کالا، نام و کد کالا، قیمت، و امکان خرید چکی.
 *
 * روی گوشی **همین جدول** است، نه کارت: جدول عرض خودش را نگه می‌دارد و افقی
 * اسکرول می‌شود. برای اینکه معلوم باشد ستون‌های بیشتری سمت چپ است، جدول کمی
 * بعد از باز شدن نرم به چپ می‌لغزد و برمی‌گردد، لبهٔ چپ محو است و تا مشتری
 * خودش نکشیده، نشان متحرک «به چپ بکشید» رویش می‌ماند.
 *
 * ترتیب گروه‌ها را سرور می‌دهد (`PriceListController::groupByBrand`)، پس
 * گروه یک برند در صفحه‌ها پشت هم می‌ماند؛ اینجا فقط ردیف‌های پشت‌سرهم یکی
 * می‌شوند.
 */
export function BrandPriceList({
  filters,
  perPage = 50,
  onPage,
}: {
  filters: ListFilters;
  perPage?: number;
  onPage: (page: number) => void;
}) {
  const list = usePriceList({ filters, perPage });
  const rows = list.data?.items ?? [];
  const total = Number(list.data?.meta.total ?? 0);
  const groups = groupRows(rows);

  return (
    <div className="space-y-4">
      <div className="flex justify-end">
        <a
          href={apiUrl("/shop/price-list/pdf", {
            q: filters.q.trim() || undefined,
            only_cheque: filters.cheque ? 1 : undefined,
          })}
          target="_blank"
          rel="noopener"
          className="border-line hover:bg-page-tint inline-flex items-center rounded-xl border px-4 py-2 text-sm font-medium transition"
        >
          دانلود PDF
        </a>
      </div>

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
          <ScrollTable groups={groups} />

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

function groupRows(rows: PriceListRow[]): Group[] {
  const groups: Group[] = [];

  for (const row of rows) {
    const key =
      row.brand !== null
        ? `b:${row.brand.name}`
        : row.type === "package"
          ? "pkg"
          : "none";
    const last = groups[groups.length - 1];

    if (last !== undefined && last.key === key) {
      last.rows.push(row);
    } else {
      groups.push({
        key,
        brand: row.brand,
        label: row.brand?.name ?? (row.type === "package" ? "پکیج‌ها" : "سایر کالاها"),
        rows: [row],
      });
    }
  }

  return groups;
}

/* ─── جدول ───────────────────────────────────────────────────────────── */

function ScrollTable({ groups }: { groups: Group[] }) {
  const {
    ref: scrollRef,
    atEnd,
    hasMore,
    scrolled,
    onScroll,
    touched,
  } = useScrollHint(groups.length > 0, { oncePerSession: false, delay: 1200 });

  return (
    <div className="glass-card relative overflow-hidden rounded-3xl">
      <div
        ref={scrollRef}
        onScroll={onScroll}
        onPointerDown={touched}
        onTouchStart={touched}
        // `relative` لازم است تا متن مخفی صفحه‌خوان از قاب بیرون نزند.
        className="relative overflow-x-auto overscroll-x-contain"
      >
        <PriceTable groups={groups} />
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

function PriceTable({ groups }: { groups: Group[] }) {
  return (
    <>
      <table className="w-full min-w-[46rem] text-sm">
        <thead>
          <tr className="border-line text-ink-muted border-b text-xs">
            <th className="bg-page-tint/60 border-line w-44 border-e px-4 py-4 text-center font-semibold">
              برند
            </th>
            <th className="w-24 px-4 py-4 text-center font-semibold">عکس کالا</th>
            <th className="px-4 py-4 text-start font-semibold">نام کالا</th>
            <th className="px-4 py-4 text-start font-semibold">قیمت</th>
            <th className="w-40 px-4 py-4 text-center font-semibold">
              امکان خرید اعتباری
            </th>
          </tr>
        </thead>

        {groups.map((group) => (
          <tbody key={group.key} className="border-line border-b last:border-b-0">
            {group.rows.map((row, index) => (
              <tr
                key={`${row.type}-${row.id}`}
                className={cn(
                  "hover:bg-page-tint/40 transition",
                  index > 0 && "border-line/60 border-t border-dashed",
                )}
              >
                {index === 0 && (
                  <td
                    rowSpan={group.rows.length}
                    className="bg-page-tint/60 border-line border-e px-4 py-5 align-middle"
                  >
                    <BrandCell group={group} />
                  </td>
                )}

                <td className="px-4 py-3">
                  <Thumb row={row} />
                </td>

                <td className="px-4 py-3">
                  <NameCell row={row} />
                </td>

                <td className="px-4 py-3 whitespace-nowrap">
                  <PriceCell row={row} />
                </td>

                <td className="px-4 py-3 text-center">
                  <ChequePill available={row.cheque_available} />
                </td>
              </tr>
            ))}
          </tbody>
        ))}
      </table>
    </>
  );
}

function BrandCell({ group }: { group: Group }) {
  const body = (
    <span className="flex flex-col items-center gap-2.5 text-center">
      <BrandLogo group={group} />
      <span className="text-ink text-base font-bold">{group.label}</span>
      <span className="inline-flex items-center gap-1 rounded-full bg-emerald-600/10 px-2.5 py-1 text-xs font-semibold text-emerald-800 dark:text-emerald-300">
        <IconBox className="size-3.5" />
        {toPersianDigits(group.brand?.count ?? group.rows.length)} کالا
      </span>
    </span>
  );

  return group.brand?.slug != null ? (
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

function BrandLogo({ group, small = false }: { group: Group; small?: boolean }) {
  const box = small ? "size-10 rounded-xl" : "size-20 rounded-3xl";
  const logo = group.brand?.logo ?? null;

  return logo !== null ? (
    // لوگو کوچک و از سرور خودمان است.
    // eslint-disable-next-line @next/next/no-img-element
    <img
      src={logo.thumb_url}
      alt={group.label}
      className={cn(box, "bg-surface ring-line/70 object-contain p-2 shadow-sm ring-1")}
    />
  ) : (
    <span
      aria-hidden
      className={cn(
        box,
        "bg-surface ring-line/70 text-ink-muted grid place-items-center font-black shadow-sm ring-1",
        small ? "text-sm" : "text-2xl",
      )}
    >
      {group.brand !== null ? group.label.slice(0, 1) : <IconBox className="size-6" />}
    </span>
  );
}

/* ─── خانه‌ها ────────────────────────────────────────────────────────── */

function Thumb({ row, small = false }: { row: PriceListRow; small?: boolean }) {
  const box = small ? "size-14 rounded-xl" : "size-16 rounded-2xl";

  return (
    <Link
      href={itemHref({ type: row.type, slug: row.slug })}
      className="mx-auto block w-fit"
    >
      {row.image !== null ? (
        // eslint-disable-next-line @next/next/no-img-element
        <img
          src={row.image}
          alt={row.name}
          loading="lazy"
          className={cn(box, "bg-page-tint ring-line/60 object-cover ring-1")}
        />
      ) : (
        <span
          aria-hidden
          className={cn(
            box,
            "bg-page-tint ring-line/60 text-ink-muted/60 grid place-items-center ring-1",
          )}
        >
          <IconBox className="size-6" />
        </span>
      )}
    </Link>
  );
}

function NameCell({ row }: { row: PriceListRow }) {
  return (
    <div className="min-w-0">
      <Link
        href={itemHref({ type: row.type, slug: row.slug })}
        className="hover:text-brand-fg block leading-6 font-semibold transition"
      >
        {row.name}
      </Link>
      {row.sku !== null && (
        <span className="text-ink-muted text-xs">
          کد کالا: <span dir="ltr">{row.sku}</span>
        </span>
      )}
      {row.contents !== null && row.contents.length > 0 && (
        <span className="text-ink-muted block text-xs leading-5">
          {row.contents
            .map((one) => `${one.name} × ${toPersianDigits(one.qty)}`)
            .join("، ")}
        </span>
      )}
      {row.stock <= 0 && (
        <span className="mt-0.5 block text-[11px] font-medium text-rose-600">
          ناموجود
        </span>
      )}
    </div>
  );
}

function PriceCell({ row }: { row: PriceListRow }) {
  return (
    <span className="inline-flex items-baseline gap-1.5">
      <b className="text-ink text-base" data-numeric>
        <Money rial={row.cash_rial} />
      </b>
      {row.compare_at_rial !== null && row.compare_at_rial > row.cash_rial && (
        <s className="text-ink-muted text-xs" data-numeric>
          <Money rial={row.compare_at_rial} />
        </s>
      )}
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
