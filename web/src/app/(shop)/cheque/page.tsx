"use client";

import Link from "next/link";
import { useState } from "react";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { ChequeTile } from "@/components/shop/cheque-rail";
import { IconArrowLeft, IconWallet } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Pagination } from "@/components/ui/pagination";
import { errorMessage } from "@/lib/api/errors";
import { useChequeItems } from "@/lib/api/shop";
import { useAuth } from "@/lib/auth";

/**
 * فهرست کامل کالاهای قابل خرید چکی.
 *
 * **مسیرِ عمومی است ولی محتوایش نیست.** هر کسی می‌تواند آدرس را باز کند
 * — ولی سرور برای کسی که اجازه ندارد فهرست خالی و `is_visible: false`
 * می‌فرستد، و اینجا به‌جای فهرست، توضیح داده می‌شود چرا. بستن خودِ مسیر
 * بدتر بود: مشتریِ مجازی که لینک را ذخیره کرده و نشستش منقضی شده، به
 * صفحه ۴۰۴ می‌خورد و فکر می‌کرد قابلیت حذف شده.
 *
 * سه حالتِ «خالی» از هم جدا می‌شوند چون کار بعدیِ مشتری در هر کدام فرق
 * دارد: مهمان باید وارد شود، مشتریِ بدون اجازه باید تماس بگیرد، و
 * فهرستِ واقعاً خالی فقط منتظر کالاست.
 *
 * @see docs/LOYALTY_PLAN.md تصمیم ۴
 */
export default function ChequePage() {
  const [page, setPage] = useState(1);
  const cheque = useChequeItems(page, 24);
  const { user } = useAuth();

  const items = cheque.data?.items ?? [];
  const total = Number(cheque.data?.meta.total ?? 0);
  const visible = cheque.data?.is_visible === true;

  return (
    <div className="space-y-6">
      <Breadcrumbs trail={[{ label: "خانه", href: "/" }, { label: "خرید چکی" }]} />

      {/* همان پوستهٔ نوار صفحه اصلی، بدون ریل: عنوانش اینجا سرصفحهٔ صفحه است. */}
      <section className="brand-wash flex items-center gap-3 rounded-3xl px-5 py-4 [--wash-ring:88px]">
        <IconWallet className="size-7 shrink-0" />
        <div className="min-w-0">
          <h1 className="text-lg font-bold">خرید چکی</h1>
          <p className="text-sm text-white/80">
            کالاهایی که می‌توانید با چک بخرید. قیمت‌های زیر، قیمت چکی‌اند.
          </p>
        </div>
      </section>

      {cheque.isError && <Alert tone="error">{errorMessage(cheque.error)}</Alert>}

      {cheque.isLoading ? (
        <TileGridSkeleton />
      ) : !visible ? (
        <NotAvailable signedIn={user !== null} />
      ) : (
        <div className="space-y-5">
          <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-6">
            {items.map((item) => (
              <li key={`${item.type}-${item.id}`} className="flex">
                <ChequeTile item={item} />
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

/** چرا فهرستی نیست، و کار بعدی چیست. */
function NotAvailable({ signedIn }: { signedIn: boolean }) {
  if (!signedIn) {
    return (
      <Alert tone="info" title="برای دیدن کالاهای چکی وارد شوید">
        <p className="leading-7">
          خرید چکی به گروه مشتری بستگی دارد، پس قیمت‌های چکی فقط پس از ورود نشان داده
          می‌شوند.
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
    <Alert tone="info" title="خرید چکی برای حساب شما فعال نیست">
      <p className="leading-7">
        امکان خرید چکی به گروه مشتری و سابقه خرید بستگی دارد. برای بررسی شرایط، با
        پشتیبانی تماس بگیرید.
      </p>
    </Alert>
  );
}
