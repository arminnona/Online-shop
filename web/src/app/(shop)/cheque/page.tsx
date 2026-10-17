"use client";

import Link from "next/link";
import { useState } from "react";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { ChequeTile, chequeView } from "@/components/shop/cheque-rail";
import { IconArrowLeft, IconWallet } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Pagination } from "@/components/ui/pagination";
import { errorMessage } from "@/lib/api/errors";
import { useChequeItems } from "@/lib/api/shop";

/**
 * فهرست کامل کالاهای قابل خرید چکی.
 *
 * **مسیر عمومی است و محتوایش هم.** فهرست را همه می‌بینند؛ فقط عددِ
 * قیمت چکی پشت شرط می‌ماند. پیش از این، مهمان اینجا یک صفحهٔ خالی
 * می‌دید و نمی‌فهمید پشت این در چه هست.
 *
 * سه حالت از هم جدا می‌شوند چون **کار بعدیِ مشتری** در هر کدام فرق
 * دارد: مهمان باید وارد شود، مشتریِ بدون اجازه باید شرایط را بخواند، و
 * مشتریِ مجاز قیمت‌ها را می‌بیند.
 *
 * @see docs/LOYALTY_PLAN.md تصمیم ۴
 */
export default function ChequePage() {
  const [page, setPage] = useState(1);
  const cheque = useChequeItems(page, 24);

  const items = cheque.data?.items ?? [];
  const total = Number(cheque.data?.meta.total ?? 0);
  const view = chequeView(
    cheque.data?.signed_in === true,
    cheque.data?.can_see_prices === true,
  );

  return (
    <div className="space-y-6">
      <Breadcrumbs trail={[{ label: "خانه", href: "/" }, { label: "خرید چکی" }]} />

      {/* همان پوستهٔ نوار صفحه اصلی، بدون ریل: عنوانش اینجا سرصفحهٔ صفحه است. */}
      <section className="brand-wash flex flex-wrap items-center gap-3 rounded-3xl px-5 py-4 [--wash-ring:88px]">
        <IconWallet className="size-7 shrink-0" />
        <div className="min-w-0 flex-1">
          <h1 className="text-lg font-bold">خرید چکی</h1>
          <p className="text-sm text-white/80">
            کالاهایی که می‌توانید با چک بخرید. قیمت‌های زیر، قیمت چکی‌اند.
          </p>
        </div>

        <Link
          href="/cheque/terms"
          className="text-brand inline-flex shrink-0 items-center gap-1.5 rounded-2xl bg-white px-4 py-2 text-xs font-bold transition hover:gap-2.5"
        >
          شرایط خرید چکی
          <IconArrowLeft className="size-3.5" />
        </Link>
      </section>

      {cheque.isError && <Alert tone="error">{errorMessage(cheque.error)}</Alert>}

      {view !== "allowed" && <WhyNoPrices view={view} />}

      {cheque.isLoading ? (
        <TileGridSkeleton />
      ) : items.length === 0 ? (
        <Alert tone="info">هنوز کالایی برای خرید چکی ثبت نشده است.</Alert>
      ) : (
        <div className="space-y-5">
          <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-6">
            {items.map((item) => (
              <li key={`${item.type}-${item.id}`} className="flex">
                <ChequeTile item={item} view={view} />
              </li>
            ))}
          </ul>

          <Pagination
            page={Number(cheque.data?.meta.page ?? 1)}
            lastPage={Number(cheque.data?.meta.last_page ?? 1)}
            total={total}
            noun="کالا"
            onChange={setPage}
          />
        </div>
      )}
    </div>
  );
}

/** اسکلت شبکه کاشی‌ها؛ چیدمان از همان رندر اول جا می‌گیرد. */
function TileGridSkeleton() {
  return (
    <ul
      aria-hidden
      className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-6"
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
    <Alert tone="info" title="خرید چکی برای حساب شما هنوز فعال نیست">
      <p className="leading-7">
        خرید چکی با خرید کردن باز می‌شود: هر خرید امتیاز می‌دهد و هر پلهٔ امتیاز، سقف چک
        بالاتری دارد. صفحهٔ شرایط نشان می‌دهد الان کجای این پله‌ها هستید و تا پلهٔ بعد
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
