"use client";

import Link from "next/link";
import { Suspense } from "react";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { ChequeTile, chequeView } from "@/components/shop/cheque-rail";
import { FilterLayout, type SortOption } from "@/components/shop/filters/filter-layout";
import {
  activeFilterCount,
  useListFilters,
} from "@/components/shop/filters/use-list-filters";
import { IconArrowLeft } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Pagination } from "@/components/ui/pagination";
import { errorMessage } from "@/lib/api/errors";
import { useChequeItems } from "@/lib/api/shop";
import { cn } from "@/lib/cn";

/**
 * فهرست کامل کالاهای قابل خرید اعتباری، با فیلتر.
 *
 * **مسیر عمومی است و محتوایش هم.** فهرست را همه می‌بینند؛ فقط عددِ
 * قیمت چکی پشت شرط می‌ماند. پیش از این، مهمان اینجا یک صفحهٔ خالی
 * می‌دید و نمی‌فهمید پشت این در چه هست.
 *
 * سه حالت از هم جدا می‌شوند چون **کار بعدیِ مشتری** در هر کدام فرق
 * دارد: مهمان باید وارد شود، مشتریِ بدون اجازه باید شرایط را بخواند، و
 * مشتریِ مجاز قیمت‌ها را می‌بیند.
 *
 * فیلترها همان قالب مشترک فهرست‌هاست (`FilterLayout`)، به‌علاوهٔ **حداقل مدت
 * چک** — که فقط برای کسی می‌آید که قیمت چکی را می‌بیند (سرور مدت را برای بقیه
 * نمی‌فرستد).
 *
 * @see docs/LOYALTY_PLAN.md تصمیم ۴
 */
export default function ChequePage() {
  return (
    <Suspense fallback={<TileGridSkeleton />}>
      <ChequeList />
    </Suspense>
  );
}

const SORTS: SortOption[] = [
  { value: undefined, label: "تازه‌ترین" },
  { value: "price_asc", label: "ارزان‌ترین" },
  { value: "price_desc", label: "گران‌ترین" },
  { value: "days_desc", label: "بیشترین مهلت" },
];

const SORT_KEYS = SORTS.flatMap((one) => (one.value === undefined ? [] : [one.value]));

function ChequeList() {
  const { filters, change, reset } = useListFilters(SORT_KEYS);
  const cheque = useChequeItems(filters.page, 24, filters);

  const items = cheque.data?.items ?? [];
  const total = Number(cheque.data?.meta.total ?? 0);
  const view = chequeView(
    cheque.data?.signed_in === true,
    cheque.data?.can_see_prices === true,
  );
  const narrowed = activeFilterCount(filters) > 0 || filters.q.trim() !== "";

  return (
    <div className="space-y-6">
      <Breadcrumbs trail={[{ label: "خانه", href: "/" }, { label: "خرید اعتباری" }]} />

      {cheque.isError && <Alert tone="error">{errorMessage(cheque.error)}</Alert>}

      {cheque.data !== undefined && view !== "allowed" && <WhyNoPrices view={view} />}

      {view === "allowed" && cheque.data?.can_buy === false && (
        <Alert tone="info">
          خرید اعتباری برای حساب شما فعال نیست.{" "}
          <Link href="/cheque/terms" className="text-brand font-bold underline">
            دیدن شرایط
          </Link>
        </Alert>
      )}

      {cheque.data !== undefined && !cheque.data.is_visible && !narrowed ? (
        <Alert tone="info">هنوز کالایی برای خرید اعتباری ثبت نشده است.</Alert>
      ) : (
        <FilterLayout
          facets={cheque.data?.facets}
          filters={filters}
          change={change}
          reset={reset}
          sorts={SORTS}
          total={total}
          config={{
            price: true,
            category: true,
            brand: true,
            days: true,
            toggles: ["in_stock", "discounted"],
          }}
        >
          {cheque.isLoading ? (
            <TileGridSkeleton />
          ) : items.length === 0 ? (
            <Alert tone="info">
              با این فیلترها کالایی پیدا نشد.{" "}
              <button
                type="button"
                className="text-brand font-bold underline"
                onClick={() => (filters.q !== "" ? change({ q: "" }) : reset())}
              >
                پاک کردن فیلترها
              </button>
            </Alert>
          ) : (
            <div
              className={cn(
                "space-y-5 transition-opacity duration-300",
                cheque.isPlaceholderData && "opacity-60",
              )}
            >
              <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
                {items.map((item, index) => (
                  <li
                    key={`${item.type}-${item.id}`}
                    className="animate-fade-up flex"
                    style={{ animationDelay: `${Math.min(index, 11) * 35}ms` }}
                  >
                    <ChequeTile item={item} view={view} />
                  </li>
                ))}
              </ul>

              <Pagination
                page={Number(cheque.data?.meta.page ?? 1)}
                lastPage={Number(cheque.data?.meta.last_page ?? 1)}
                total={total}
                noun="کالا"
                onChange={(page) => change({ page })}
              />
            </div>
          )}
        </FilterLayout>
      )}
    </div>
  );
}

/** اسکلت شبکه کاشی‌ها؛ چیدمان از همان رندر اول جا می‌گیرد. */
function TileGridSkeleton() {
  return (
    <ul
      aria-hidden
      className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5"
    >
      {Array.from({ length: 12 }, (_, index) => (
        <li key={index} className="skeleton h-56 rounded-2xl" />
      ))}
    </ul>
  );
}

/** چرا قیمت‌ها نیستند، و کار بعدی چیست. */
function WhyNoPrices({ view }: { view: "guest" | "not-allowed" }) {
  if (view === "guest") {
    return (
      <Alert tone="info" title="برای دیدن قیمت چکی وارد شوید">
        <p className="leading-7">
          قیمت چکی به گروه مشتری بستگی دارد، پس فقط پس از ورود نشان داده می‌شود. فهرست
          کالاها را همین‌جا می‌بینید.
        </p>

        <Link
          href="/login"
          className="bg-brand mt-3 inline-flex items-center gap-2 rounded-2xl px-5 py-2.5 text-sm font-bold text-white transition hover:gap-3"
        >
          ورود یا ثبت‌نام
          <IconArrowLeft className="size-4" />
        </Link>
      </Alert>
    );
  }

  return (
    <Alert tone="info" title="خرید اعتباری برای حساب شما هنوز فعال نیست">
      <p className="leading-7">
        خرید اعتباری با خرید کردن باز می‌شود: هر خرید امتیاز می‌دهد و هر پلهٔ امتیاز، سقف
        چک بالاتری دارد. صفحهٔ شرایط نشان می‌دهد الان کجای این پله‌ها هستید و تا پلهٔ بعد
        چقدر مانده.
      </p>

      <Link
        href="/cheque/terms"
        className="bg-brand mt-3 inline-flex items-center gap-2 rounded-2xl px-5 py-2.5 text-sm font-bold text-white transition hover:gap-3"
      >
        دیدن شرایط و محاسبه
        <IconArrowLeft className="size-4" />
      </Link>
    </Alert>
  );
}
