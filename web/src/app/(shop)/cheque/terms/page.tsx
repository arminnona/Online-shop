"use client";

import Link from "next/link";
import { useState } from "react";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { IconArrowLeft, IconCheck, IconInfo, IconWallet } from "@/components/shop/icons";
import { PriceListTable } from "@/components/shop/price-list-table";
import { Alert } from "@/components/ui/alert";
import { MoneyInput } from "@/components/ui/money-input";
import { errorMessage } from "@/lib/api/errors";
import { useChequeTerms, type ChequeLevel, type ChequeTerms } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * شرایط خرید اعتباری.
 *
 * **این صفحه برای کسی است که هنوز نمی‌تواند چکی بخرد.** سقف چک از پله‌ای
 * می‌آید که مشتری رویش ایستاده، و آن پله از امتیاز خرید. تا پیش از این،
 * هیچ‌جای فروشگاه این زنجیره را توضیح نمی‌داد — مشتری فقط می‌دید «برای
 * شما فعال نیست» و راهی برای فعال کردنش نمی‌شناخت.
 *
 * **همه‌چیز از سرور می‌آید و هیچ عددی اینجا ثابت نیست.** پله‌ها، سقف‌ها و
 * نرخ امتیاز از تنظیمات‌اند و ادمین عوضشان می‌کند؛ نوشتنشان در این فایل
 * یعنی روزی که عوض شدند، صفحه دروغ بگوید.
 *
 * برای مهمان هم باز می‌شود و پله‌ها را نشان می‌دهد — فقط بخش «شما کجای
 * این پله‌ها هستید» جایش را به دعوت ورود می‌دهد.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۳ و ۵
 */
export default function ChequeTermsPage() {
  const terms = useChequeTerms();

  return (
    <div className="space-y-6">
      <Breadcrumbs
        trail={[
          { label: "خانه", href: "/" },
          { label: "خرید اعتباری", href: "/cheque" },
          { label: "شرایط خرید اعتباری" },
        ]}
      />

      <section className="brand-wash space-y-2 rounded-3xl px-6 py-6 [--wash-ring:88px] sm:px-8">
        <span className="pill bg-white/15">
          <IconWallet className="size-3.5" />
          خرید اعتباری
        </span>
        <h1 className="text-xl font-bold sm:text-2xl">شرایط خرید اعتباری</h1>
        <p className="max-w-2xl text-sm leading-7 text-white/85">
          هر خرید امتیاز می‌آورد، امتیاز شما را روی پله‌ها بالا می‌برد، و هر پله سقف چک
          بالاتری دارد. این صفحه نشان می‌دهد پله‌ها کجا هستند و تا پلهٔ بعد چقدر مانده.
        </p>
      </section>

      {terms.isError && <Alert tone="error">{errorMessage(terms.error)}</Alert>}

      {terms.isLoading ? (
        <Skeleton />
      ) : terms.data === undefined ? null : (
        <TermsBody terms={terms.data} />
      )}

      {/* قیمت کالاهای چکی به‌صورت ماهانه؛ جدول کامل در «لیست کالا» است. */}
      <section className="space-y-3">
        <div className="flex flex-wrap items-end justify-between gap-2">
          <div>
            <h2 className="text-lg font-bold">لیست قیمت کالاهای خرید اعتباری</h2>
            <p className="text-ink-muted text-sm">
              قیمت نقد و قیمت چکی یک‌ماهه، دوماهه، سه‌ماهه و بیشتر.
            </p>
          </div>
          <Link
            href="/price-list"
            className="text-brand-fg inline-flex items-center gap-1.5 text-sm font-bold transition hover:gap-2.5"
          >
            لیست کامل کالاها
            <IconArrowLeft className="size-3.5" />
          </Link>
        </div>

        <PriceListTable onlyCheque compact perPage={20} />
      </section>
    </div>
  );
}

function TermsBody({ terms }: { terms: ChequeTerms }) {
  const levels = terms.levels;
  const me = terms.me;

  // پله‌های بدون سقف چک، پلهٔ خرید اعتباری نیستند؛ نردبان را از آنجا شروع
  // می‌کنیم که عدد معنا پیدا می‌کند.
  const ladder = levels.filter((one) => one.cheque_limit_rial > 0);
  const ceiling = Math.max(...ladder.map((one) => one.cheque_limit_rial), 1);

  return (
    <div className="space-y-6">
      {me === null ? <GuestNote /> : <MyStanding me={me} />}

      {ladder.length === 0 ? (
        <Alert tone="info" title="هنوز پله‌ای برای خرید اعتباری تعریف نشده">
          <p className="leading-7">
            برای اطلاع از شرایط خرید اعتباری با پشتیبانی تماس بگیرید.
          </p>
        </Alert>
      ) : (
        <Ladder
          ladder={ladder}
          ceiling={ceiling}
          currentPoints={me?.points ?? null}
          rate={terms.points_per_million_rial}
        />
      )}

      <Calculator
        levels={levels}
        rate={terms.points_per_million_rial}
        startingPoints={me?.points ?? 0}
        signedIn={me !== null}
      />

      <Rules />
    </div>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   جای خود مشتری
   ══════════════════════════════════════════════════════════════════════ */

/**
 * وضعیت فعلی مشتری.
 *
 * سه عدد کنار هم: سقف، مصرف‌شده، باقی‌مانده. **باقی‌مانده بزرگ‌تر نوشته
 * می‌شود** چون تنها عددی است که روی خرید بعدی اثر می‌گذارد؛ دو تای دیگر
 * توضیح آن‌اند.
 */
function MyStanding({ me }: { me: NonNullable<ChequeTerms["me"]> }) {
  const used =
    me.cheque_limit_rial === 0 ? 0 : me.cheque_used_rial / me.cheque_limit_rial;

  return (
    <section className="glass-card space-y-5 rounded-4xl p-6 sm:p-7">
      <div className="flex flex-wrap items-center gap-3">
        <h2 className="flex-1 text-lg font-bold">وضعیت حساب شما</h2>
        <span
          className={cn(
            "pill font-medium",
            me.eligible
              ? "bg-emerald-500/12 text-emerald-700 dark:text-emerald-400"
              : "bg-amber-500/12 text-amber-700 dark:text-amber-400",
          )}
        >
          {me.eligible ? (
            <>
              <IconCheck className="size-3.5" />
              خرید اعتباری فعال است
            </>
          ) : (
            <>
              <IconInfo className="size-3.5" />
              {me.reason_label ?? "خرید اعتباری فعال نیست"}
            </>
          )}
        </span>
      </div>

      <dl className="grid gap-4 sm:grid-cols-3">
        <Stat label="سقف چک شما" rial={me.cheque_limit_rial} />
        <Stat label="در جریان" rial={me.cheque_used_rial} />
        <Stat label="قابل استفاده" rial={me.cheque_available_rial} strong />
      </dl>

      {me.cheque_limit_rial > 0 && (
        <div className="space-y-1.5">
          <div className="bg-page-tint h-2.5 overflow-hidden rounded-full">
            <div
              className="bg-brand h-full rounded-full transition-[width] duration-500"
              style={{ width: `${Math.min(100, Math.round(used * 100))}%` }}
            />
          </div>
          <p className="text-ink-muted text-xs">
            {toPersianDigits(Math.min(100, Math.round(used * 100)))}٪ از سقف شما در جریان
            است.
          </p>
        </div>
      )}

      <div className="border-line space-y-2 border-t pt-4 text-sm leading-7">
        <p>
          پلهٔ فعلی: <b>{me.level.name}</b> — امتیاز شما{" "}
          <b data-numeric>{toPersianDigits(me.points)}</b>
        </p>

        {me.next_level !== null && (
          <p className="text-ink-muted">
            تا پلهٔ <b className="text-ink">{me.next_level.name}</b> (سقف{" "}
            <Money rial={me.next_level.cheque_limit_rial} />){" "}
            {me.next_level.purchase_to_go_rial === null ? (
              <>{toPersianDigits(me.next_level.points_to_go)} امتیاز مانده.</>
            ) : (
              <>
                حدود{" "}
                <b className="text-ink">
                  <Money rial={me.next_level.purchase_to_go_rial} />
                </b>{" "}
                خرید دیگر مانده.
              </>
            )}
          </p>
        )}

        {me.has_override && (
          <p className="text-ink-muted">
            سقف شما به‌صورت دستی تنظیم شده است، پس ممکن است با پلهٔ بالا نخواند.
          </p>
        )}

        {!me.group_allows_cheque && (
          <p className="text-ink-muted">
            خرید اعتباری برای گروه مشتری شما فعال نیست. برای بررسی، با پشتیبانی تماس
            بگیرید.
          </p>
        )}
      </div>
    </section>
  );
}

function Stat({
  label,
  rial,
  strong = false,
}: {
  label: string;
  rial: number;
  strong?: boolean;
}) {
  return (
    <div className="bg-page-tint rounded-2xl px-4 py-3.5">
      <dt className="text-ink-muted text-xs">{label}</dt>
      <dd
        className={cn(
          "mt-1 text-end font-bold",
          strong ? "text-brand-fg text-xl" : "text-base",
        )}
        data-numeric
      >
        <Money rial={rial} />
      </dd>
    </div>
  );
}

function GuestNote() {
  return (
    <Alert tone="info" title="برای دیدن وضعیت خودتان وارد شوید">
      <p className="leading-7">
        پله‌ها و سقف‌ها برای همه یکسان‌اند و همین پایین نوشته شده‌اند. اینکه شما روی کدام
        پله هستید و تا پلهٔ بعد چقدر مانده، فقط پس از ورود دیده می‌شود.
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

/* ══════════════════════════════════════════════════════════════════════
   نردبان پله‌ها
   ══════════════════════════════════════════════════════════════════════ */

/**
 * نردبان: سقف چک هر پله، به‌صورت میله.
 *
 * **میلهٔ افقی و نه ستونی**: نام پله‌ها فارسی و بلند است و روی محور
 * افقی یا می‌چرخید یا بریده می‌شد.
 *
 * **یک رنگ برای همهٔ میله‌ها.** اینجا یک سری داده بیشتر نیست و رنگِ
 * متفاوت برای هر پله، معنایی اضافه نمی‌کرد جز شلوغی. پلهٔ خودِ مشتری با
 * حلقه و برچسب مشخص می‌شود و نه با رنگ — چون رنگ‌تنها، برای کسی که رنگ
 * را متفاوت می‌بیند هیچ نمی‌گوید.
 *
 * هر میله **برچسب مستقیم** دارد: پنج پله آن‌قدر کم است که عدد روی هر
 * کدام شلوغ نشود، و این یعنی صفحه بدون تعامل هم کامل خوانده می‌شود.
 */
function Ladder({
  ladder,
  ceiling,
  currentPoints,
  rate,
}: {
  ladder: ChequeLevel[];
  ceiling: number;
  currentPoints: number | null;
  rate: number;
}) {
  return (
    <section className="glass-card space-y-5 rounded-4xl p-6 sm:p-7">
      <div className="space-y-1">
        <h2 className="text-lg font-bold">پله‌های خرید اعتباری</h2>
        <p className="text-ink-muted text-sm leading-7">
          هر پله با مجموع خرید شما باز می‌شود. مبلغ‌های زیر، مجموع خرید لازم برای رسیدن به
          آن پله است — نه خرید یک‌باره.
        </p>
      </div>

      <ol className="space-y-3">
        {ladder.map((level) => {
          const reached = currentPoints !== null && currentPoints >= level.min_points;
          const share = Math.max(
            6,
            Math.round((level.cheque_limit_rial / ceiling) * 100),
          );

          return (
            <li
              key={level.id}
              className={cn(
                "rounded-2xl px-4 py-3.5 transition",
                reached ? "bg-brand-tint ring-brand-line ring-1" : "bg-page-tint",
              )}
            >
              <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <h3 className="font-bold">{level.name}</h3>

                {reached && (
                  <span className="pill bg-brand text-[10px] font-medium text-white">
                    <IconCheck className="size-3" />
                    باز شده
                  </span>
                )}

                <span className="text-ink-muted me-auto text-xs">
                  {level.purchase_rial === null ? (
                    <>{toPersianDigits(level.min_points)} امتیاز</>
                  ) : (
                    <>
                      با مجموع خرید{" "}
                      <b className="text-ink" data-numeric>
                        <Money rial={level.purchase_rial} />
                      </b>
                    </>
                  )}
                </span>

                <span className="text-brand-fg text-sm font-bold" data-numeric>
                  سقف <Money rial={level.cheque_limit_rial} />
                </span>
              </div>

              {/*
                میله فقط نسبت سقف‌ها را نشان می‌دهد؛ عددش بالا نوشته شده.
                ارتفاعش کم است چون کار اصلی را عدد می‌کند و نه شکل.
              */}
              <div
                aria-hidden
                className="bg-surface mt-2.5 h-2 overflow-hidden rounded-full"
              >
                <div
                  className={cn(
                    "h-full rounded-full transition-[width] duration-700",
                    reached ? "bg-brand" : "bg-brand/35",
                  )}
                  style={{ width: `${share}%` }}
                />
              </div>
            </li>
          );
        })}
      </ol>

      <p className="text-ink-muted text-xs leading-6">
        نرخ امتیاز: هر یک میلیون ریال خرید ={" "}
        <b className="text-ink">{toPersianDigits(rate)}</b> امتیاز.
      </p>
    </section>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   ماشین‌حساب
   ══════════════════════════════════════════════════════════════════════ */

/**
 * «اگر این‌قدر خرید کنم، چه سقفی باز می‌شود؟»
 *
 * **امتیاز فعلی مشتری به عدد ورودی اضافه می‌شود** و نه اینکه از صفر
 * حساب شود: مشتری‌ای که نیمه‌راه است، پاسخ درست را می‌خواهد نه پاسخ یک
 * مشتری تازه.
 *
 * محاسبه **در مرورگر** انجام می‌شود و درخواست تازه‌ای نمی‌زند: فرمول
 * همان ضرب و تقسیم ساده است و رفت‌وبرگشت شبکه برای هر تایپ، ماشین‌حساب
 * را کند و بی‌جان می‌کرد. نرخ و پله‌ها هر دو از همان پاسخ سرور آمده‌اند،
 * پس عددی اینجا از خودمان درنیامده.
 */
function Calculator({
  levels,
  rate,
  startingPoints,
  signedIn,
}: {
  levels: ChequeLevel[];
  rate: number;
  startingPoints: number;
  signedIn: boolean;
}) {
  const [amountRial, setAmountRial] = useState<number | null>(null);

  const spend = amountRial ?? 0;
  const gained = rate <= 0 ? 0 : Math.floor((spend * rate) / 1_000_000);
  const total = startingPoints + gained;

  // بالاترین پله‌ای که این امتیاز به آن می‌رسد.
  const reached = levels.reduce<ChequeLevel | null>(
    (best, one) =>
      total >= one.min_points && (best === null || one.min_points >= best.min_points)
        ? one
        : best,
    null,
  );

  const next = levels
    .filter((one) => one.min_points > total)
    .sort((a, b) => a.min_points - b.min_points)[0];

  const missingRial =
    next === undefined || rate <= 0
      ? null
      : Math.ceil(((next.min_points - total) * 1_000_000) / rate);

  return (
    <section className="glass-card space-y-5 rounded-4xl p-6 sm:p-7">
      <div className="space-y-1">
        <h2 className="text-lg font-bold">محاسبه کنید</h2>
        <p className="text-ink-muted text-sm leading-7">
          مبلغ خریدی را که در نظر دارید بنویسید تا ببینید چه سقفی برایتان باز می‌شود.
          {signedIn && " امتیاز فعلی شما در محاسبه لحاظ شده است."}
        </p>
      </div>

      {/*
        دو ستون که **هم‌ارتفاع** می‌مانند: هر دو یک سطر عنوان دارند و
        جعبهٔ نتیجه بقیهٔ ارتفاع ستون را می‌گیرد، پس وقتی نتیجه یک خط است
        دقیقاً هم‌قد ورودی می‌شود و وقتی چند خط شد، هر دو ستون با هم بلند
        می‌شوند.
      */}
      <div className="grid gap-4 sm:grid-cols-[18rem_1fr]">
        <label className="space-y-1.5">
          <span className="block text-sm font-medium">مبلغ خرید</span>
          <MoneyInput valueRial={amountRial} onChangeRial={setAmountRial} />
        </label>

        <div className="flex flex-col gap-1.5">
          <span className="text-ink-muted block text-sm font-medium">نتیجه</span>

          {/* `flex-1` به‌جای ارتفاع ثابت: قدِ جعبه از همان ستون می‌آید و
              عددی دستی اینجا نوشته نمی‌شود که با عوض شدن اندازهٔ فونت
              غلط از آب دربیاید. */}
          <div className="bg-page-tint flex min-h-10 flex-1 flex-col justify-center gap-2.5 rounded-2xl px-4 py-3 text-sm leading-7">
            {rate <= 0 ? (
              <p className="text-ink-muted">امتیازدهی خرید در حال حاضر غیرفعال است.</p>
            ) : spend <= 0 ? (
              <p className="text-ink-muted">مبلغی بنویسید تا نتیجه را ببینید.</p>
            ) : (
              <>
                <p>
                  این خرید <b data-numeric>{toPersianDigits(gained)}</b> امتیاز می‌دهد
                  {startingPoints > 0 && (
                    <>
                      {" "}
                      و مجموع امتیاز شما به <b data-numeric>
                        {toPersianDigits(total)}
                      </b>{" "}
                      می‌رسد
                    </>
                  )}
                  .
                </p>

                {reached === null || reached.cheque_limit_rial === 0 ? (
                  <p className="text-ink-muted">
                    این مبلغ هنوز به پلهٔ خرید اعتباری نمی‌رسد.
                  </p>
                ) : (
                  <p>
                    پلهٔ <b>{reached.name}</b> — سقف چک{" "}
                    <b className="text-brand-fg" data-numeric>
                      <Money rial={reached.cheque_limit_rial} />
                    </b>
                  </p>
                )}

                {next !== undefined && missingRial !== null && (
                  <p className="text-ink-muted">
                    با{" "}
                    <b className="text-ink">
                      <Money rial={missingRial} />
                    </b>{" "}
                    خرید بیشتر، پلهٔ <b className="text-ink">{next.name}</b> با سقف{" "}
                    <b className="text-ink">
                      <Money rial={next.cheque_limit_rial} />
                    </b>{" "}
                    باز می‌شود.
                  </p>
                )}
              </>
            )}
          </div>
        </div>
      </div>
    </section>
  );
}

/* ══════════════════════════════════════════════════════════════════════
   قاعده‌ها
   ══════════════════════════════════════════════════════════════════════ */

/**
 * قاعده‌هایی که عدد نیستند.
 *
 * اینجا عمداً هیچ مبلغی نوشته نشده: هر عددی که در متن ثابت بنویسیم،
 * روزی که ادمین تنظیمات را عوض کند دروغ می‌شود. عددها بالا هستند و از
 * سرور می‌آیند؛ اینجا فقط قاعده‌ها.
 */
function Rules() {
  const rules = [
    {
      title: "امتیاز از خرید تسویه‌شده می‌آید",
      body: "سفارشی که هنوز پرداخت نشده یا مرجوع شده، امتیاز نمی‌دهد. مرجوعی، امتیاز همان خرید را پس می‌گیرد.",
    },
    {
      title: "سقف چک، مجموع چک‌های در جریان شماست",
      body: "با تسویه شدن هر چک، همان مبلغ دوباره از سقف آزاد می‌شود.",
    },
    {
      title: "چک برگشتی، خرید اعتباری را می‌بندد",
      body: "تا تسویه نشدنِ چک برگشتی، امکان خرید اعتباری و دیدن قیمت‌های چکی غیرفعال می‌ماند.",
    },
    {
      title: "گروه مشتری هم باید اجازه بدهد",
      body: "حتی با امتیاز کافی، اگر گروه مشتری شما خرید اعتباری نداشته باشد این امکان فعال نمی‌شود. برای بررسی با پشتیبانی تماس بگیرید.",
    },
  ];

  return (
    <section className="glass-card rounded-4xl p-6 sm:p-7">
      <h2 className="mb-4 text-lg font-bold">نکته‌های مهم</h2>

      <ul className="grid gap-x-8 gap-y-5 sm:grid-cols-2">
        {rules.map((rule) => (
          <li key={rule.title} className="flex gap-3">
            <span className="bg-brand-tint-2 text-brand-fg mt-0.5 grid size-8 shrink-0 place-items-center rounded-xl">
              <IconCheck className="size-4" />
            </span>
            <span>
              <b className="block text-sm leading-6">{rule.title}</b>
              <span className="text-ink-muted block text-sm leading-7">{rule.body}</span>
            </span>
          </li>
        ))}
      </ul>
    </section>
  );
}

function Skeleton() {
  return (
    <div aria-hidden className="space-y-4">
      <div className="skeleton h-40 rounded-4xl" />
      <div className="skeleton h-72 rounded-4xl" />
      <div className="skeleton h-44 rounded-4xl" />
    </div>
  );
}
