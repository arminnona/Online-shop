"use client";

import Link from "next/link";
import { useState } from "react";

import { IconChevronDown, IconClock, IconFilter } from "@/components/shop/icons";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { JalaliDatePicker } from "@/components/ui/jalali-date-picker";
import { useCheques } from "@/lib/api/cheques";
import { useCustomerGroups } from "@/lib/api/customers";
import type { Option, OrderFilterValues } from "@/lib/api/orders";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";

/**
 * فیلترهای فهرست سفارش‌ها و کانبان.
 *
 * یک ردیف **همیشه‌پیدا** دارد (جستجو، مرحله، سه برچسب پرکاربرد صبح اول
 * وقت) و یک بخش **«فیلترهای بیشتر»** که باز می‌شود: پرداخت، گروه، شهر،
 * بازهٔ تاریخ، مبلغ، یادداشت مشتری و ترتیب. تعداد فیلترهای فعال روی
 * دکمه می‌نشیند تا بخش بسته هم دروغ نگوید.
 *
 * مبلغ‌ها **تومان** تایپ می‌شوند و ریال به سرور می‌روند (قرارداد
 * سامانه). در کانبان مرحله و ترتیب معنا ندارد (خود ستون‌ها مرحله‌اند و
 * صف قدیمی‌ترین‌اول است) و پنهان می‌شوند.
 */
export function OrderFilterPanel({
  filters,
  onChange,
  view,
  stages,
}: {
  filters: OrderFilterValues;
  onChange: (next: OrderFilterValues) => void;
  view: "list" | "board";
  stages: Option[];
}) {
  const groups = useCustomerGroups();
  const [open, setOpen] = useState(() => advancedCount(filters, view) > 0);

  const set = <K extends keyof OrderFilterValues>(key: K, value: OrderFilterValues[K]) =>
    onChange({ ...filters, [key]: value === "" ? undefined : value });

  const active = advancedCount(filters, view);
  const anything = active > 0 || hasQuick(filters, view);

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-3">
        <input
          className={inputClass + " max-w-xs"}
          placeholder="شماره سفارش، نام یا موبایل…"
          aria-label="جستجوی سفارش"
          value={filters.q ?? ""}
          onChange={(event) => set("q", event.target.value)}
        />

        {view === "list" && (
          <select
            className={inputClass + " max-w-[12rem]"}
            aria-label="مرحله سفارش"
            value={filters.stage ?? ""}
            onChange={(event) => set("stage", event.target.value)}
          >
            <option value="">همه مرحله‌ها</option>
            {stages.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </select>
        )}

        <Check
          label="معوق"
          checked={filters.overdue === true}
          onChange={(on) => set("overdue", on || undefined)}
        />
        <Check
          label="چک نقد نشده"
          checked={filters.uncleared_cheque === true}
          onChange={(on) => set("uncleared_cheque", on || undefined)}
        />
        <Check
          label="در انتظار تسویه چک"
          checked={filters.awaiting_cheque_settlement === true}
          onChange={(on) => set("awaiting_cheque_settlement", on || undefined)}
        />

        <Button
          variant="secondary"
          size="sm"
          aria-expanded={open}
          onClick={() => setOpen((value) => !value)}
        >
          <IconFilter className="size-4" />
          فیلترهای بیشتر
          {active > 0 && <Badge tone="brand">{toPersianDigits(active)}</Badge>}
          <IconChevronDown
            className={cn("size-3 transition-transform", open && "rotate-180")}
          />
        </Button>

        <ChequeDeskButton />

        {anything && (
          <Button variant="ghost" size="sm" onClick={() => onChange({})}>
            پاک کردن فیلترها
          </Button>
        )}
      </div>

      {open && (
        <div className="plain-surface grid gap-4 rounded-2xl p-4 sm:grid-cols-2 lg:grid-cols-4">
          <Field label="وضعیت پرداخت">
            {(props) => (
              <select
                {...props}
                className={inputClass}
                value={filters.payment_state ?? ""}
                onChange={(event) =>
                  set(
                    "payment_state",
                    event.target.value as OrderFilterValues["payment_state"],
                  )
                }
              >
                <option value="">همه</option>
                <option value="unpaid">هیچ پرداختی نشده</option>
                <option value="partial">بخشی پرداخت شده</option>
                <option value="outstanding">دارای مانده (بدهکار)</option>
                <option value="paid">تسویه کامل</option>
              </select>
            )}
          </Field>

          <Field label="نوع سفارش">
            {(props) => (
              <select
                {...props}
                className={inputClass}
                value={filters.payment_mode ?? ""}
                onChange={(event) =>
                  set(
                    "payment_mode",
                    event.target.value as OrderFilterValues["payment_mode"],
                  )
                }
              >
                <option value="">نقدی و چکی</option>
                <option value="cash">فقط نقدی</option>
                <option value="cheque">فقط چکی</option>
              </select>
            )}
          </Field>

          <Field label="گروه مشتری">
            {(props) => (
              <select
                {...props}
                className={inputClass}
                value={filters.group_id ?? ""}
                onChange={(event) =>
                  set(
                    "group_id",
                    event.target.value === "" ? undefined : Number(event.target.value),
                  )
                }
              >
                <option value="">همه گروه‌ها</option>
                {(groups.data ?? []).map((group) => (
                  <option key={group.id} value={group.id}>
                    {group.name}
                  </option>
                ))}
              </select>
            )}
          </Field>

          {view === "list" && (
            <Field label="ترتیب">
              {(props) => (
                <select
                  {...props}
                  className={inputClass}
                  value={filters.sort ?? ""}
                  onChange={(event) =>
                    set("sort", event.target.value as OrderFilterValues["sort"])
                  }
                >
                  <option value="">تازه‌ترین</option>
                  <option value="oldest">قدیمی‌ترین</option>
                  <option value="total_desc">بیشترین مبلغ</option>
                  <option value="total_asc">کمترین مبلغ</option>
                </select>
              )}
            </Field>
          )}

          <Field label="استان ارسال">
            {(props) => (
              <input
                {...props}
                className={inputClass}
                value={filters.province ?? ""}
                onChange={(event) => set("province", event.target.value)}
              />
            )}
          </Field>

          <Field label="شهر ارسال">
            {(props) => (
              <input
                {...props}
                className={inputClass}
                value={filters.city ?? ""}
                onChange={(event) => set("city", event.target.value)}
              />
            )}
          </Field>

          <Field label="ثبت از تاریخ">
            {(props) => (
              <JalaliDatePicker
                {...props}
                value={filters.from ?? ""}
                onChange={(value) => set("from", value)}
              />
            )}
          </Field>

          <Field label="ثبت تا تاریخ">
            {(props) => (
              <JalaliDatePicker
                {...props}
                value={filters.to ?? ""}
                onChange={(value) => set("to", value)}
              />
            )}
          </Field>

          <Field label="حداقل مبلغ (تومان)">
            {(props) => (
              <TomanInput
                {...props}
                rial={filters.min_total_rial}
                onChange={(value) => set("min_total_rial", value)}
              />
            )}
          </Field>

          <Field label="حداکثر مبلغ (تومان)">
            {(props) => (
              <TomanInput
                {...props}
                rial={filters.max_total_rial}
                onChange={(value) => set("max_total_rial", value)}
              />
            )}
          </Field>

          <div className="flex items-end">
            <Check
              label="فقط سفارش‌های دارای یادداشت مشتری"
              checked={filters.has_note === true}
              onChange={(on) => set("has_note", on || undefined)}
            />
          </div>
        </div>
      )}
    </div>
  );
}

function Check({
  label,
  checked,
  onChange,
}: {
  label: string;
  checked: boolean;
  onChange: (on: boolean) => void;
}) {
  return (
    <label className="flex items-center gap-2 text-sm">
      <input
        type="checkbox"
        checked={checked}
        onChange={(event) => onChange(event.target.checked)}
      />
      {label}
    </label>
  );
}

/**
 * مبلغ به تومان؛ تایپ در پیش‌نویس محلی می‌ماند و با خروج از فیلد ثبت
 * می‌شود (همان الگوی تنظیم‌ها) تا میانهٔ تایپ، فهرست پرش نکند.
 */
function TomanInput({
  rial,
  onChange,
  ...rest
}: {
  rial: number | undefined;
  onChange: (rial: number | undefined) => void;
  id: string;
  "aria-invalid": boolean;
  "aria-describedby"?: string;
}) {
  const [draft, setDraft] = useState<string | null>(null);

  const shown = draft ?? (rial === undefined ? "" : String(rial / 10));

  const commit = () => {
    if (draft === null) return;

    const digits = toEnglishDigits(draft).replace(/[^\d]/g, "");
    onChange(digits === "" ? undefined : Number(digits) * 10);
    setDraft(null);
  };

  return (
    <input
      {...rest}
      inputMode="numeric"
      className={inputClass}
      value={shown}
      onChange={(event) => setDraft(event.target.value)}
      onBlur={commit}
      onKeyDown={(event) => event.key === "Enter" && commit()}
    />
  );
}

/** تعداد فیلترهای فعالِ بخش «بیشتر». */
function advancedCount(filters: OrderFilterValues, view: "list" | "board"): number {
  const keys: (keyof OrderFilterValues)[] = [
    "payment_state",
    "payment_mode",
    "group_id",
    "province",
    "city",
    "from",
    "to",
    "min_total_rial",
    "max_total_rial",
    "has_note",
    ...(view === "list" ? (["sort"] as const) : []),
  ];

  return keys.filter((key) => {
    const value = filters[key];
    return value !== undefined && value !== "" && value !== false;
  }).length;
}

function hasQuick(filters: OrderFilterValues, view: "list" | "board"): boolean {
  return (
    (filters.q ?? "") !== "" ||
    (view === "list" && (filters.stage ?? "") !== "") ||
    filters.overdue === true ||
    filters.uncleared_cheque === true ||
    filters.awaiting_cheque_settlement === true
  );
}

/**
 * میانبر «میز چک»، کنار «فیلترهای بیشتر».
 *
 * سفارش تحویل‌شده‌ای که فقط منتظر پاس شدن چک است از تخته کنار رفته و
 * اینجا (و در میز چک) دنبال می‌شود. عدد = چک‌های نقدنشده؛ نقطه قرمز =
 * معوق دارد.
 */
function ChequeDeskButton() {
  const { can } = useAuth();
  const cheques = useCheques("all", "", 1, can("payments.view"));
  const summary = cheques.data?.meta.summary;

  if (!can("payments.view")) {
    return null;
  }

  const total = summary?.all.count ?? 0;
  const overdue = summary?.overdue.count ?? 0;

  return (
    <Button asChild variant="secondary" size="sm">
      <Link href="/admin/cheques">
        <IconClock className="size-4" />
        میز چک
        {total > 0 && (
          <Badge tone={overdue > 0 ? "danger" : "brand"}>{toPersianDigits(total)}</Badge>
        )}
      </Link>
    </Button>
  );
}
