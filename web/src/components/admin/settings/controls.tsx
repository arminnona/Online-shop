"use client";

import { useId, useState, type ReactNode } from "react";

import { inputClass } from "@/components/ui/field";
import { cn } from "@/lib/cn";
import { Money } from "@/components/ui/money";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";

/**
 * اجزای گرافیکی صفحهٔ تنظیمات.
 *
 * هر تنظیم یک «ردیف» است: عنوان و توضیح در یک سو، کنترل در سوی دیگر.
 * کنترل‌ها به جای چک‌باکس و منوی کشویی خام، شکل خودِ تصمیم را دارند:
 * کلید برای روشن/خاموش، کارت برای انتخاب از چند گزینه، و عدد با دکمهٔ
 * کم و زیاد و واحدش. همه با همان زمان‌بندی نرم سایت حرکت می‌کنند.
 */

/* ─── کارت گروه ───────────────────────────────────────────────────── */

export function SettingCard({
  icon,
  title,
  description,
  aside,
  children,
  className,
}: {
  icon?: ReactNode;
  title: string;
  description?: string;
  /** کنار عنوان: دکمه یا پیش‌نمایش کوچک. */
  aside?: ReactNode;
  children: ReactNode;
  className?: string;
}) {
  return (
    <section className={cn("admin-card space-y-1 p-2 sm:p-3", className)}>
      <header className="flex items-start gap-3 px-2 pt-1 pb-2.5 sm:px-3">
        {icon !== undefined && (
          <span className="bg-brand-tint-2 text-brand-fg grid size-10 shrink-0 place-items-center rounded-2xl">
            {icon}
          </span>
        )}
        <div className="min-w-0 flex-1">
          <h2 className="font-bold">{title}</h2>
          {description !== undefined && (
            <p className="text-ink-muted mt-0.5 text-xs leading-5">{description}</p>
          )}
        </div>
        {aside}
      </header>

      <div className="bg-surface ring-line/60 divide-line/60 divide-y overflow-hidden rounded-3xl ring-1">
        {children}
      </div>
    </section>
  );
}

/* ─── ردیف ───────────────────────────────────────────────────────── */

export function SettingItem({
  label,
  help,
  changed = false,
  stacked = false,
  children,
}: {
  label: string;
  help?: ReactNode;
  /** با ذخیره‌شده فرق دارد؛ یک نقطهٔ کوچک کنار عنوان. */
  changed?: boolean;
  /** کنترل زیر عنوان و تمام‌عرض (برای متن بلند و کارت‌های انتخاب). */
  stacked?: boolean;
  children: ReactNode;
}) {
  return (
    <div
      className={cn(
        // عنوان در ستونی با عرض ثابت و کنترل **درست کنارش**؛ با
        // `justify-between` کنترل به آن سرِ ردیف می‌رفت و چشم باید از عنوان
        // تا کادر، کل عرض صفحه را می‌پیمود.
        "grid gap-x-8 gap-y-3 px-4 py-3.5 transition-colors duration-(--motion-hover)",
        !stacked && "sm:grid-cols-[minmax(0,17rem)_minmax(0,1fr)] sm:items-center",
        changed && "bg-brand-tint",
      )}
    >
      <div className="min-w-0">
        <p className="flex items-center gap-2 text-sm font-medium">
          {label}
          <span
            aria-hidden={!changed}
            className={cn(
              "bg-brand size-1.5 rounded-full transition duration-(--motion-hover)",
              changed ? "scale-100 opacity-100" : "scale-0 opacity-0",
            )}
          />
          {changed && <span className="sr-only">(تغییر کرده)</span>}
        </p>
        {help !== undefined && (
          <p className="text-ink-muted mt-1 text-xs leading-5">{help}</p>
        )}
      </div>

      <div className={cn("min-w-0", stacked ? "w-full" : "justify-self-start")}>
        {children}
      </div>
    </div>
  );
}

/* ─── کلید ───────────────────────────────────────────────────────── */

export function Toggle({
  checked,
  onChange,
  label,
  disabled = false,
}: {
  checked: boolean;
  onChange: (next: boolean) => void;
  label: string;
  disabled?: boolean;
}) {
  return (
    <button
      type="button"
      role="switch"
      aria-checked={checked}
      aria-label={label}
      disabled={disabled}
      onClick={() => onChange(!checked)}
      className={cn(
        "relative inline-flex h-7 w-12 shrink-0 items-center rounded-full transition-colors duration-(--motion-hover) disabled:opacity-50",
        "focus-visible:ring-brand-ring outline-none focus-visible:ring-4",
        checked ? "bg-brand" : "bg-line",
      )}
    >
      <span
        aria-hidden
        className={cn(
          "absolute top-1 size-5 rounded-full bg-white shadow-[0_2px_6px_rgb(0_0_0/0.25)] transition-[inset-inline-start] duration-(--motion-hover) ease-(--ease-soft)",
          checked ? "start-6" : "start-1",
        )}
      />
    </button>
  );
}

/* ─── کارت‌های انتخاب ────────────────────────────────────────────── */

export function ChoiceCards<T extends string>({
  value,
  choices,
  onChange,
  label,
  columns = 2,
}: {
  value: T;
  choices: { value: T; label: string; hint?: string; icon?: ReactNode }[];
  onChange: (next: T) => void;
  label: string;
  columns?: 2 | 3 | 4;
}) {
  const name = useId();

  return (
    <div
      role="radiogroup"
      aria-label={label}
      className={cn(
        "grid gap-2",
        columns === 2 && "sm:grid-cols-2",
        columns === 3 && "sm:grid-cols-3",
        columns === 4 && "sm:grid-cols-2 xl:grid-cols-4",
      )}
    >
      {choices.map((choice) => {
        const on = choice.value === value;

        return (
          <label
            key={choice.value}
            className={cn(
              "relative flex cursor-pointer items-start gap-3 rounded-2xl border p-3 transition duration-(--motion-hover)",
              on
                ? "border-brand bg-brand-tint ring-brand-ring shadow-sm ring-2"
                : "border-line hover:border-brand-line hover:bg-page-tint/60",
            )}
          >
            <input
              type="radio"
              name={name}
              value={choice.value}
              checked={on}
              onChange={() => onChange(choice.value)}
              className="sr-only"
            />

            {choice.icon !== undefined && (
              <span
                className={cn(
                  "grid size-9 shrink-0 place-items-center rounded-xl transition duration-(--motion-hover)",
                  on ? "bg-brand text-white" : "bg-page-tint text-ink-muted",
                )}
              >
                {choice.icon}
              </span>
            )}

            <span className="min-w-0 flex-1">
              <span className="block text-sm font-medium">{choice.label}</span>
              {choice.hint !== undefined && (
                <span className="text-ink-muted mt-0.5 block text-xs leading-5">
                  {choice.hint}
                </span>
              )}
            </span>

            <span
              aria-hidden
              className={cn(
                "mt-0.5 grid size-5 shrink-0 place-items-center rounded-full border-2 transition duration-(--motion-hover)",
                on ? "border-brand" : "border-line",
              )}
            >
              <span
                className={cn(
                  "bg-brand size-2.5 rounded-full transition duration-(--motion-hover)",
                  on ? "scale-100" : "scale-0",
                )}
              />
            </span>
          </label>
        );
      })}
    </div>
  );
}

/* ─── عدد ────────────────────────────────────────────────────────── */

/**
 * عدد با دکمهٔ کم و زیاد، واحد و ترجمهٔ خوانا زیرش.
 *
 * مقدار ذخیره‌شده با `scale` به واحد نمایشی تبدیل می‌شود (ریال ← تومان،
 * بی‌پی ← درصد). تایپ در پیش‌نویس محلی است و با خروج از فیلد ثبت می‌شود؛
 * وگرنه تایپ «1.» وسط راه به «1» گرد می‌شد. ارقام فارسی هم پذیرفته می‌شود.
 */
export function NumberControl({
  label,
  value,
  scale = 1,
  step = 1,
  unit,
  money = false,
  onChange,
}: {
  label: string;
  value: number;
  scale?: number;
  /** گام دکمه‌ها، به واحد نمایشی. */
  step?: number;
  unit?: string;
  /** مقدار ریالی است؛ زیرش با جداکننده و «تومان» خوانده می‌شود. */
  money?: boolean;
  onChange: (value: number) => void;
}) {
  const shown = value / scale;
  const [draft, setDraft] = useState<string | null>(null);

  const commit = () => {
    if (draft === null) return;
    const parsed = Number(
      toEnglishDigits(draft)
        .replace(/[,٬\s]/g, "")
        .replace("٫", "."),
    );
    if (draft.trim() !== "" && Number.isFinite(parsed) && parsed >= 0) {
      onChange(Math.round(parsed * scale));
    }
    setDraft(null);
  };

  const bump = (direction: 1 | -1) =>
    onChange(Math.max(0, Math.round((shown + direction * step) * scale)));

  const stepClass =
    "text-ink-muted hover:text-ink hover:bg-page-tint grid size-9 place-items-center rounded-xl text-lg leading-none transition active:scale-90 disabled:opacity-40";

  return (
    <div className="space-y-1">
      <div className="border-ink/20 bg-page-tint/35 hover:border-ink/35 focus-within:border-brand focus-within:ring-brand-ring focus-within:bg-surface flex items-center gap-1 rounded-2xl border p-1 shadow-[inset_0_1px_2px_rgb(0_0_0/0.05)] transition focus-within:ring-4">
        <button
          type="button"
          aria-label={`کم کردن ${label}`}
          className={stepClass}
          disabled={shown <= 0}
          onClick={() => bump(-1)}
        >
          −
        </button>

        <input
          type="text"
          inputMode="decimal"
          dir="ltr"
          aria-label={label}
          className="w-24 bg-transparent text-center text-sm font-bold outline-none"
          value={draft ?? String(shown)}
          onChange={(event) => setDraft(event.target.value)}
          onBlur={commit}
          onKeyDown={(event) => {
            if (event.key === "Enter") commit();
          }}
        />

        <button
          type="button"
          aria-label={`زیاد کردن ${label}`}
          className={stepClass}
          onClick={() => bump(1)}
        >
          +
        </button>

        {unit !== undefined && (
          <span className="bg-page-tint text-ink-muted rounded-xl px-2.5 py-1.5 text-xs whitespace-nowrap">
            {unit}
          </span>
        )}
      </div>

      {money && (
        <p className="text-ink-muted flex justify-end px-1 text-[11px]" data-numeric>
          {value === 0 ? "صفر" : <Money rial={value} />}
        </p>
      )}
    </div>
  );
}

/**
 * ظاهر کادرها در تنظیمات: حاشیهٔ پررنگ‌تر از فرم‌های دیگر و زمینهٔ کمی
 * طوسی، تا کادرِ خالی روی کارت سفید هم پیدا باشد. با فوکوس سفید می‌شود.
 */
const FIELD =
  "border-ink/20 bg-page-tint/35 hover:border-ink/35 focus:bg-surface shadow-[inset_0_1px_2px_rgb(0_0_0/0.05)]";

/* ─── متن ────────────────────────────────────────────────────────── */

export function TextControl({
  label,
  value,
  onChange,
  long = false,
  placeholder,
  dir,
  maxLength,
  rows = 3,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  long?: boolean;
  /** ارتفاع کادر متن بلند. */
  rows?: number;
  placeholder?: string;
  dir?: "ltr" | "rtl";
  maxLength?: number;
}) {
  const counter = maxLength !== undefined && (
    <span
      className={cn(
        "text-[11px] transition-colors",
        value.length > maxLength * 0.9 ? "text-amber-600" : "text-ink-muted",
      )}
      data-numeric
    >
      {toPersianDigits(value.length)}/{toPersianDigits(maxLength)}
    </span>
  );

  return (
    <div className="space-y-1">
      {long ? (
        <textarea
          aria-label={label}
          rows={rows}
          className={cn(inputClass, FIELD, "w-full max-w-xl rounded-2xl")}
          value={value}
          placeholder={placeholder}
          maxLength={maxLength}
          dir={dir}
          onChange={(event) => onChange(event.target.value)}
        />
      ) : (
        <input
          type="text"
          aria-label={label}
          className={cn(inputClass, FIELD, "w-full rounded-2xl sm:w-96")}
          value={value}
          placeholder={placeholder}
          maxLength={maxLength}
          dir={dir}
          onChange={(event) => onChange(event.target.value)}
        />
      )}
      {counter !== false && <div className="flex justify-end px-1">{counter}</div>}
    </div>
  );
}
