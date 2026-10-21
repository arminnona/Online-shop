"use client";

import { useState } from "react";

import { ChequeCurve } from "@/components/shop/cheque/cheque-curve";
import { inputClass } from "@/components/ui/field";
import { MoneyInput } from "@/components/ui/money-input";
import { useShopSettings } from "@/lib/api/pricing";
import {
  CHEQUE_STEPS,
  durationLabel,
  formatPercent,
  percentAt,
  planMaxDays,
  stepLabel,
  unitPrice,
  type ChequePoint,
} from "@/lib/cheque-math";
import { cn } from "@/lib/cn";
import { formatToman, toEnglishDigits, toPersianDigits } from "@/lib/format";

export type ChequeMode = "off" | "default" | "manual";

/**
 * «طرح چک» یک کالا یا پکیج.
 *
 *   • **خاموش**: با چک فروخته نمی‌شود.
 *   • **پیش‌فرض**: سود ماهانه و سقف مدتِ تنظیمات؛ با عوض شدن تنظیمات، همه
 *     با هم عوض می‌شوند.
 *   • **دستی**: نقطه‌های «روز ← درصد» یا «روز ← قیمت». هر کدام را بزنید،
 *     دیگری خودش نشان داده می‌شود؛ ذخیره همیشه درصد است تا روی همهٔ گروه‌ها
 *     و پله‌های قیمت بنشیند. بین دو نقطه روزشمار حساب می‌شود.
 *
 * زیرش همان نمودار فروشگاه زنده نشان داده می‌شود.
 */
export function ChequePlanEditor({
  mode,
  points,
  cashPriceRial,
  onModeChange,
  onPointsChange,
  step = null,
  onStepChange,
  error,
}: {
  mode: ChequeMode;
  points: ChequePoint[];
  /** قیمت نقد پایه، برای تبدیل قیمت ↔ درصد و پیش‌نمایش */
  cashPriceRial: number | null;
  onModeChange: (mode: ChequeMode) => void;
  onPointsChange: (points: ChequePoint[]) => void;
  /** گام انتخاب مدت؛ null یعنی گام تنظیمات */
  step?: number | null;
  onStepChange?: (step: number | null) => void;
  error?: string;
}) {
  const settings = useShopSettings();
  const monthlyBp = Number(settings.data?.["cheque.default_monthly_bp"] ?? 300);
  const defaultMax = Number(settings.data?.["cheque.default_max_days"] ?? 90);
  const defaultStep = Number(settings.data?.["cheque.default_step"] ?? 1);
  const effectiveStep = step ?? defaultStep;

  const defaultPoints: ChequePoint[] = [
    { day: defaultMax, percent: ((monthlyBp / 100) * defaultMax) / 30 },
  ];
  const active = mode === "manual" ? points : mode === "default" ? defaultPoints : [];
  const max = planMaxDays(active);
  const cash = cashPriceRial ?? 0;
  const [preview, setPreview] = useState<number | null>(null);
  const previewDay = Math.min(preview ?? max, max);

  const priceAt = (d: number) => unitPrice(cash, percentAt(active, d));

  const options: { value: ChequeMode; title: string; hint: string }[] = [
    { value: "off", title: "خاموش", hint: "فقط نقدی" },
    {
      value: "default",
      title: "پیش‌فرض",
      hint: `${formatPercent(monthlyBp / 100)} ماهانه تا ${durationLabel(defaultMax)}`,
    },
    { value: "manual", title: "دستی", hint: "نقطه‌های خود این کالا" },
  ];

  const setPoint = (index: number, patch: Partial<ChequePoint>) =>
    onPointsChange(points.map((p, i) => (i === index ? { ...p, ...patch } : p)));

  const addPoint = () => {
    const last = points[points.length - 1];
    const day = last ? Math.min(365, last.day + 30) : 30;
    const percent = last
      ? Math.round((last.percent + (last.percent / Math.max(1, last.day)) * 30) * 100) /
        100
      : 3;
    onPointsChange([...points, { day, percent }]);
  };

  return (
    <section className="admin-card space-y-4 rounded-2xl p-4">
      <div>
        <h3 className="font-bold">خرید چکی</h3>
        <p className="text-ink-muted text-xs">
          قیمت چکی = قیمت نقد × (۱ + درصدِ همان روز). روزشمار حساب می‌شود.
        </p>
      </div>

      <div role="radiogroup" className="grid grid-cols-3 gap-2">
        {options.map((option) => {
          const on = option.value === mode;
          return (
            <button
              key={option.value}
              type="button"
              role="radio"
              aria-checked={on}
              onClick={() => {
                onModeChange(option.value);
                if (option.value === "manual" && points.length === 0)
                  onPointsChange(defaultPoints);
              }}
              className={cn(
                "rounded-2xl border-2 p-3 text-start transition active:scale-[0.98]",
                on ? "border-brand bg-brand-tint" : "border-line hover:border-brand/40",
              )}
            >
              <p className="text-sm font-bold">{option.title}</p>
              <p className="text-ink-muted mt-0.5 text-[11px]">{option.hint}</p>
            </button>
          );
        })}
      </div>

      {mode !== "off" && onStepChange && (
        <div className="space-y-1.5">
          <p className="text-xs font-semibold">گام انتخاب مدت</p>
          <div role="radiogroup" className="flex flex-wrap gap-1.5">
            {[null, ...CHEQUE_STEPS].map((value) => {
              const on = value === step;
              return (
                <button
                  key={value ?? "default"}
                  type="button"
                  role="radio"
                  aria-checked={on}
                  onClick={() => onStepChange(value)}
                  className={cn(
                    "rounded-full px-3 py-1.5 text-xs font-semibold transition active:scale-95",
                    on
                      ? "bg-brand shadow-soft text-white"
                      : "bg-page-tint hover:bg-brand-tint",
                  )}
                >
                  {value === null
                    ? `مثل تنظیمات (${stepLabel(defaultStep)})`
                    : stepLabel(value)}
                </button>
              );
            })}
          </div>
          <p className="text-ink-muted text-[11px]">
            مشتری مدت را روی همین گام‌ها انتخاب می‌کند؛ سقف مدت همیشه قابل انتخاب است. در
            سبد، بزرگ‌ترین گام کالاها ملاک است.
          </p>
        </div>
      )}

      {mode === "manual" && (
        <div className="space-y-2">
          <div className="text-ink-muted grid grid-cols-[5.5rem_1fr_1fr_2rem] gap-2 px-1 text-[11px] font-semibold">
            <span>روز</span>
            <span>درصد روی نقد</span>
            <span>یا قیمت</span>
            <span />
          </div>

          <div className="bg-page-tint/70 text-ink-muted grid grid-cols-[5.5rem_1fr_1fr_2rem] items-center gap-2 rounded-xl px-2 py-2 text-xs">
            <span>۰ (نقد)</span>
            <span>۰٪</span>
            <span>{cash > 0 ? formatToman(cash) : "—"}</span>
            <span />
          </div>

          {points.map((point, index) => (
            <PointRow
              key={index}
              point={point}
              cash={cash}
              onChange={(patch) => setPoint(index, patch)}
              onRemove={
                points.length > 1
                  ? () => onPointsChange(points.filter((_, i) => i !== index))
                  : undefined
              }
            />
          ))}

          <button
            type="button"
            onClick={addPoint}
            disabled={points.length >= 20}
            className="text-brand-deep hover:bg-brand-tint w-full rounded-xl border border-dashed border-current/40 py-2 text-xs font-semibold transition"
          >
            + نقطهٔ بعدی
          </button>
        </div>
      )}

      {error && <p className="text-xs text-rose-600">{error}</p>}

      {mode !== "off" && max > 0 && (
        <div className="bg-page-tint/60 rounded-2xl p-3">
          {cash > 0 ? (
            <>
              <div className="flex items-center justify-between text-xs">
                <span className="text-ink-muted">پیش‌نمایش فروشگاه</span>
                <span className="font-bold">
                  {durationLabel(previewDay)}: {formatToman(priceAt(previewDay))}{" "}
                  <span className="text-amber-700">
                    (+{formatPercent(percentAt(active, previewDay))})
                  </span>
                </span>
              </div>
              <ChequeCurve
                key={`${mode}-${max}`}
                maxDays={max}
                value={previewDay}
                onChange={setPreview}
                priceAt={priceAt}
                height={190}
                showBubble={false}
                step={effectiveStep}
              />
            </>
          ) : (
            <p className="text-ink-muted text-xs">
              برای پیش‌نمایش، قیمت پایه را وارد کنید.
            </p>
          )}
        </div>
      )}
    </section>
  );
}

function PointRow({
  point,
  cash,
  onChange,
  onRemove,
}: {
  point: ChequePoint;
  cash: number;
  onChange: (patch: Partial<ChequePoint>) => void;
  onRemove?: () => void;
}) {
  const [percentText, setPercentText] = useState<string | null>(null);
  const price = cash > 0 ? unitPrice(cash, point.percent) : null;

  return (
    <div className="grid grid-cols-[5.5rem_1fr_1fr_2rem] items-center gap-2">
      <input
        dir="ltr"
        inputMode="numeric"
        aria-label="روز"
        className={inputClass}
        value={toPersianDigits(point.day)}
        onChange={(event) => {
          const day = Number(toEnglishDigits(event.target.value).replace(/\D/g, ""));
          onChange({ day: Math.max(1, Math.min(365, day || 1)) });
        }}
      />
      <div className="relative">
        <input
          dir="ltr"
          inputMode="decimal"
          aria-label="درصد"
          className={cn(inputClass, "pe-7")}
          value={
            percentText ??
            toPersianDigits(String(Math.round(point.percent * 100) / 100)).replace(
              ".",
              "٫",
            )
          }
          onChange={(event) => {
            const text = event.target.value;
            setPercentText(text);
            const value = Number(
              toEnglishDigits(text)
                .replace("٫", ".")
                .replace(/[^\d.]/g, ""),
            );
            if (!Number.isNaN(value)) onChange({ percent: Math.max(0, value) });
          }}
          onBlur={() => setPercentText(null)}
        />
        <span className="text-ink-muted absolute inset-y-0 end-2.5 my-auto h-fit text-xs">
          ٪
        </span>
      </div>
      <MoneyInput
        valueRial={price}
        disabled={cash <= 0}
        onChangeRial={(rial) => {
          if (rial === null || cash <= 0) return;
          onChange({
            percent: Math.max(
              0,
              Math.round(((rial - cash) / cash) * 100 * 10000) / 10000,
            ),
          });
        }}
      />
      {onRemove ? (
        <button
          type="button"
          aria-label="حذف نقطه"
          onClick={onRemove}
          className="text-ink-muted grid size-8 place-items-center rounded-lg hover:bg-rose-500/10 hover:text-rose-600"
        >
          ×
        </button>
      ) : (
        <span />
      )}
    </div>
  );
}
