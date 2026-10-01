import Link from "next/link";

import { Badge } from "@/components/ui/badge";

export default function AdminDashboardPage() {
  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-brand text-2xl font-bold">داشبورد</h1>
        <p className="text-ink-muted mt-1 text-sm">
          کاتالوگ آماده است. بخش‌های فروش، انبار و گزارش‌ها در مرحله‌های بعدی ساخته
          می‌شوند.
        </p>
      </header>

      <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <DashboardCard
          href="/admin/categories"
          title="دسته‌ها و مشخصات"
          description="درخت دسته‌بندی و مشخصه‌هایی که هر دسته تعریف می‌کند."
          ready
        />
        <DashboardCard
          href="/admin/products"
          title="محصول‌ها"
          description="ثبت محصول در پنج مرحله، با مشخصات دسته و قیمت پایه."
          ready
        />
        <DashboardCard
          href="/admin/packages"
          title="پکیج‌ها"
          description="اجزا، ظرفیت لحظه‌ای و سهم هر جزء از قیمت."
          ready
        />
        <DashboardCard
          href="/admin/units"
          title="واحدهای فروش"
          description="عدد، جعبه، کارتن و ضریب تبدیل هر کدام."
          ready
        />
      </section>

      <section className="plain-surface rounded-2xl p-5">
        <h2 className="font-semibold">در راه</h2>
        <ul className="text-ink-muted mt-3 grid gap-2 text-sm sm:grid-cols-2">
          <li>قیمت گروهی و پله‌ای، جشنواره و سقف خرید</li>
          <li>رسید ورود، موجودی و دفتر مالکیت</li>
          <li>سبد، ثبت سفارش و مراحل سفارش</li>
          <li>پرداخت، چک و فاکتور</li>
        </ul>
      </section>
    </div>
  );
}

function DashboardCard({
  href,
  title,
  description,
  ready,
}: {
  href: string;
  title: string;
  description: string;
  ready?: boolean;
}) {
  return (
    <Link
      href={href}
      className="glass hover:border-accent-500/50 block rounded-2xl p-5 transition"
    >
      <div className="flex items-start justify-between gap-2">
        <h2 className="text-brand font-semibold">{title}</h2>
        {ready === true && <Badge tone="success">آماده</Badge>}
      </div>
      <p className="text-ink-muted mt-2 text-sm leading-6">{description}</p>
    </Link>
  );
}
