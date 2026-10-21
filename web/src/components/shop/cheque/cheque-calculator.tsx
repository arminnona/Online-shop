"use client";

import { useCallback, useState } from "react";

import { ChequeCurve } from "@/components/shop/cheque/cheque-curve";
import { RollingNumber } from "@/components/shop/cheque/rolling-number";
import { cn } from "@/lib/cn";
import {
  dueLabel,
  durationLabel,
  formatPercent,
  percentAt,
  planMaxDays,
  unitPrice,
  type ChequePoint,
} from "@/lib/cheque-math";
import { formatToman } from "@/lib/format";
import { useCompact } from "@/lib/use-compact";

/**
 * محاسبه‌گر چکِ صفحهٔ کالا: فقط برای دیدن قیمت، نه انتخاب.
 *
 * مشتری دایره را روی نمودار می‌کشد و قیمت همین تعداد را برای هر مدت
 * می‌بیند؛ انتخاب مدت واقعی در سبد است، روی کل سبد (رأس).
 */
export function ChequeCalculator({
  cashUnitRial,
  points,
  qty,
  step = 1,
  className,
}: {
  cashUnitRial: number;
  points: ChequePoint[];
  /** گام انتخاب مدت: ۱، ۱۰، ۱۵ یا ۳۰ روز */
  step?: number;
  /** تعداد به واحد پایه */
  qty: number;
  className?: string;
}) {
  const compact = useCompact();
  const max = planMaxDays(points);
  const [day, setDay] = useState(max);

  const priceAt = useCallback(
    (d: number) => unitPrice(cashUnitRial, percentAt(points, d)) * qty,
    [cashUnitRial, points, qty],
  );

  if (max <= 0) return null;

  const price = priceAt(day);
  const cash = cashUnitRial * qty;
  const percent = percentAt(points, day);
  const quick = [30, 60, 90].filter((d) => d < max && d % step === 0);

  return (
    <section
      className={cn(
        "cheque-panel ring-brand-line/60 overflow-hidden rounded-3xl p-3.5 ring-1 sm:p-5",
        className,
      )}
      aria-label="محاسبه‌گر خرید اعتباری"
    >
      <div className="flex items-start justify-between gap-3">
        <div>
          <h3 className="flex items-center gap-2 text-sm font-bold">
            <span className="bg-brand inline-block size-2 animate-pulse rounded-full" />
            خرید اعتباری
          </h3>
          <p className="text-ink-muted mt-0.5 text-xs max-sm:hidden">
            دایره را بکشید؛ قیمت هر مدت را ببینید.
          </p>
          <p className="text-ink-muted mt-0.5 text-[11px] sm:hidden">
            نقد: {formatToman(cash)}
          </p>
        </div>

        <div className="text-end">
          <RollingNumber
            value={Math.round(price / 10)}
            suffix="تومان"
            className="text-brand-deep text-xl font-black sm:text-2xl"
          />
          <div className="mt-1 flex flex-wrap justify-end gap-1.5 text-[11px]">
            <span
              key={Math.round(percent * 10)}
              className="cheque-pop rounded-full bg-amber-500/15 px-2 py-0.5 font-semibold text-amber-700"
            >
              +{formatPercent(percent)}
            </span>
            <span className="bg-surface/70 rounded-full px-2 py-0.5">
              {day === 0 ? "نقد" : `سررسید ${dueLabel(day)}`}
            </span>
          </div>
        </div>
      </div>

      <ChequeCurve
        className={compact ? "mt-1" : "mt-3"}
        maxDays={max}
        value={day}
        onChange={setDay}
        step={step}
        priceAt={priceAt}
        height={compact ? 128 : 210}
        showBubble={!compact}
        showRange={!compact}
        ariaLabel="مدت چک برای دیدن قیمت"
      />

      {/* انتخاب مدت: همیشه **یک خط** (روی گوشی کشیدنی)، فقط برچسب مدت؛
          قیمت بالای پنل با انتخاب عوض می‌شود. */}
      <ul className="rail no-scrollbar mt-1 justify-between gap-1.5 px-1 pt-2 pb-3">
        {[0, ...quick, max].map((d) => (
          <li key={d}>
            <button
              type="button"
              onClick={() => setDay(d)}
              aria-pressed={d === day}
              className={cn(
                "h-9 rounded-full px-3.5 text-xs font-semibold whitespace-nowrap transition active:scale-95",
                d === day ? "btn-brand" : "bg-surface/80 ring-line/60 text-ink ring-1",
              )}
            >
              {d === 0 ? "نقد" : durationLabel(d)}
            </button>
          </li>
        ))}
      </ul>

      <p className="text-ink-muted mt-3 text-[11px] leading-5 max-sm:hidden">
        مدت نهایی در سبد خرید، بر اساس همهٔ کالاهای سبد انتخاب می‌شود.
      </p>
    </section>
  );
}
