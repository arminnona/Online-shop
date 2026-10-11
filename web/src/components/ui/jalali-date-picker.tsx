"use client";

import * as Popover from "@radix-ui/react-popover";
import { useState } from "react";

import { IconArrowLeft, IconArrowRight, IconClose } from "@/components/shop/icons";
import { inputClass } from "@/components/ui/field";
import { toPersianDigits } from "@/lib/format";
import {
  formatJalaliIso,
  jalaliMonthLength,
  jalaliWeekday,
  JALALI_MONTH_NAMES,
  JALALI_WEEKDAY_SHORT,
  parseJalaliIso,
  todayJalali,
  type JalaliDate,
} from "@/lib/jalali";
import { cn } from "@/lib/cn";

/**
 * انتخاب‌گر تاریخ شمسی — نه یک فیلد متنی که با هر حرف تایپ‌شده یک
 * تاریخ نصفه‌کاره به سرور بفرستد، بلکه یک تقویم که همیشه یا خالی است
 * یا یک تاریخ کامل و معتبر (خواسته کاربر، ۱۴۰۵/۰۷/۱۳).
 *
 * بدون کتابخانه خارجی: تبدیل تاریخ در `lib/jalali.ts` محاسباتی است.
 */
export function JalaliDatePicker({
  value,
  onChange,
  placeholder = "انتخاب تاریخ",
  id,
  "aria-invalid": ariaInvalid,
  "aria-describedby": ariaDescribedBy,
}: {
  /** "YYYY-MM-DD" شمسی با رقم لاتین، یا خالی. */
  value: string;
  onChange: (value: string) => void;
  placeholder?: string;
  /** برای وصل شدن به `<label>` یا `Field`. */
  id?: string;
  "aria-invalid"?: boolean;
  "aria-describedby"?: string;
}) {
  const [open, setOpen] = useState(false);
  const selected = parseJalaliIso(value);
  const [view, setView] = useState<JalaliDate>(() => selected ?? todayJalali());

  return (
    <Popover.Root
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (next) setView(selected ?? todayJalali());
      }}
    >
      <Popover.Trigger asChild>
        <button
          type="button"
          id={id}
          aria-describedby={ariaDescribedBy}
          // aria-invalid روی نقش button معنا ندارد؛ خطا با قاب قرمز نشان داده می‌شود.
          className={cn(
            inputClass,
            "text-start",
            value === "" && "text-ink-muted",
            ariaInvalid === true && "border-red-500",
          )}
        >
          {value === "" ? placeholder : toPersianDigits(value)}
        </button>
      </Popover.Trigger>

      <Popover.Portal>
        <Popover.Content
          align="start"
          sideOffset={6}
          className="plain-surface z-50 w-72 rounded-2xl border p-3 shadow-lg"
        >
          <header className="mb-2 flex items-center justify-between">
            <button
              type="button"
              aria-label="ماه قبل"
              className="hover:bg-page-tint rounded-lg p-1.5"
              onClick={() => setView(shiftMonth(view, -1))}
            >
              <IconArrowRight className="size-4" />
            </button>

            <span className="text-sm font-bold" data-numeric>
              {JALALI_MONTH_NAMES[view.jm - 1]} {toPersianDigits(view.jy)}
            </span>

            <button
              type="button"
              aria-label="ماه بعد"
              className="hover:bg-page-tint rounded-lg p-1.5"
              onClick={() => setView(shiftMonth(view, 1))}
            >
              <IconArrowLeft className="size-4" />
            </button>
          </header>

          <div className="text-ink-muted mb-1 grid grid-cols-7 text-center text-xs">
            {JALALI_WEEKDAY_SHORT.map((label, index) => (
              <span key={index}>{label}</span>
            ))}
          </div>

          <div
            className="grid grid-cols-7 gap-1"
            onKeyDown={(event) => {
              // جهت‌ها فیزیکی‌اند: در راست‌به‌چپ «چپ» یعنی روز بعد.
              const steps: Record<string, number> = {
                ArrowLeft: 1,
                ArrowRight: -1,
                ArrowDown: 7,
                ArrowUp: -7,
              };
              const target = event.target as HTMLElement;
              const day = Number(target.dataset.day);

              if (!Number.isFinite(day) || target.dataset.day === undefined) return;

              if (event.key === "PageUp" || event.key === "PageDown") {
                event.preventDefault();
                setView((old) => shiftMonth(old, event.key === "PageDown" ? 1 : -1));
                return;
              }

              const step = steps[event.key];
              if (step === undefined) return;
              event.preventDefault();

              const length = jalaliMonthLength(view.jy, view.jm);
              const next = day + step;
              const root = event.currentTarget;

              if (next >= 1 && next <= length) {
                root.querySelector<HTMLElement>(`[data-day="${next}"]`)?.focus();
              }
            }}
          >
            {buildMonthGrid(view).map((cell, index) =>
              cell === null ? (
                <span key={index} />
              ) : (
                <button
                  key={index}
                  type="button"
                  data-day={cell}
                  aria-label={`${toPersianDigits(cell)} ${JALALI_MONTH_NAMES[view.jm - 1]} ${toPersianDigits(view.jy)}`}
                  aria-pressed={
                    selected?.jy === view.jy &&
                    selected.jm === view.jm &&
                    selected.jd === cell
                  }
                  onClick={() => {
                    onChange(formatJalaliIso({ ...view, jd: cell }));
                    setOpen(false);
                  }}
                  className={cn(
                    "rounded-lg py-1.5 text-sm transition",
                    selected?.jy === view.jy &&
                      selected.jm === view.jm &&
                      selected.jd === cell
                      ? "bg-brand text-white"
                      : "hover:bg-page-tint",
                  )}
                  data-numeric
                >
                  {toPersianDigits(cell)}
                </button>
              ),
            )}
          </div>

          <footer className="border-line mt-3 flex items-center justify-between border-t pt-2">
            <button
              type="button"
              className="text-brand text-xs hover:underline"
              onClick={() => {
                const today = todayJalali();
                onChange(formatJalaliIso(today));
                setOpen(false);
              }}
            >
              امروز
            </button>

            {value !== "" && (
              <button
                type="button"
                className="text-ink-muted flex items-center gap-1 text-xs hover:text-red-600"
                onClick={() => {
                  onChange("");
                  setOpen(false);
                }}
              >
                <IconClose className="size-3.5" />
                پاک کردن
              </button>
            )}
          </footer>
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  );
}

function shiftMonth({ jy, jm }: JalaliDate, delta: number): JalaliDate {
  let nextYear = jy;
  let nextMonth = jm + delta;

  if (nextMonth < 1) {
    nextMonth = 12;
    nextYear -= 1;
  } else if (nextMonth > 12) {
    nextMonth = 1;
    nextYear += 1;
  }

  return { jy: nextYear, jm: nextMonth, jd: 1 };
}

/** خانه‌های تقویم ماه، با `null` برای جاهای خالی پیش از روز اول. */
function buildMonthGrid({ jy, jm }: JalaliDate): (number | null)[] {
  const firstWeekday = jalaliWeekday(jy, jm, 1);
  const length = jalaliMonthLength(jy, jm);

  const cells: (number | null)[] = Array.from({ length: firstWeekday }, () => null);
  for (let day = 1; day <= length; day += 1) cells.push(day);

  return cells;
}
