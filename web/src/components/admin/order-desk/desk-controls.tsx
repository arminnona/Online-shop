"use client";

import { useState, type ReactNode } from "react";

import { IconReceipt, IconWallet } from "@/components/shop/icons";
import { Money } from "@/components/ui/money";
import { dueLabel } from "@/lib/cheque-math";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/** دو کارت بزرگ برای انتخاب نقدی/چکی، با مبلغ هر کدام. */
export function ModeCards({
  mode,
  onChange,
  cashTotalRial,
  chequeTotalRial,
  chequeDays,
  chequeAllowed,
}: {
  mode: "cash" | "cheque";
  onChange: (mode: "cash" | "cheque") => void;
  cashTotalRial: number;
  chequeTotalRial: number | null;
  chequeDays: number | null;
  chequeAllowed: boolean;
}) {
  const cards: {
    value: "cash" | "cheque";
    title: string;
    desc: string;
    icon: ReactNode;
    disabled: boolean;
    rial: number | null;
    note?: string;
  }[] = [
    {
      value: "cash",
      title: "نقدی",
      desc: "فیش، کارت‌به‌کارت یا اعتبار مشتری",
      icon: <IconWallet className="size-6" />,
      disabled: false,
      rial: cashTotalRial,
    },
    {
      value: "cheque",
      title: "چکی",
      desc: "قیمت چکی؛ چک‌ها در همین مراحل وارد می‌شود",
      icon: <IconReceipt className="size-6" />,
      disabled: !chequeAllowed || chequeTotalRial === null,
      rial: chequeTotalRial,
      note: !chequeAllowed
        ? "گروه این مشتری چک ندارد"
        : chequeTotalRial === null
          ? "قیمت چکی برای همهٔ کالاها نیست"
          : chequeDays
            ? `تا ${toPersianDigits(chequeDays)} روز`
            : undefined,
    },
  ];

  return (
    <div className="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="نوع پرداخت">
      {cards.map((card) => {
        const active = mode === card.value;

        return (
          <button
            key={card.value}
            type="button"
            role="radio"
            aria-checked={active}
            disabled={card.disabled}
            onClick={() => onChange(card.value)}
            className={cn(
              "flex flex-col items-start gap-3 rounded-2xl border-2 p-4 text-start transition",
              "disabled:cursor-not-allowed disabled:opacity-50",
              active
                ? "border-brand bg-brand-tint-2 ring-brand-ring ring-4"
                : "border-line hover:border-brand/50 bg-surface",
            )}
          >
            <span
              className={cn(
                "grid size-11 place-items-center rounded-xl",
                active ? "bg-brand text-white" : "bg-page-tint text-ink-muted",
              )}
            >
              {card.icon}
            </span>
            <span>
              <span className="block text-base font-bold">{card.title}</span>
              <span className="text-ink-muted block text-xs">{card.desc}</span>
            </span>
            {card.rial !== null && (
              <span className="mt-auto text-lg font-bold">
                <Money rial={card.rial} />
              </span>
            )}
            {card.note && <span className="text-ink-muted text-xs">{card.note}</span>}
          </button>
        );
      })}
    </div>
  );
}

/**
 * لغزندهٔ مدت چک: یک دایرهٔ قابل‌کشیدن روی نوار، با تاریخ تسویه بالای دایره.
 * تا سقف استاندارد رنگ برند است و بعد از آن قرمز (عبور از حد). خود لغزنده فقط
 * عدد را می‌گیرد؛ هشدار را سرور می‌سازد.
 */
export function TermSlider({
  value,
  ceiling,
  max,
  step,
  onChange,
}: {
  value: number;
  ceiling: number;
  max: number;
  step: number;
  onChange: (days: number) => void;
}) {
  const [dragging, setDragging] = useState(false);
  const beyond = value > ceiling;
  const ceilingPct = max > 0 ? Math.min(100, (ceiling / max) * 100) : 100;
  const valuePct = max > 0 ? Math.min(100, (value / max) * 100) : 0;

  return (
    <div className="space-y-2">
      <div className="flex items-end justify-between gap-3">
        <span
          className={cn(
            "text-3xl font-bold tabular-nums",
            beyond && "text-red-600 dark:text-red-400",
          )}
        >
          {toPersianDigits(value)}
          <span className="text-ink-muted ms-1 text-sm font-normal">روز</span>
        </span>
        {beyond ? (
          <span className="text-xs font-medium text-red-600 dark:text-red-400">
            {toPersianDigits(value - ceiling)} روز بیشتر از استاندارد
          </span>
        ) : (
          <span className="text-ink-muted text-xs">در محدودهٔ استاندارد</span>
        )}
      </div>

      {/* فضای بالا برای حبابِ تاریخ؛ دایره را بکشید. */}
      <div className="relative pt-11 pb-1">
        <div
          aria-hidden
          className={cn(
            "pointer-events-none absolute top-0 z-10 -translate-x-1/2 rtl:translate-x-1/2",
            "rounded-xl px-3 py-1.5 text-center text-xs font-bold whitespace-nowrap text-white shadow-md",
            "after:absolute after:start-1/2 after:top-full after:size-2 after:-translate-y-1/2 after:rotate-45 after:rounded-[2px] after:bg-inherit",
            beyond ? "bg-red-600" : "bg-brand",
            dragging && "scale-105",
          )}
          style={{ insetInlineStart: `${valuePct}%` }}
        >
          <span className="block text-[10px] font-medium opacity-90">تسویه تا</span>
          {dueLabel(value, true)}
        </div>

        <div className="relative h-3">
          <div
            className="bg-page-tint absolute inset-0 overflow-hidden rounded-full"
            aria-hidden
          >
            <div
              className="bg-brand absolute inset-y-0 start-0"
              style={{ width: `${Math.min(valuePct, ceilingPct)}%` }}
            />
            {beyond && (
              <div
                className="absolute inset-y-0 bg-red-500"
                style={{
                  insetInlineStart: `${ceilingPct}%`,
                  width: `${valuePct - ceilingPct}%`,
                }}
              />
            )}
          </div>

          {max > ceiling && (
            <span
              aria-hidden
              className="bg-ink absolute -top-1 h-5 w-0.5 rounded"
              style={{ insetInlineStart: `${ceilingPct}%` }}
            />
          )}

          {/* دایرهٔ قابل‌کشیدن */}
          <span
            aria-hidden
            className={cn(
              "absolute top-1/2 grid size-7 -translate-x-1/2 -translate-y-1/2 place-items-center rtl:translate-x-1/2",
              "rounded-full border-4 border-white shadow-lg transition-transform dark:border-slate-900",
              beyond ? "bg-red-600" : "bg-brand",
              dragging ? "scale-110 cursor-grabbing" : "cursor-grab",
            )}
            style={{ insetInlineStart: `${valuePct}%` }}
          >
            <span className="size-1.5 rounded-full bg-white/90" />
          </span>

          <input
            type="range"
            min={0}
            max={max}
            step={step}
            value={value}
            onChange={(event) => onChange(Number(event.target.value))}
            onPointerDown={() => setDragging(true)}
            onPointerUp={() => setDragging(false)}
            onBlur={() => setDragging(false)}
            aria-label="مدت چک به روز"
            aria-valuetext={`${toPersianDigits(value)} روز، تسویه تا ${dueLabel(value, true)}`}
            className="absolute inset-x-0 -inset-y-3 h-9 w-full cursor-grab opacity-0"
          />
        </div>
      </div>

      <div className="text-ink-muted flex items-start justify-between text-[11px]">
        <span>امروز</span>
        {max > ceiling && (
          <span>
            سقف استاندارد: {toPersianDigits(ceiling)} روز ({dueLabel(ceiling)})
          </span>
        )}
        <span>{toPersianDigits(max)} روز</span>
      </div>

      <p className="text-ink-muted text-xs">دایره را بکشید تا تاریخ تسویه عوض شود.</p>
    </div>
  );
}
