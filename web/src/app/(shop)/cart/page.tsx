"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";

import {
  IconArrowLeft,
  IconBasket,
  IconShield,
  IconTrash,
  IconTruck,
  IconWallet,
} from "@/components/shop/icons";
import { ChequeTrack } from "@/components/shop/cheque/cheque-track";
import { RollingNumber } from "@/components/shop/cheque/rolling-number";
import { Price } from "@/components/shop/price";
import { Steps } from "@/components/shop/steps";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  useCart,
  useClearCart,
  useRemoveCartLine,
  useUpdateCartLine,
  type CartLine,
  type CartTotals,
  type ChequeQuote,
  type PaymentType,
} from "@/lib/api/cart";
import { errorMessage } from "@/lib/api/errors";
import { itemHref } from "@/lib/api/shop";
import { useAuth } from "@/lib/auth";
import {
  chequeLineRial,
  chosenTotals,
  dueLabel,
  durationLabel,
  type ChosenLine,
} from "@/lib/cheque-math";
import { cn } from "@/lib/cn";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";

/** مدت چکی که مشتری روی نوار کشیده و هنوز ذخیره نشده، به تفکیک ردیف. */
type Drafts = Record<number, number>;

/**
 * سبد خرید.
 *
 * **هر ردیف نقدی یا چکیِ خودش است.** کالا با همان حالتی که در صفحهٔ کالا
 * انتخاب شده می‌آید؛ اینجا با کلید نقدی/چکی عوض می‌شود و ردیف چکی زیر
 * خودش یک نوار خطی دارد که مدتش را جابه‌جا می‌کند. رأس چک‌ها از مدت همهٔ
 * ردیف‌های چکی درمی‌آید (میانگین وزنی بر اساس مبلغ) و صفحهٔ پرداخت همان را
 * می‌گیرد.
 *
 * کشیدن نوار عددها را همین‌جا زنده حساب می‌کند (`chosenTotals`، همان فرمول
 * سرور) و فقط بعد از ایستادن دست، مدت ذخیره می‌شود.
 *
 * **ردیف مشکل‌دار می‌ماند و از جمع بیرون می‌رود.** حذف خودکارش بدترین
 * کار است: مشتری نمی‌فهمد چه چیزی و چرا رفت. دلیل هر ردیف را سرور
 * می‌نویسد و همان‌جا کنار ردیف نشان داده می‌شود.
 *
 * @see docs/CHEQUE_PLAN.md
 * @see docs/SPEC.md بخش ۱۲ و ۱۳
 */
export default function CartPage() {
  const cart = useCart();
  const clear = useClearCart();
  const { user } = useAuth();
  const [drafts, setDrafts] = useState<Drafts>({});

  if (cart.isLoading) {
    return <CartSkeleton />;
  }

  const lines = cart.data?.lines ?? [];
  const totals = cart.data?.totals;
  const cheque = cart.data?.cheque ?? null;

  if (lines.length === 0) {
    return <EmptyCart />;
  }

  // ردیف چکی وقتی قابل انتخاب است که کالا طرح دارد و این مشتری (یا مهمان) مانعی ندارد.
  const chequeOpen = cheque?.eligible !== false;

  const setDraft = (lineId: number, day: number | null) =>
    setDrafts((old) => {
      const next = { ...old };
      if (day === null) delete next[lineId];
      else next[lineId] = day;
      return next;
    });

  return (
    <div className="space-y-6">
      <Steps current={1} />

      <header className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-bold">
          سبد خرید
          <span className="text-ink-muted ms-2 text-sm font-normal" data-numeric>
            {toPersianDigits(lines.length)} قلم
          </span>
        </h1>

        <Button
          variant="ghost"
          size="sm"
          loading={clear.isPending}
          onClick={() => clear.mutate()}
        >
          خالی کردن سبد
        </Button>
      </header>

      {cart.isError && <Alert tone="error">{errorMessage(cart.error)}</Alert>}

      {totals?.has_problem === true && (
        <Alert tone="warning">
          ردیف‌های مشخص‌شده قابل خرید نیستند و در جمع حساب نشده‌اند. تعدادشان را عوض کنید
          یا حذفشان کنید.
        </Alert>
      )}

      <div className="grid gap-6 lg:grid-cols-[1fr_22rem] lg:items-start">
        <div className="glass-card overflow-hidden rounded-3xl">
          <ul className="divide-line divide-y">
            {lines.map((line) => (
              <Row
                key={line.id}
                line={line}
                chequeOpen={chequeOpen}
                draft={drafts[line.id] ?? null}
                onDraft={(day) => setDraft(line.id, day)}
                onError={() => void cart.refetch()}
              />
            ))}
          </ul>
        </div>

        {totals !== undefined && (
          <Summary
            totals={totals}
            cheque={cheque}
            lines={lines}
            drafts={drafts}
            signedIn={user !== null}
          />
        )}
      </div>
    </div>
  );
}

/**
 * سبد خالی.
 *
 * یک جمله و یک لینک کافی نیست: مشتری که اینجا رسیده، یا سبدش را تازه
 * خالی کرده یا اشتباهی آمده. هر دو حالت یک راه خروج روشن می‌خواهند.
 */
function EmptyCart() {
  return (
    <div className="space-y-6">
      <Steps current={1} />

      <div className="glass-card flex flex-col items-center gap-4 rounded-4xl px-6 py-14 text-center">
        <span className="bg-page-tint text-ink-muted/60 grid size-20 place-items-center rounded-full">
          <IconBasket className="size-9" />
        </span>

        <div className="space-y-1">
          <h1 className="text-xl font-bold">سبد خرید شما خالی است</h1>
          <p className="text-ink-muted text-sm">
            از دسته‌ها شروع کنید یا نام کالا را در بالای صفحه جستجو کنید.
          </p>
        </div>

        <Link
          href="/categories"
          className="btn-brand inline-flex items-center gap-2 rounded-2xl px-5 py-2.5 text-sm font-bold hover:gap-3"
        >
          دیدن دسته‌ها
          <IconArrowLeft className="size-4" />
        </Link>
      </div>
    </div>
  );
}

function CartSkeleton() {
  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_22rem]" aria-hidden>
      <div className="space-y-3">
        {Array.from({ length: 3 }, (_, index) => (
          <div key={index} className="skeleton h-28 rounded-3xl" />
        ))}
      </div>
      <div className="skeleton h-64 rounded-3xl" />
    </div>
  );
}

/** روزی که این ردیف الان نشان می‌دهد: کشیده‌شده، وگرنه ذخیره‌شده. */
function shownDay(line: CartLine, draft: number | null): number | null {
  return line.priced_as === "cheque" ? (draft ?? line.cheque_days) : null;
}

/** مبلغ ردیف در روز نشان‌داده‌شده (ردیف نقدی همان عدد سرور). */
function shownGross(line: CartLine, draft: number | null): number {
  const day = shownDay(line, draft);
  if (day === null || line.cheque_plan === null || draft === null) return line.gross_rial;

  return chequeLineRial(
    {
      days: day,
      cashUnitRial: line.cheque_plan.cash_unit_rial,
      points: line.cheque_plan.points,
      baseQty: line.base_qty,
    },
    1,
  );
}

function Row({
  line,
  chequeOpen,
  draft,
  onDraft,
  onError,
}: {
  line: CartLine;
  chequeOpen: boolean;
  draft: number | null;
  onDraft: (day: number | null) => void;
  onError: () => void;
}) {
  const update = useUpdateCartLine();
  const remove = useRemoveCartLine();

  const busy = update.isPending || remove.isPending;

  // تعداد تایپ‌شده با خروج از فیلد یا Enter ثبت می‌شود، نه با هر کلید.
  const [typed, setTyped] = useState<string | null>(null);
  const setQty = (qty: number) => update.mutate({ lineId: line.id, qty }, { onError });
  const commit = () => {
    if (typed === null) return;
    const value = Math.floor(Number(toEnglishDigits(typed)));
    setTyped(null);
    if (Number.isFinite(value) && value >= 1 && value !== line.qty) setQty(value);
  };
  const error = update.error ?? remove.error;

  const plan = line.cheque_plan;
  const isCheque = line.priced_as === "cheque";
  const canSwitch = plan !== null && chequeOpen && line.problem === null;
  const day = shownDay(line, draft);
  const gross = shownGross(line, draft);

  /*
   | مدت کشیده‌شده کمی بعد از ایستادن دست ذخیره می‌شود، نه با هر جابه‌جایی.
   | پیش‌نویس تا رسیدن پاسخ می‌ماند تا عدد به عقب نپرد.
   */
  const saved = useRef(line.cheque_days);
  useEffect(() => {
    saved.current = line.cheque_days;
    if (draft !== null && draft === line.cheque_days) onDraft(null);
  }, [line.cheque_days, draft, onDraft]);

  useEffect(() => {
    if (draft === null || draft === saved.current) return;
    const timer = window.setTimeout(() => {
      update.mutate(
        { lineId: line.id, chequeDays: draft },
        {
          onError: () => {
            onDraft(null);
            onError();
          },
        },
      );
    }, 450);
    return () => window.clearTimeout(timer);
    // `update` هر بار شیء تازه است؛ فقط با عوض شدن مدت دوباره زمان می‌گیرد.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [draft, line.id]);

  const switchTo = (type: PaymentType) => {
    if (type === line.payment_type && type === line.priced_as) return;
    onDraft(null);
    update.mutate(
      {
        lineId: line.id,
        paymentType: type,
        // چکیِ تازه از بیشترین مهلت کالا شروع می‌کند؛ مشتری روی نوار کمش می‌کند.
        chequeDays:
          type === "cheque" ? (line.cheque_days ?? plan?.max_days ?? null) : null,
      },
      { onError },
    );
  };

  return (
    <li className={cn("space-y-3 p-4", line.problem !== null && "bg-amber-500/5")}>
      <div className="flex flex-wrap items-start gap-3">
        <div className="min-w-0 flex-1 space-y-1">
          <Link
            href={itemHref({ type: line.item_type, slug: line.slug })}
            className="hover:text-brand-fg block text-sm font-medium transition"
            data-clamp="2"
          >
            {line.name}
          </Link>
          {line.price_source_label !== "" && !isCheque && (
            <span className="pill bg-page-tint text-ink-muted">
              {line.price_source_label}
            </span>
          )}
        </div>

        {!isCheque && (
          <Price
            rial={line.unit_price_rial}
            compareAtRial={line.compare_at_rial}
            size="sm"
          />
        )}
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <span className="border-line bg-surface/60 flex h-10 items-center rounded-2xl border">
          {/* تعداد ۱ که برسد، «−» تبدیل به سطل قرمز می‌شود و ردیف را حذف می‌کند. */}
          {line.qty <= 1 ? (
            <button
              type="button"
              className="h-full rounded-s-2xl px-3 text-rose-600 hover:bg-rose-500/10 disabled:opacity-40 dark:text-rose-400"
              aria-label="حذف از سبد"
              disabled={busy}
              onClick={() => remove.mutate(line.id, { onError })}
            >
              <IconTrash className="size-4.5" />
            </button>
          ) : (
            <button
              type="button"
              className="hover:bg-page-tint h-full rounded-s-2xl px-3 disabled:opacity-40"
              aria-label="کمتر"
              disabled={busy}
              onClick={() => setQty(line.qty - 1)}
            >
              −
            </button>
          )}

          <input
            inputMode="numeric"
            aria-label="تعداد"
            dir="ltr"
            data-numeric
            disabled={busy}
            className="w-14 bg-transparent text-center text-sm font-medium outline-none"
            value={typed ?? String(line.qty)}
            onChange={(event) => setTyped(event.target.value)}
            onBlur={commit}
            onKeyDown={(event) => {
              if (event.key === "Enter") {
                event.preventDefault();
                commit();
              }
            }}
          />

          <button
            type="button"
            className="hover:bg-page-tint h-full rounded-e-2xl px-3 disabled:opacity-40"
            aria-label="بیشتر"
            disabled={busy}
            onClick={() => setQty(line.qty + 1)}
          >
            +
          </button>
        </span>

        {line.unit_name !== null && (
          <span className="text-ink-muted text-xs">
            {line.unit_name}
            {line.factor > 1 && ` — ${toPersianDigits(line.base_qty)} عدد`}
          </span>
        )}

        {canSwitch && (
          <PaymentToggle value={isCheque ? "cheque" : "cash"} onChange={switchTo} />
        )}

        {!isCheque && (
          <span className="ms-auto text-sm font-bold" data-numeric>
            <Money rial={line.gross_rial} />
          </span>
        )}
      </div>

      {/* ردیف چکی: نوار خطی مدت، و جلوش فقط قیمت و تاریخ تسویه. */}
      {isCheque && plan !== null && day !== null && (
        <div className="cheque-panel ring-brand-line/50 flex items-center gap-3 rounded-2xl px-3 py-2 ring-1">
          <ChequeTrack
            className="min-w-0 flex-1"
            maxDays={plan.max_days}
            step={plan.step}
            value={day}
            onChange={(d) => onDraft(d)}
            disabled={remove.isPending}
          />

          <div className="w-[8.5rem] shrink-0 text-end leading-tight sm:w-40">
            <RollingNumber
              value={Math.round(gross / 10)}
              suffix="تومان"
              className="text-brand-deep text-sm font-black"
            />
            <div key={day} className="cheque-pop text-ink-muted mt-0.5 text-[11px]">
              تسویه <b className="text-ink">{dueLabel(day)}</b>
              <span className="max-sm:hidden"> ({durationLabel(day)})</span>
            </div>
          </div>
        </div>
      )}

      {/* ردیفی که چکی انتخاب شده ولی الان نقدی حساب شد: دلیلش را سرور نوشته. */}
      {line.cheque_notice !== null && (
        <p className="rounded-xl bg-sky-500/10 px-3 py-2 text-xs text-sky-800 dark:text-sky-300">
          {line.cheque_notice}
        </p>
      )}

      {/* دلیل را سرور نوشته؛ فرانت قاعده را تکرار نمی‌کند. */}
      {line.problem !== null && (
        <p className="rounded-xl bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-400">
          {line.problem}
        </p>
      )}

      {error !== null && error !== undefined && (
        <Alert tone="error">{errorMessage(error)}</Alert>
      )}
    </li>
  );
}

/** کلید دوحالتهٔ نقدی/چکیِ یک ردیف. */
function PaymentToggle({
  value,
  onChange,
}: {
  value: PaymentType;
  onChange: (value: PaymentType) => void;
}) {
  return (
    <div
      role="radiogroup"
      aria-label="نوع پرداخت این کالا"
      className="bg-page-tint ring-line/60 relative inline-flex rounded-full p-0.5 text-xs ring-1"
    >
      {/* پس‌زمینهٔ لغزان زیر گزینهٔ انتخاب‌شده */}
      <span
        aria-hidden
        className={cn(
          "bg-brand absolute inset-y-0.5 w-[calc(50%-2px)] rounded-full shadow-sm transition-all duration-300",
          value === "cash" ? "start-0.5" : "start-[calc(50%)]",
        )}
      />
      {(
        [
          ["cash", "نقدی"],
          ["cheque", "چکی"],
        ] as const
      ).map(([option, label]) => (
        <button
          key={option}
          type="button"
          role="radio"
          aria-checked={value === option}
          onClick={() => onChange(option)}
          className={cn(
            "relative z-10 w-14 rounded-full py-1.5 font-semibold transition-colors",
            value === option ? "text-white" : "text-ink-muted hover:text-ink",
          )}
        >
          {label}
        </button>
      ))}
    </div>
  );
}

function Summary({
  totals,
  cheque,
  lines,
  drafts,
  signedIn,
}: {
  totals: CartTotals;
  cheque: ChequeQuote | null;
  lines: CartLine[];
  drafts: Drafts;
  signedIn: boolean;
}) {
  const blocked =
    totals.below_minimum || totals.items_gross_rial === 0 || totals.has_problem;

  // تا وقتی نواری کشیده نشده، عددهای سرور؛ حین کشیدن همان حساب در مرورگر.
  const dragging = Object.keys(drafts).length > 0;
  const live =
    cheque !== null && cheque.has_cheque
      ? dragging
        ? chosenTotals(
            lines
              .filter((line) => line.problem === null)
              .map((line): ChosenLine => {
                const day = shownDay(line, drafts[line.id] ?? null);
                return {
                  grossRial: line.gross_rial,
                  cheque:
                    day === null || line.cheque_plan === null
                      ? null
                      : {
                          days: day,
                          cashUnitRial: line.cheque_plan.cash_unit_rial,
                          points: line.cheque_plan.points,
                          baseQty: line.base_qty,
                        },
                };
              }),
            totals.shipping_rial,
            cheque.available_limit_rial,
          )
        : {
            totalRial: cheque.total_rial,
            fullChequeRial: cheque.full_cheque_rial,
            chequeRial: cheque.cheque_portion_rial,
            cashRial: cheque.cash_portion_rial,
            waivedRial: cheque.interest_waived_rial,
            termDays: cheque.term_days,
          }
      : null;

  return (
    <aside className="space-y-3 lg:sticky lg:top-40">
      <div className="glass-card bg-brand-tint border-brand-line space-y-3 rounded-3xl p-4">
        <h2 className="font-bold">جمع سفارش</h2>

        {live === null ? (
          <dl className="space-y-2 text-sm">
            <Line label="کالاها (بدون مالیات)" rial={totals.items_net_rial} />
            <Line
              label={`مالیات ارزش افزوده (${toPersianDigits(totals.vat_rate_bp / 100)}٪)`}
              rial={totals.vat_rial}
            />
            <Line label="هزینه ارسال" rial={totals.shipping_rial} />

            <div className="border-line flex items-baseline justify-between border-t pt-3">
              <dt className="font-medium">قابل پرداخت</dt>
              <dd className="text-brand-fg text-lg font-bold" data-numeric>
                <Money rial={totals.total_rial} />
              </dd>
            </div>
          </dl>
        ) : (
          <>
            <dl className="space-y-2 text-sm">
              <Line label="هزینه ارسال" rial={totals.shipping_rial} />

              <div className="border-line flex items-baseline justify-between border-t pt-3">
                <dt className="font-medium">جمع سفارش</dt>
                <dd className="text-brand-fg text-lg font-bold">
                  <RollingNumber value={Math.round(live.totalRial / 10)} suffix="تومان" />
                </dd>
              </div>

              <div className="flex items-baseline justify-between">
                <dt className="text-ink-muted">با چک</dt>
                <dd className="font-semibold">
                  <RollingNumber
                    value={Math.round(live.chequeRial / 10)}
                    suffix="تومان"
                  />
                </dd>
              </div>

              {live.cashRial > 0 && (
                <div className="flex items-baseline justify-between">
                  <dt className="text-ink-muted">نقدی</dt>
                  <dd className="font-semibold">
                    <RollingNumber
                      value={Math.round(live.cashRial / 10)}
                      suffix="تومان"
                    />
                  </dd>
                </div>
              )}
            </dl>

            {cheque?.available_limit_rial != null && (
              <ChequeLimitMeter
                usedRial={live.fullChequeRial}
                limitRial={cheque.available_limit_rial}
              />
            )}

            {live.termDays !== null && <TermCard days={live.termDays} />}

            {live.waivedRial > 0 && cheque?.available_limit_rial != null && (
              <p className="rounded-2xl bg-sky-500/10 px-3 py-2 text-xs leading-6 text-sky-800 dark:text-sky-300">
                <Money rial={live.fullChequeRial - cheque.available_limit_rial} /> بیشتر
                از سقف اعتبار چک شماست. این بخش از همهٔ کالاهای چکی به یک نسبت نقدی حساب
                شد و سود چکی‌اش (<Money rial={live.waivedRial} />) کم شد.
              </p>
            )}

            <p className="text-ink-muted text-xs leading-6">
              چک‌ها را در مرحلهٔ بعد ثبت می‌کنید؛ رأس آن‌ها نباید از تاریخ بالا دیرتر شود.
            </p>
          </>
        )}

        {totals.below_minimum && (
          <Alert tone="warning">
            حداقل مبلغ سفارش <Money rial={totals.min_total_rial} /> است.
          </Alert>
        )}

        {signedIn ? (
          blocked ? (
            <Button className="h-12 w-full justify-center rounded-2xl" disabled>
              ادامه و پرداخت
            </Button>
          ) : (
            <Button asChild className="h-12 w-full justify-center rounded-2xl">
              <Link href="/checkout">
                ادامه و پرداخت
                <IconArrowLeft className="size-4" />
              </Link>
            </Button>
          )
        ) : (
          <>
            <Button asChild className="h-12 w-full justify-center rounded-2xl">
              {/* بعد از ورود به همین سبد برمی‌گردد: ردیف چکی‌ای که برای این حساب
                  نقدی حساب شد، پیش از رفتن به پرداخت دیده شود. */}
              <Link href="/login?next=/cart">ورود و ادامه</Link>
            </Button>
            <p className="text-ink-muted text-xs">
              سبد شما پس از ورود حفظ می‌شود و دوباره همین‌جا را می‌بینید.
            </p>
          </>
        )}
      </div>

      {/* یادآوری سه قول، درست کنار دکمه پرداخت: آخرین جایی که مشتری
          مردد می‌شود. */}
      <ul className="glass-card divide-line divide-y rounded-3xl text-sm">
        {[
          { icon: IconTruck, label: "ارسال به سراسر کشور" },
          { icon: IconShield, label: "اصالت کالا" },
          { icon: IconWallet, label: "اعتبار خرید پس از بسته شدن سفارش" },
        ].map((one) => (
          <li key={one.label} className="flex items-center gap-3 px-4 py-3">
            <one.icon className="text-brand-fg size-4.5 shrink-0" />
            <span className="text-xs">{one.label}</span>
          </li>
        ))}
      </ul>
    </aside>
  );
}

/** کارت رأس: تاریخی که چک‌ها روی هم رفته نباید از آن دیرتر شوند. */
/**
 * سقف اعتبار چک: چقدر از سقف باقی‌ماندهٔ مشتری را چک‌های همین سبد پر کرده‌اند،
 * پیش از آنکه مازادش نقدی حساب شود. هنگام کشیدن نوار مدت هم زنده جابه‌جا می‌شود.
 */
function ChequeLimitMeter({
  usedRial,
  limitRial,
}: {
  usedRial: number;
  limitRial: number;
}) {
  const full = limitRial <= 0 || usedRial >= limitRial;
  const ratio = limitRial <= 0 ? 1 : Math.min(1, usedRial / limitRial);

  return (
    <div className="bg-surface/70 space-y-2 rounded-2xl px-3 py-2.5">
      <div className="flex items-baseline justify-between gap-2 text-xs">
        <span className="text-ink-muted">سقف اعتبار چک</span>
        <span className="font-medium" data-numeric>
          {toPersianDigits(Math.round(ratio * 100))}٪
        </span>
      </div>

      <div
        className="bg-brand-tint h-2 overflow-hidden rounded-full"
        role="meter"
        aria-label="پر شدن سقف اعتبار چک"
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={Math.round(ratio * 100)}
      >
        <div
          className="bg-brand h-full rounded-full transition-[width] duration-300 ease-out"
          style={{ width: `${ratio * 100}%` }}
        />
      </div>

      <p className="text-ink-muted text-[11px] leading-5">
        {full ? (
          "سقف پر شده؛ هر مبلغ بیشتر نقدی حساب می‌شود."
        ) : (
          <>
            <Money rial={limitRial - usedRial} /> دیگر تا سقف جا دارید (از{" "}
            <Money rial={limitRial} />
            ).
          </>
        )}
      </p>
    </div>
  );
}

function TermCard({ days }: { days: number }) {
  return (
    <div className="bg-surface/80 ring-brand-line/60 flex items-center gap-3 rounded-2xl p-3 ring-1">
      <span className="bg-brand inline-block size-2 shrink-0 animate-pulse rounded-full" />
      <div className="min-w-0 flex-1 text-xs">
        <div className="text-ink-muted">رأس چک‌ها</div>
        <div key={days} className="cheque-pop text-ink text-sm font-bold">
          {dueLabel(days, true)}
        </div>
      </div>
      <span className="text-brand-deep text-xs font-semibold">{durationLabel(days)}</span>
    </div>
  );
}

function Line({ label, rial }: { label: string; rial: number }) {
  return (
    <div className="flex items-baseline justify-between gap-2">
      <dt className="text-ink-muted">{label}</dt>
      <dd data-numeric>
        <Money rial={rial} />
      </dd>
    </div>
  );
}
