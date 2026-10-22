"use client";

import { useState, type ReactNode } from "react";

import { PriceRange } from "@/components/shop/filters/price-range";
import {
  IconBox,
  IconCheck,
  IconCheque,
  IconChevronDown,
  IconClock,
  IconGrid,
  IconSearch,
  IconTag,
  IconWallet,
} from "@/components/shop/icons";
import type { ListFacets, ListFilters } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { normalizeSearch, toPersianDigits } from "@/lib/format";

export type FilterToggle = "in_stock" | "discounted" | "cheque";

export interface FilterConfig {
  price?: boolean;
  category?: boolean;
  brand?: boolean;
  days?: boolean;
  toggles?: FilterToggle[];
}

/**
 * بدنهٔ فیلترها — همین یکی هم ستون کناری دسکتاپ است و هم برگهٔ پایین گوشی.
 *
 * هر بخش فقط وقتی می‌آید که **چیزی برای انتخاب** داشته باشد: دسته‌ای که
 * همه‌اش یکی است، یا برندی که هیچ کالایی ندارد، فیلتر نیست، شلوغی است.
 *
 * عددها کنار هر گزینه همان فست‌های سرورند: با فیلترهای دیگر شمرده شده‌اند،
 * پس مشتری پیش از زدن می‌داند چند کالا می‌ماند و به نتیجهٔ صفر نمی‌رسد.
 */
export function FilterPanel({
  facets,
  filters,
  change,
  config,
}: {
  facets: ListFacets | undefined;
  filters: ListFilters;
  change: (patch: Partial<ListFilters>) => void;
  config: FilterConfig;
}) {
  if (facets === undefined) {
    return (
      <div aria-hidden className="space-y-5 p-1">
        <div className="skeleton h-24 rounded-2xl" />
        <div className="skeleton h-32 rounded-2xl" />
        <div className="skeleton h-20 rounded-2xl" />
      </div>
    );
  }

  const toggles = config.toggles ?? [];
  const showCategories = config.category === true && facets.categories.length > 1;
  const showBrands = config.brand === true && facets.brands.length > 1;
  const showDays = config.days === true && facets.days.length > 1;

  return (
    <div className="divide-line/70 divide-y">
      {config.price === true && facets.price !== null && (
        <Section
          icon={<IconTag />}
          title="بازهٔ قیمت"
          onClear={
            filters.minRial !== undefined || filters.maxRial !== undefined
              ? () => change({ minRial: undefined, maxRial: undefined })
              : undefined
          }
        >
          <PriceRange
            facet={facets.price}
            min={filters.minRial}
            max={filters.maxRial}
            onChange={(minRial, maxRial) => change({ minRial, maxRial })}
          />
        </Section>
      )}

      {toggles.length > 0 && (
        <Section icon={<IconCheck />} title="نمایش">
          <div className="space-y-1.5">
            {toggles.map((key) => (
              <ToggleRow
                key={key}
                {...TOGGLES[key]}
                count={facets.counts[key]}
                checked={toggleValue(filters, key)}
                onChange={(next) => change(togglePatch(key, next))}
              />
            ))}
          </div>
        </Section>
      )}

      {showDays && (
        <Section
          icon={<IconClock />}
          title="حداقل مدت چک"
          onClear={filters.minDays ? () => change({ minDays: undefined }) : undefined}
        >
          <DaysPicker
            options={facets.days}
            value={filters.minDays}
            onChange={(minDays) => change({ minDays })}
          />
        </Section>
      )}

      {showCategories && (
        <Section
          icon={<IconGrid />}
          title="دسته"
          onClear={filters.category ? () => change({ category: undefined }) : undefined}
        >
          <CategoryList
            options={facets.categories}
            value={filters.category}
            onChange={(category) => change({ category })}
          />
        </Section>
      )}

      {showBrands && (
        <Section
          icon={<IconBox />}
          title="برند"
          onClear={filters.brands.length > 0 ? () => change({ brands: [] }) : undefined}
        >
          <OptionDropdown
            options={facets.brands.map((one) => ({
              value: one.name,
              label: one.name,
              count: one.count,
            }))}
            value={filters.brands}
            onChange={(brands) => change({ brands })}
            allLabel="همهٔ برندها"
            searchLabel="جستجوی برند"
          />
        </Section>
      )}
    </div>
  );
}

const TOGGLES: Record<FilterToggle, { label: string; icon: ReactNode }> = {
  in_stock: { label: "فقط کالاهای موجود", icon: <IconBox className="size-4" /> },
  discounted: { label: "فقط تخفیف‌دار", icon: <IconWallet className="size-4" /> },
  cheque: { label: "قابل خرید اعتباری", icon: <IconCheque className="size-4" /> },
};

function toggleValue(filters: ListFilters, key: FilterToggle): boolean {
  return key === "in_stock"
    ? filters.inStock
    : key === "discounted"
      ? filters.discounted
      : filters.cheque;
}

function togglePatch(key: FilterToggle, next: boolean): Partial<ListFilters> {
  return key === "in_stock"
    ? { inStock: next }
    : key === "discounted"
      ? { discounted: next }
      : { cheque: next };
}

/* ─── قطعه‌ها ─────────────────────────────────────────────────────── */

export function Section({
  icon,
  title,
  onClear,
  children,
}: {
  icon: ReactNode;
  title: string;
  onClear?: () => void;
  children: ReactNode;
}) {
  return (
    <section className="space-y-3 py-4 first:pt-1 last:pb-1">
      <header className="flex items-center gap-2">
        <span className="bg-brand-tint text-brand-fg grid size-7 place-items-center rounded-lg [&>svg]:size-4">
          {icon}
        </span>
        <h3 className="flex-1 text-sm font-bold">{title}</h3>
        {onClear !== undefined && (
          <button
            type="button"
            onClick={onClear}
            className="text-ink-muted hover:text-brand-fg text-[11px] underline-offset-4 transition hover:underline"
          >
            حذف
          </button>
        )}
      </header>
      {children}
    </section>
  );
}

/** ردیف کلید: آیکون، عنوان، تعداد و کلید لغزان. */
function ToggleRow({
  label,
  icon,
  count,
  checked,
  onChange,
}: {
  label: string;
  icon: ReactNode;
  count: number;
  checked: boolean;
  onChange: (next: boolean) => void;
}) {
  const empty = count === 0 && !checked;

  return (
    <button
      type="button"
      role="switch"
      aria-checked={checked}
      disabled={empty}
      onClick={() => onChange(!checked)}
      className={cn(
        "flex w-full items-center gap-2.5 rounded-2xl px-2.5 py-2 text-start text-sm transition duration-200 disabled:opacity-45",
        checked ? "bg-brand-tint" : "hover:bg-page-tint",
      )}
    >
      <span
        className={cn("transition-colors", checked ? "text-brand-fg" : "text-ink-muted")}
      >
        {icon}
      </span>
      <span className={cn("flex-1", checked && "text-brand-fg font-medium")}>
        {label}
      </span>
      <span className="text-ink-muted text-[11px] tabular-nums" data-numeric>
        {toPersianDigits(count)}
      </span>
      <span
        aria-hidden
        className={cn(
          "relative h-5 w-9 shrink-0 rounded-full transition-colors duration-300",
          checked ? "bg-brand" : "bg-line",
        )}
      >
        <span
          className={cn(
            "absolute top-0.5 size-4 rounded-full bg-white shadow transition-all duration-300 ease-[cubic-bezier(0.34,1.56,0.64,1)]",
            // راست‌به‌چپ: خاموش سمت راست، روشن سمت چپ
            checked ? "end-[1.125rem]" : "end-0.5",
          )}
        />
      </span>
    </button>
  );
}

/**
 * دسته‌ها با **نوار نسبت** پشت هر ردیف: پهنای نوار سهم آن دسته از نتیجه است،
 * پس بزرگی هر دسته در یک نگاه دیده می‌شود. انتخاب تکی است.
 */
function CategoryList({
  options,
  value,
  onChange,
}: {
  options: ListFacets["categories"];
  value: string | undefined;
  onChange: (slug: string | undefined) => void;
}) {
  const [all, setAll] = useState(false);
  const peak = Math.max(1, ...options.map((one) => one.count));
  const shown = all ? options : options.slice(0, 6);

  return (
    <div className="space-y-1">
      <ul className="space-y-1" role="radiogroup" aria-label="دسته">
        {shown.map((one, index) => {
          const on = value === one.slug;

          return (
            <li key={one.slug}>
              <button
                type="button"
                role="radio"
                aria-checked={on}
                onClick={() => onChange(on ? undefined : one.slug)}
                className={cn(
                  "group relative flex w-full items-center gap-2 overflow-hidden rounded-xl px-2.5 py-2 text-start text-sm transition",
                  on
                    ? "ring-brand/40 text-brand-fg font-medium ring-1"
                    : "hover:bg-page-tint",
                )}
              >
                <span
                  aria-hidden
                  className={cn(
                    "bar-grow-x absolute inset-y-0 start-0 rounded-xl transition-colors duration-300",
                    on ? "bg-brand/15" : "bg-brand/[0.06] group-hover:bg-brand/10",
                  )}
                  style={{
                    width: `${Math.max(8, (one.count / peak) * 100)}%`,
                    animationDelay: `${index * 40}ms`,
                  }}
                />
                <span
                  aria-hidden
                  className={cn(
                    "relative grid size-4 shrink-0 place-items-center rounded-full border-2 transition",
                    on ? "border-brand bg-brand text-white" : "border-line",
                  )}
                >
                  {on && <IconCheck className="size-2.5" />}
                </span>
                <span className="relative min-w-0 flex-1 truncate">{one.name}</span>
                <span
                  className="text-ink-muted relative text-[11px] tabular-nums"
                  data-numeric
                >
                  {toPersianDigits(one.count)}
                </span>
              </button>
            </li>
          );
        })}
      </ul>

      {options.length > 6 && (
        <button
          type="button"
          onClick={() => setAll((old) => !old)}
          className="text-brand-fg px-2.5 py-1 text-xs font-medium"
        >
          {all ? "کمتر" : `همهٔ ${toPersianDigits(options.length)} دسته`}
        </button>
      )}
    </div>
  );
}

export interface DropdownOption {
  value: string;
  label: string;
  count?: number;
}

/**
 * گزینه‌ها **زیر هم و بازوبسته‌شو** — برند، و مشخصه‌های دسته، همه با همین.
 *
 * بسته که باشد فقط یک ردیف است با انتخاب‌ها (یا «همه»)؛ باز که شود فهرست
 * عمودی با تیک، تعداد و جستجو (وقتی گزینه زیاد است) می‌آید و با «تأیید»
 * دوباره بسته می‌شود. تعداد گزینه‌ها هرچه باشد، ستون فیلتر بلند نمی‌شود.
 * `multiple={false}`: فقط یک گزینه؛ زدن روی گزینهٔ دیگر جایش را می‌گیرد و
 * فهرست بسته می‌شود.
 */
export function OptionDropdown({
  options,
  value,
  onChange,
  multiple = true,
  allLabel = "همه",
  searchLabel = "جستجو",
}: {
  options: DropdownOption[];
  value: string[];
  onChange: (next: string[]) => void;
  multiple?: boolean;
  allLabel?: string;
  searchLabel?: string;
}) {
  const [open, setOpen] = useState(false);
  const [term, setTerm] = useState("");
  const clean = normalizeSearch(term);
  const shown =
    clean === ""
      ? options
      : options.filter((one) => normalizeSearch(one.label).includes(clean));
  const labelOf = (key: string) => options.find((one) => one.value === key)?.label ?? key;

  const summary =
    value.length === 0
      ? allLabel
      : value.length <= 2
        ? value.map(labelOf).join("، ")
        : `${value.slice(0, 2).map(labelOf).join("، ")} و ${toPersianDigits(value.length - 2)} مورد دیگر`;

  return (
    <div className="ring-line/70 bg-surface overflow-hidden rounded-2xl ring-1">
      <button
        type="button"
        aria-expanded={open}
        onClick={() => setOpen((old) => !old)}
        className="hover:bg-page-tint flex w-full items-center gap-2 px-3 py-2.5 text-start text-sm transition"
      >
        <span
          className={cn(
            "min-w-0 flex-1 truncate",
            value.length > 0 ? "text-brand-fg font-semibold" : "text-ink-muted",
          )}
        >
          {summary}
        </span>
        {value.length > 0 && (
          <span
            className="bg-brand rounded-full px-1.5 text-[10px] text-white tabular-nums"
            data-numeric
          >
            {toPersianDigits(value.length)}
          </span>
        )}
        <IconChevronDown
          className={cn(
            "text-ink-muted size-4 shrink-0 transition-transform duration-300",
            open && "rotate-180",
          )}
        />
      </button>

      {/* باز و بسته شدن نرم با ترفند grid-rows (ارتفاع خودکار) */}
      <div
        className={cn(
          "grid transition-[grid-template-rows] duration-300 ease-out",
          open ? "grid-rows-[1fr]" : "grid-rows-[0fr]",
        )}
      >
        <div className="min-h-0 overflow-hidden">
          <div className="border-line/70 space-y-2 border-t p-2">
            {options.length > 6 && (
              <label className="bg-page-tint/70 flex items-center gap-2 rounded-xl px-3">
                <IconSearch className="text-ink-muted size-4 shrink-0" />
                <input
                  value={term}
                  onChange={(event) => setTerm(event.target.value)}
                  placeholder={searchLabel}
                  tabIndex={open ? 0 : -1}
                  className="h-9 min-w-0 flex-1 bg-transparent text-xs outline-none"
                />
              </label>
            )}

            <ul className="space-y-0.5">
              {shown.map((one) => {
                const on = value.includes(one.value);

                return (
                  <li key={one.value}>
                    <button
                      type="button"
                      role={multiple ? "checkbox" : "radio"}
                      aria-checked={on}
                      tabIndex={open ? 0 : -1}
                      onClick={() => {
                        if (!multiple) {
                          onChange(on ? [] : [one.value]);
                          setOpen(false);
                          return;
                        }
                        onChange(
                          on
                            ? value.filter((key) => key !== one.value)
                            : [...value, one.value],
                        );
                      }}
                      className={cn(
                        "flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-start text-sm transition",
                        on
                          ? "bg-brand-tint text-brand-fg font-medium"
                          : "hover:bg-page-tint",
                      )}
                    >
                      <span
                        aria-hidden
                        className={cn(
                          "grid size-4.5 shrink-0 place-items-center ring-1 transition",
                          multiple ? "rounded-md" : "rounded-full",
                          on ? "bg-brand ring-brand text-white" : "ring-line bg-surface",
                        )}
                      >
                        {on && <IconCheck className="size-3" />}
                      </span>
                      <span className="min-w-0 flex-1 truncate">{one.label}</span>
                      {one.count !== undefined && (
                        <span
                          className="text-ink-muted text-[11px] tabular-nums"
                          data-numeric
                        >
                          {toPersianDigits(one.count)}
                        </span>
                      )}
                    </button>
                  </li>
                );
              })}
              {shown.length === 0 && (
                <li className="text-ink-muted px-2.5 py-2 text-xs">موردی پیدا نشد.</li>
              )}
            </ul>

            <button
              type="button"
              tabIndex={open ? 0 : -1}
              onClick={() => {
                setOpen(false);
                setTerm("");
              }}
              className="btn-brand w-full rounded-xl py-2 text-xs font-bold"
            >
              تأیید
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}

/**
 * حداقل مدت چک به شکل **خط زمان**: هر ماه یک ایستگاه؛ با انتخاب یک ماه، خط
 * تا آنجا پر می‌شود و ایستگاه‌های بعدی (مدت‌های بلندتر) هم روشن می‌مانند،
 * چون «دست‌کم ۲ ماه» یعنی ۲ ماه و بیشتر. زیر هر ایستگاه تعداد کالا.
 */
function DaysPicker({
  options,
  value,
  onChange,
}: {
  options: ListFacets["days"];
  value: number | undefined;
  onChange: (days: number | undefined) => void;
}) {
  const selected = options.findIndex((one) => one.days === value);
  // سهم پیش از ایستگاه انتخابی؛ خط از آنجا تا انتهای مدت‌های بلندتر پر است.
  const from = selected === -1 ? 1 : selected / Math.max(1, options.length - 1);

  return (
    <div className="px-2 pt-1">
      <div className="relative">
        <span className="bg-line absolute inset-x-[14px] top-3 h-1 rounded-full" />
        <span
          className="bg-brand absolute end-[14px] top-3 h-1 rounded-full transition-[width] duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
          style={{ width: `calc((100% - 28px) * ${1 - from})` }}
        />

        <ol className="relative flex justify-between">
          {options.map((one, index) => {
            const on = selected !== -1 && index >= selected;
            const exact = index === selected;

            return (
              <li key={one.days} className="flex flex-col items-center gap-1">
                <button
                  type="button"
                  aria-pressed={exact}
                  aria-label={`دست‌کم ${toPersianDigits(one.days / 30)} ماه، ${toPersianDigits(one.count)} کالا`}
                  onClick={() => onChange(exact ? undefined : one.days)}
                  className={cn(
                    "grid size-7 place-items-center rounded-full text-[11px] font-bold transition duration-300",
                    exact
                      ? "btn-brand scale-110"
                      : on
                        ? "bg-brand-tint text-brand-fg ring-brand/40 ring-1"
                        : "bg-surface ring-line text-ink-muted hover:ring-brand/40 ring-1",
                  )}
                >
                  {toPersianDigits(one.days / 30)}
                </button>
                <span
                  className="text-ink-muted text-[10px] whitespace-nowrap tabular-nums"
                  data-numeric
                >
                  {toPersianDigits(one.count)}
                  {options.length <= 6 && " کالا"}
                </span>
              </li>
            );
          })}
        </ol>
      </div>
      <p className="text-ink-muted mt-1.5 text-center text-[10px]">عدد روی دایره: ماه</p>
    </div>
  );
}
