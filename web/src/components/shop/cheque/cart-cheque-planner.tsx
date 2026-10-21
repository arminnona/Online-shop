"use client";

import { useCallback, useMemo } from "react";

import { ChequeCurve } from "@/components/shop/cheque/cheque-curve";
import { RollingNumber } from "@/components/shop/cheque/rolling-number";
import { Money } from "@/components/ui/money";
import type { ChequeQuote } from "@/lib/api/cart";
import {
  cartAtDay,
  snapDay,
  stepLabel,
  dueLabel,
  durationLabel,
  formatPercent,
  planMaxDays,
  type ChequeLine,
} from "@/lib/cheque-math";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";
import { useChequeTerm } from "@/lib/payment-mode";
import { useCompact } from "@/lib/use-compact";

/** ردیف‌های قابل خرید و دارای طرح چک، به شکل موتور حساب. */
export function quoteLines(cheque: ChequeQuote): ChequeLine[] {
  return cheque.lines
    .filter(
      (line) =>
        line.buyable !== false &&
        line.cheque_available &&
        line.cash_unit_rial != null &&
        (line.points?.length ?? 0) > 0,
    )
    .map((line) => ({
      id: line.id,
      name: line.name,
      baseQty: line.base_qty ?? 1,
      cashUnitRial: line.cash_unit_rial ?? 0,
      points: line.points ?? [],
    }));
}

/**
 * تاریخ تسویه انتخاب‌شده، چسبیده به سقف سبد. پیش‌فرض: سقف (بیشترین مهلت).
 */
export function useCartTerm(
  cheque: ChequeQuote | null | undefined,
): [number, (d: number) => void] {
  const [stored, setStored] = useChequeTerm();
  const ceiling = cheque?.ceiling_days ?? 0;
  const step = cheque?.step ?? 1;
  // روز ذخیره‌شده روی گام سبد می‌نشیند (گام ممکن است با عوض شدن سبد عوض شود).
  const day = stored === null ? ceiling : snapDay(stored, step, ceiling);

  return [day, (d: number) => setStored(d)];
}

/** جمع سبد در تاریخ تسویه فعلی (همان عددی که صفحه پرداخت می‌گیرد). */
export function useCartChequeAt(cheque: ChequeQuote | null | undefined) {
  const [day] = useCartTerm(cheque);
  const lines = useMemo(() => (cheque ? quoteLines(cheque) : []), [cheque]);

  if (!cheque || lines.length === 0) return null;

  return cartAtDay(lines, day, cheque.shipping_rial ?? 0, cheque.available_limit_rial);
}

/**
 * برنامه‌ریز چک سبد: کارت‌های پیشنهاد + نمودار + ریز هر کالا.
 *
 * سقف روز سبد میانگین وزنی سقف کالاهاست؛ هر کالا به همان نسبتی که مشتری از
 * سقف کم کرده از سقف خودش کم می‌کند (رأس). همه‌چیز در مرورگر حساب می‌شود و
 * کشیدن دایره درخواستی نمی‌فرستد.
 */
export function CartChequePlanner({
  cheque,
  bare = false,
}: {
  cheque: ChequeQuote;
  /** بدون قاب کارت: وقتی داخل کارت بزرگ‌تری (سبد) می‌نشیند. */
  bare?: boolean;
}) {
  const compact = useCompact();
  const lines = useMemo(() => quoteLines(cheque), [cheque]);
  const [day, setDay] = useCartTerm(cheque);
  const ceiling = cheque.ceiling_days ?? 0;
  const shipping = cheque.shipping_rial ?? 0;
  const limit = cheque.available_limit_rial;

  const priceAt = useCallback(
    (d: number) => cartAtDay(lines, d, shipping, limit).totalRial,
    [lines, shipping, limit],
  );

  if (lines.length === 0 || ceiling <= 0) return null;

  const now = cartAtDay(lines, day, shipping, limit);
  const cash = cartAtDay(lines, 0, shipping, limit).totalRial;

  const step = cheque.step ?? 1;
  // پیشنهادها روی گام سبد؛ با گام بزرگ «۵ روز» معنا ندارد.
  const near = (n: number) =>
    snapDay(Math.round(n / Math.max(5, step)) * Math.max(5, step), step, ceiling);
  const suggestions = [
    { key: "max", title: "بیشترین مهلت", days: ceiling, accent: true },
    { key: "mid", title: "متعادل", days: near((ceiling * 2) / 3), accent: false },
    {
      key: "short",
      title: "کوتاه‌مدت، ارزان‌تر",
      days: near(ceiling / 3),
      accent: false,
    },
  ]
    .filter(
      (one, index, all) =>
        one.days > 0 && all.findIndex((o) => o.days === one.days) === index,
    )
    // راست‌به‌چپ: اولین کارت سمت راست می‌افتد، پس از کم‌ترین مدت شروع می‌کنیم
    // تا بیشترین مهلت سمت چپ باشد (هم‌جهت با محور روزهای نمودار).
    .sort((a, b) => a.days - b.days);

  return (
    <section
      className={cn(!bare && "glass-card overflow-hidden rounded-3xl")}
      aria-label="انتخاب مدت چک"
    >
      <div className="cheque-panel p-4 sm:p-6">
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div>
            <p className="text-brand-deep text-xs font-semibold">خرید اعتباری</p>
            <h2 className="mt-1 text-lg font-black sm:text-xl">مدت چک را انتخاب کنید</h2>
            <p className="text-ink-muted mt-1 max-w-md text-xs leading-6 max-sm:hidden">
              سقف این سبد {durationLabel(ceiling)} است؛ میانگین مهلت کالاها، به نسبت
              مبلغشان. دایره را روی نمودار بکشید یا یکی از پیشنهادها را بزنید.{" "}
              {step > 1 &&
                `انتخاب مدت ${stepLabel(step)} است (بزرگ‌ترین گام کالاهای سبد).`}
            </p>
          </div>

          <div className="text-end">
            <p className="text-ink-muted text-[11px]">مبلغ سفارش</p>
            <RollingNumber
              value={Math.round(now.totalRial / 10)}
              suffix="تومان"
              className="text-brand-deep text-2xl font-black sm:text-3xl"
            />
            <div className="mt-1 flex flex-wrap justify-end gap-1.5 text-[11px]">
              <span
                key={day}
                className="cheque-pop rounded-full bg-amber-500/15 px-2 py-0.5 font-semibold text-amber-700"
              >
                +{formatPercent(cash > 0 ? (now.extraRial / cash) * 100 : 0)} سود چک
              </span>
              <span className="bg-surface/80 rounded-full px-2 py-0.5">
                {day === 0 ? "بدون مهلت" : `سررسید ${dueLabel(day, true)}`}
              </span>
            </div>
          </div>
        </div>

        {/* کارت‌های پیشنهاد */}
        <div className="mt-4 grid grid-cols-3 gap-2 sm:mt-5 sm:gap-2.5">
          {suggestions.map((one, index) => {
            const at = cartAtDay(lines, one.days, shipping, limit);
            const on = one.days === day;

            return (
              <button
                key={one.key}
                type="button"
                onClick={() => setDay(one.days)}
                style={{ animationDelay: `${index * 90}ms` }}
                className={cn(
                  "cheque-pop group relative overflow-hidden rounded-2xl p-2.5 text-center ring-1 transition duration-300 active:scale-[0.98] sm:p-3.5 sm:text-start",
                  on
                    ? "bg-brand ring-brand shadow-lift -translate-y-0.5 text-white"
                    : "bg-surface/85 ring-line hover:ring-brand/40 hover:-translate-y-0.5",
                )}
              >
                {one.accent && (
                  <span
                    className={cn(
                      "absolute top-2.5 left-2.5 rounded-full px-2 py-0.5 text-[10px] font-bold max-sm:hidden",
                      on ? "bg-white/20" : "bg-brand-tint text-brand-deep",
                    )}
                  >
                    پیشنهاد
                  </span>
                )}
                <p
                  className={cn(
                    "text-[11px] font-semibold max-sm:hidden",
                    on ? "opacity-85" : "text-ink-muted",
                  )}
                >
                  {one.title}
                </p>
                <p className="text-base font-black sm:mt-1 sm:text-lg">
                  {durationLabel(one.days)}
                </p>
                <p className={cn("text-[11px]", on ? "opacity-85" : "text-ink-muted")}>
                  سررسید {dueLabel(one.days)}
                </p>
                <p className="mt-2 text-sm font-bold max-sm:hidden" data-numeric>
                  <Money rial={at.totalRial} />
                </p>
              </button>
            );
          })}
        </div>
      </div>

      <div className="p-4 sm:p-6">
        <ChequeCurve
          maxDays={Math.max(ceiling, ...lines.map((l) => planMaxDays(l.points)))}
          limitDay={ceiling}
          value={day}
          onChange={setDay}
          step={step}
          priceAt={priceAt}
          height={compact ? 150 : 250}
          showBubble={!compact}
          showRange={!compact}
          ariaLabel="مدت چک سبد"
        />

        {/* ریز هر کالا */}
        <ul className="mt-5 space-y-2.5">
          {now.lines.map((line, index) => {
            const source = lines[index];
            const cap = planMaxDays(source.points);
            const share = cap > 0 ? line.days / cap : 0;

            return (
              <li key={line.id} className="bg-page-tint/70 rounded-2xl px-3.5 py-2.5">
                <div className="flex items-center gap-2 text-xs">
                  <span className="min-w-0 flex-1 truncate font-medium">{line.name}</span>
                  <span className="text-ink-muted shrink-0">
                    {toPersianDigits(line.days)} از {toPersianDigits(cap)} روز
                  </span>
                  <span className="text-brand-deep w-14 shrink-0 text-end font-bold">
                    +{formatPercent(line.percent)}
                  </span>
                </div>
                <div className="bg-line/60 mt-2 h-1.5 overflow-hidden rounded-full">
                  <div
                    className="bg-brand h-full rounded-full transition-[width] duration-500 ease-out"
                    style={{ width: `${share * 100}%` }}
                  />
                </div>
              </li>
            );
          })}
        </ul>

        {now.cashRial > 0 && (
          <div className="mt-4 grid grid-cols-2 gap-2 text-center text-xs">
            <div className="rounded-2xl bg-emerald-500/10 p-3">
              <p className="text-ink-muted">با چک</p>
              <p className="mt-1 text-sm font-bold" data-numeric>
                <Money rial={now.chequeRial} />
              </p>
            </div>
            <div className="rounded-2xl bg-sky-500/10 p-3">
              <p className="text-ink-muted">نقد (بیشتر از سقف اعتبار چک شما)</p>
              <p className="mt-1 text-sm font-bold" data-numeric>
                <Money rial={now.cashRial} />
              </p>
            </div>
          </div>
        )}
      </div>
    </section>
  );
}
