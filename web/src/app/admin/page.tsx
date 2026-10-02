"use client";

import Link from "next/link";

import {
  IconArrowLeft,
  IconBox,
  IconClock,
  IconGrid,
  IconList,
  IconReceipt,
  IconTag,
  IconTruck,
  IconUser,
  IconWallet,
} from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { useOrders, usePayments, stageTone } from "@/lib/api/orders";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatJalaliShort, formatToman, toPersianDigits } from "@/lib/format";

/**
 * داشبورد پنل ادمین.
 *
 * **عددها از همان endpointهای موجود می‌آیند و نه از یک API گزارش.**
 * گزارش‌ها فاز ۲ هستند؛ تا آن موقع هر کارت یک درخواست فهرست با فیلتر
 * خودش می‌زند و فقط `meta.total` را می‌خواند. ارزان است چون صفحه‌بندی
 * شده و هیچ ردیفی رندر نمی‌شود، و مهم‌تر اینکه **عدد و فهرست یکی
 * می‌مانند**: زدن روی کارت دقیقاً همان فیلتر را باز می‌کند که عدد از آن
 * آمده.
 *
 * چهار کارت بالا همه **کار** هستند و نه آمار: چیزی که منتظر کسی است.
 * «جمع فروش امسال» عدد خوبی است ولی کاری نمی‌خواهد و جایش گزارش‌هاست.
 *
 * دسترسی هر کارت جدا بررسی می‌شود: کسی که پرداخت‌ها را نمی‌بیند، نباید
 * شمارش پرداخت منتظر تأیید را هم ببیند.
 *
 * @see docs/SPEC.md بخش ۱۷ و ۱۹
 */
export default function AdminDashboardPage() {
  const { can, user } = useAuth();

  const seeOrders = can("orders.view");
  const seePayments = can("payments.view");

  /*
   | هر کارت کوئری خودش را دارد و وضعیت بارگذاری هم از **همان** خوانده
   | می‌شود. خواندن isLoading یکی و data دیگری، کارتی می‌سازد که یک
   | لحظه صفر نشان می‌دهد و بعد عدد واقعی می‌پرد بالا.
   */
  const overdue = useOrders({ overdue: true });
  const awaiting = useOrders({ stage: "awaiting_payment" });
  const cheques = useOrders({ uncleared_cheque: true });
  const pendingPayments = usePayments({ status: "pending" });
  const recent = useOrders({});

  return (
    <div className="space-y-6">
      <header className="space-y-1">
        <h1 className="text-2xl font-bold">
          سلام{user?.name !== undefined ? `، ${user.name}` : ""}
        </h1>
        <p className="text-ink-muted text-sm">کارهایی که منتظر شما هستند.</p>
      </header>

      {seeOrders ? (
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <Tile
            icon={<IconClock />}
            label="منتظر پرداخت"
            value={awaiting.isLoading ? null : (awaiting.data?.meta.total ?? 0)}
            href="/admin/orders?stage=awaiting_payment"
          />
          <Tile
            icon={<IconReceipt />}
            label="معوق"
            value={overdue.isLoading ? null : (overdue.data?.meta.total ?? 0)}
            href="/admin/orders?overdue=1"
            urgent={(overdue.data?.meta.total ?? 0) > 0}
          />
          <Tile
            icon={<IconWallet />}
            label="پرداخت منتظر بررسی"
            /*
              این عدد **پرداخت** است و نه سفارش. جایگزین کردنش با
              «سفارش‌های مرحله بررسی پرداخت» وسوسه‌انگیز بود ولی غلط
              است: یک سفارش می‌تواند دو فیش داشته باشد و یکی تأیید شده
              باشد.
            */
            value={
              !seePayments || pendingPayments.isLoading
                ? null
                : (pendingPayments.data?.meta.total ?? 0)
            }
            href="/admin/payments?status=pending"
            disabled={!seePayments}
          />
          <Tile
            icon={<IconTag />}
            label="چک نقد نشده"
            value={cheques.isLoading ? null : (cheques.data?.meta.total ?? 0)}
            href="/admin/orders?uncleared_cheque=1"
            urgent={(cheques.data?.meta.total ?? 0) > 0}
          />
        </div>
      ) : (
        <Alert tone="info">
          شما به سفارش‌ها دسترسی ندارید، پس خلاصه کارها نشان داده نمی‌شود.
        </Alert>
      )}

      {seeOrders && (
        <section className="space-y-3">
          <div className="flex items-baseline justify-between">
            <h2 className="font-bold">تازه‌ترین سفارش‌ها</h2>
            <Link
              href="/admin/orders"
              className="text-brand flex items-center gap-1 text-sm hover:gap-1.5"
            >
              همه سفارش‌ها
              <IconArrowLeft className="size-3.5" />
            </Link>
          </div>

          {recent.isLoading ? (
            <div className="space-y-2" aria-hidden>
              {Array.from({ length: 4 }, (_, index) => (
                <div key={index} className="skeleton h-12 rounded-xl" />
              ))}
            </div>
          ) : (recent.data?.rows ?? []).length === 0 ? (
            <Alert tone="info">هنوز سفارشی ثبت نشده است.</Alert>
          ) : (
            /* جدول روی زمینه ساده می‌ماند — قاعده خوانایی SPEC بخش ۲۰. */
            <div className="plain-surface overflow-x-auto rounded-2xl">
              <table className="w-full text-sm">
                <thead className="bg-surface-2 text-ink-muted text-xs">
                  <tr>
                    <th className="px-4 py-2.5 text-start font-medium">شماره</th>
                    <th className="px-4 py-2.5 text-start font-medium">مشتری</th>
                    <th className="px-4 py-2.5 text-start font-medium">مرحله</th>
                    <th className="px-4 py-2.5 text-start font-medium">تاریخ</th>
                    <th className="px-4 py-2.5 text-start font-medium">مبلغ</th>
                  </tr>
                </thead>

                <tbody className="divide-line divide-y">
                  {(recent.data?.rows ?? []).slice(0, 8).map((order) => (
                    <tr key={order.id} className="hover:bg-page-tint/60 transition">
                      <td className="px-4 py-2.5">
                        <Link
                          href={`/admin/orders?q=${encodeURIComponent(order.number)}`}
                          className="hover:text-brand font-medium"
                          dir="ltr"
                          data-numeric
                        >
                          {order.number}
                        </Link>
                      </td>
                      <td className="text-ink-muted max-w-40 truncate px-4 py-2.5">
                        {order.customer_name}
                      </td>
                      <td className="px-4 py-2.5">
                        <Badge tone={stageTone(order.stage)}>{order.stage_label}</Badge>
                      </td>
                      <td className="text-ink-muted px-4 py-2.5 text-xs">
                        {formatJalaliShort(order.placed_at)}
                      </td>
                      <td className="px-4 py-2.5 font-medium" data-numeric>
                        {formatToman(order.total_rial)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
      )}

      <section className="space-y-3">
        <h2 className="font-bold">میان‌برها</h2>

        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          <Shortcut
            href="/admin/products"
            icon={<IconBox />}
            title="محصول‌ها"
            body="افزودن کالا، تصویر، قیمت پایه و ویرایش گروهی."
            allowed={can("catalog.view")}
          />
          <Shortcut
            href="/admin/categories"
            icon={<IconGrid />}
            title="دسته‌ها و مشخصات"
            body="درخت دسته‌بندی و مشخصه‌هایی که هر دسته تعریف می‌کند."
            allowed={can("catalog.view")}
          />
          <Shortcut
            href="/admin/inventory"
            icon={<IconTruck />}
            title="موجودی و رسیدها"
            body="رسید ورود با قیمت خرید، و اصلاح موجودی با دلیل."
            allowed={can("inventory.view")}
          />
          <Shortcut
            href="/admin/payments"
            icon={<IconWallet />}
            title="پرداخت‌ها و چک‌ها"
            body="تأیید فیش، وضعیت بانکی چک و سررسیدها."
            allowed={seePayments}
          />
          <Shortcut
            href="/admin/prices"
            icon={<IconTag />}
            title="قیمت‌ها و سقف‌ها"
            body="قیمت گروهی و پله‌ای، جشنواره و سقف خرید."
            allowed={can("prices.view")}
          />
          <Shortcut
            href="/admin/partners"
            icon={<IconUser />}
            title="شرکا"
            body="شریک اصلی و عادی، و ارزش انبار به تفکیک مالک."
            allowed={can("partners.view")}
          />
        </ul>
      </section>

      {/*
        آنچه هنوز ساخته نشده، اینجا **صریح** نوشته می‌شود و نه در منو با
        یک «به‌زودی» کوچک: ادمینی که دنبال گزارش می‌گردد باید یک‌جا
        بفهمد کجا را بگردد و کجا را نه.
      */}
      <section className="plain-surface rounded-2xl p-5">
        <h2 className="flex items-center gap-2 font-bold">
          <IconList className="text-ink-muted size-4.5" />
          در مرحله بعدی
        </h2>

        <ul className="text-ink-muted mt-3 grid gap-2 text-sm sm:grid-cols-2">
          <li>مصرف اعتبار، اعتبار دستی و حساب جذب‌نشده</li>
          <li>دفتر مالکیت، انتقال بین شرکا و تسویه</li>
          <li>پنل شریک و مرجوعی</li>
          <li>ورود و خروج اکسل</li>
          <li>داشبورد و گزارش‌های فروش</li>
          <li>اتصال به سرویس پیامک واقعی</li>
        </ul>
      </section>
    </div>
  );
}

/**
 * کارت یک عدد.
 *
 * `value === null` یعنی «هنوز نیامده» و نه صفر — نشان دادن صفر پیش از
 * رسیدن پاسخ، عددی می‌گوید که ممکن است غلط باشد و ادمین بر اساسش
 * تصمیم بگیرد.
 */
function Tile({
  icon,
  label,
  value,
  href,
  urgent = false,
  disabled = false,
}: {
  icon: React.ReactNode;
  label: string;
  value: number | null;
  href: string;
  urgent?: boolean;
  disabled?: boolean;
}) {
  const body = (
    <>
      <span
        className={cn(
          "grid size-9 place-items-center rounded-2xl",
          urgent
            ? "bg-rose-500/12 text-rose-600 dark:text-rose-400"
            : "bg-brand-tint text-brand",
        )}
      >
        {icon}
      </span>

      <span className="text-ink-muted text-xs">{label}</span>

      {disabled ? (
        // بدون دسترسی، اسکلتِ همیشه‌درحال‌چرخش می‌گفت «دارد می‌آید» —
        // در حالی که هیچ‌وقت نمی‌آید.
        <span className="text-ink-muted text-xl font-bold">—</span>
      ) : value === null ? (
        <span className="skeleton h-7 w-10 rounded" aria-hidden />
      ) : (
        <span
          className={cn(
            "text-xl leading-7 font-bold",
            urgent && "text-rose-600 dark:text-rose-400",
          )}
          data-numeric
        >
          {toPersianDigits(value)}
        </span>
      )}
    </>
  );

  if (disabled) {
    return (
      <div className="glass-card flex flex-col gap-2 rounded-3xl p-4 opacity-55">
        {body}
      </div>
    );
  }

  return (
    <Link
      href={href}
      className={cn(
        "glass-card hover-lift flex flex-col gap-2 rounded-3xl p-4",
        urgent && "border-rose-300 dark:border-rose-900",
      )}
    >
      {body}
    </Link>
  );
}

/**
 * میان‌بر.
 *
 * بخشی که کاربر دسترسی‌اش را ندارد **اصلاً ساخته نمی‌شود** و نه اینکه
 * خاکستری بیاید: برخلاف کارت‌های بالا که جایشان در شبکه معنا دارد،
 * اینجا یک کارت غیرفعال فقط می‌گوید «چیزی هست که تو نمی‌بینی».
 */
function Shortcut({
  href,
  icon,
  title,
  body,
  allowed,
}: {
  href: string;
  icon: React.ReactNode;
  title: string;
  body: string;
  allowed: boolean;
}) {
  if (!allowed) {
    return null;
  }

  return (
    <li>
      <Link
        href={href}
        className="glass-card hover-lift flex h-full gap-3 rounded-3xl p-4"
      >
        <span className="bg-brand-tint text-brand grid size-10 shrink-0 place-items-center rounded-2xl">
          {icon}
        </span>

        <span className="min-w-0">
          <span className="block font-medium">{title}</span>
          <span className="text-ink-muted mt-1 block text-xs leading-6">{body}</span>
        </span>
      </Link>
    </li>
  );
}
