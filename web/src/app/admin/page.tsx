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
import { DashboardCharts } from "@/components/admin/dashboard-charts";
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
 * چیدمان از بالا به پایین **فوریت** را دنبال می‌کند و نه دسته‌بندی
 * موضوعی: کارت بزرگ جمع کل کارهای باز است، کارت هلویی تنها چیزی که
 * تصمیم آدم می‌خواهد (فیش منتظر بررسی)، و ردیف زیرشان تفکیک همان جمع.
 * همه **کار** هستند و نه آمار: «جمع فروش امسال» عدد خوبی است ولی کاری
 * نمی‌خواهد و جایش گزارش‌هاست.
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
  const overdue = useOrders({ overdue: true }, seeOrders);
  const awaiting = useOrders({ stage: "awaiting_payment" }, seeOrders);
  const cheques = useOrders({ uncleared_cheque: true }, seeOrders);
  const pendingPayments = usePayments({ status: "pending" }, seePayments);
  const recent = useOrders({}, seeOrders);

  /*
   | جمع کارت بزرگ فقط وقتی نشان داده می‌شود که **هر سه** عدد رسیده
   | باشند. جمع ناقص بدتر از نبودِ عدد است: عددی می‌گوید که درست به نظر
   | می‌رسد و نیست.
   */
  const openReady =
    seeOrders && !awaiting.isLoading && !overdue.isLoading && !cheques.isLoading;

  /*
   | یک سفارش می‌تواند هم معوق باشد و هم چک نقدنشده داشته باشد؛ جمع ساده
   | آن را دوبار می‌شمرد. پس اتحاد شناسه‌ها را می‌گیریم. اگر فهرستی
   | صفحه‌بندی شده و همه‌اش نرسیده، باقی‌ماندهٔ شمارش آن را اضافه می‌کنیم.
   */
  const lists = [awaiting.data, overdue.data, cheques.data];
  const openIds = new Set<number>();
  let unseen = 0;
  for (const list of lists) {
    if (list === undefined) continue;
    for (const row of list.rows) openIds.add(row.id);
    unseen += Math.max(0, (list.meta.total ?? list.rows.length) - list.rows.length);
  }
  const openTotal = openReady ? openIds.size + unseen : null;

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-end justify-between gap-2">
        <div className="space-y-1">
          <h1 className="text-2xl font-bold">
            سلام{user?.name != null ? `، ${user.name}` : ""}
          </h1>
          <p className="text-ink-muted text-sm">کارهایی که منتظر شما هستند.</p>
        </div>
      </header>

      {seeOrders ? (
        <>
          <div className="grid gap-4 lg:grid-cols-3">
            {/* کارت قهرمان: جمع کارهای باز، فشرده. */}
            <section className="admin-hero relative flex flex-wrap items-center gap-x-6 gap-y-3 overflow-hidden px-5 py-4 lg:col-span-2">
              <div>
                <p className="text-xs text-[#10242b]/85">کار باز روی میز</p>
                {openTotal === null ? (
                  <span className="mt-1 block h-10 w-20 rounded-xl bg-white/20" aria-hidden />
                ) : (
                  <p className="text-4xl leading-tight font-bold" data-numeric>
                    {toPersianDigits(openTotal)}
                  </p>
                )}
              </div>

              <dl className="flex flex-1 flex-wrap gap-5">
                <HeroStat
                  label="منتظر پرداخت"
                  value={awaiting.isLoading ? null : (awaiting.data?.meta.total ?? 0)}
                />
                <HeroStat
                  label="معوق"
                  value={overdue.isLoading ? null : (overdue.data?.meta.total ?? 0)}
                />
                <HeroStat
                  label="چک نقد نشده"
                  value={cheques.isLoading ? null : (cheques.data?.meta.total ?? 0)}
                />
              </dl>

              <Link
                href="/admin/orders"
                className="inline-flex items-center gap-2 rounded-2xl bg-white/40 px-3.5 py-2 text-sm font-medium text-[#10242b] backdrop-blur transition hover:bg-white/60"
              >
                رفتن به سفارش‌ها
                <IconArrowLeft className="size-4" />
              </Link>
            </section>

            {/* کارت هلویی: تنها عددی که تصمیم آدم می‌خواهد. */}
            <section className="admin-peach flex items-center gap-4 px-5 py-4">
              <div className="min-w-0 flex-1">
                <p className="text-xs opacity-80">پرداخت منتظر بررسی</p>
                {!seePayments ? (
                  <p className="text-4xl font-bold opacity-50">—</p>
                ) : pendingPayments.isLoading ? (
                  <span className="mt-1 block h-10 w-16 rounded-xl bg-black/10" aria-hidden />
                ) : (
                  <p className="text-4xl leading-tight font-bold" data-numeric>
                    {toPersianDigits(pendingPayments.data?.meta.total ?? 0)}
                  </p>
                )}
              </div>

              {seePayments && (
                <Link
                  href="/admin/payments?status=pending"
                  className="inline-flex items-center gap-2 rounded-2xl bg-white/70 px-3.5 py-2 text-sm font-medium transition hover:bg-white"
                >
                  بررسی فیش‌ها
                  <IconArrowLeft className="size-4" />
                </Link>
              )}
            </section>
          </div>

          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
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
        </>
      ) : (
        <Alert tone="info">
          شما به سفارش‌ها دسترسی ندارید، پس خلاصه کارها نشان داده نمی‌شود.
        </Alert>
      )}

      <DashboardCharts />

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
            <div className="plain-surface overflow-x-auto rounded-3xl">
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
      <section className="admin-card p-5">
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

/** یک عدد کوچک داخل کارت قهرمان. */
function HeroStat({ label, value }: { label: string; value: number | null }) {
  return (
    <div>
      <dt className="text-xs text-[#10242b]/80">{label}</dt>
      {value === null ? (
        <dd className="mt-1 h-5 w-8 rounded bg-white/20" aria-hidden />
      ) : (
        <dd className="text-lg font-bold" data-numeric>
          {toPersianDigits(value)}
        </dd>
      )}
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
          "grid size-10 place-items-center rounded-2xl",
          urgent
            ? "bg-[color:var(--admin-amber)]/15 text-[color:var(--admin-amber)]"
            : "bg-[color:var(--admin-teal)]/12 text-[color:var(--admin-teal)]",
        )}
      >
        {icon}
      </span>

      <span className="min-w-0 flex-1">
        <span className="text-ink-muted block text-xs">{label}</span>

        {disabled ? (
          // بدون دسترسی، اسکلتِ همیشه‌درحال‌چرخش می‌گفت «دارد می‌آید» —
          // در حالی که هیچ‌وقت نمی‌آید.
          <span className="text-ink-muted block text-2xl leading-8 font-bold">
            —
          </span>
        ) : value === null ? (
          <span className="skeleton mt-1 block h-7 w-10 rounded" aria-hidden />
        ) : (
          <span
            className={cn(
              "block text-2xl leading-8 font-bold",
              urgent && "text-[color:var(--admin-amber)]",
            )}
            data-numeric
          >
            {toPersianDigits(value)}
          </span>
        )}
      </span>
    </>
  );

  if (disabled) {
    return (
      <div className="admin-card flex items-center gap-3 p-4 opacity-55">
        {body}
      </div>
    );
  }

  return (
    <Link
      href={href}
      className="admin-card hover-lift flex items-center gap-3 p-4 transition"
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
        className="admin-card hover-lift flex h-full gap-3 p-4 transition"
      >
        <span className="grid size-10 shrink-0 place-items-center rounded-2xl bg-[color:var(--admin-teal)]/12 text-[color:var(--admin-teal)]">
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
