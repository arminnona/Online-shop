"use client";

import { useState } from "react";

import { ChequeBaseFields, chequeBaseError } from "@/components/admin/cheque-base-fields";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { MoneyInput } from "@/components/ui/money-input";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import {
  useSavePricing,
  usePricing,
  type ChequeTier,
  type DiscountType,
  type FestivalInput,
  type GroupPricing,
  type PriceTier,
  type PriceableType,
  type PricingDocument,
  type PurchaseLimit,
} from "@/lib/api/pricing";
import { formatJalaliDate, formatNumber, toEnglishDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * فرم قیمت و سقف یک کالا — **یک صفحه**، نه مرحله‌ای.
 *
 * ساختار: قیمت پایه بالا، بعد یک بخش برای هر گروه مشتری (پله‌ها + سقف +
 * پیش‌نمایش محاسبه‌شده)، بعد جشنواره، و پایین تاریخچه.
 *
 * پیش‌نمایش از پاسخ سرور می‌آید و نه محاسبه سمت فرانت: قاعده SPEC بخش ۶
 * یک جا می‌ماند. دو نسخه از آن قاعده، اولین جایی که یکی عوض شود، دو
 * عدد مختلف به ادمین و مشتری نشان می‌داد.
 *
 * @see docs/SPEC.md بخش ۶ و ۷ و ۸
 */
export function PricingForm({
  type,
  itemId,
  onClose,
}: {
  type: PriceableType;
  itemId: number;
  onClose: () => void;
}) {
  const document = usePricing(type, itemId);

  if (document.isLoading || document.data === undefined) {
    return (
      <Modal open title="قیمت و سقف" size="xl" onClose={onClose}>
        <LoadingBlock />
      </Modal>
    );
  }

  return <PricingFormFields type={type} document={document.data} onClose={onClose} />;
}

interface FormState {
  base_price_rial: number | null;
  credit_cap_per_unit_rial: number | null;
  base_cheque_price_rial: number | null;
  base_cheque_max_days: number | null;
  tiers: Record<number, PriceTier[]>;
  chequeTiers: Record<number, ChequeTier[]>;
  limits: Record<number, PurchaseLimit>;
  festival: FestivalInput | null;
}

/** ردیف سقف خالی؛ هر فیلد null یعنی بدون محدودیت. */
const EMPTY_LIMIT: PurchaseLimit = {
  min_qty: null,
  max_per_order: null,
  max_per_month: null,
  step: null,
};

/**
 * فرم، با مقدار اولیه از داده بارگذاری‌شده.
 *
 * جدا از کامپوننت بیرونی است تا `useState` بتواند از همان ابتدا با
 * داده واقعی ساخته شود. اگر یک کامپوننت بود، مقدار اولیه با `useEffect`
 * ریخته می‌شد — که هم یک رندر اضافه دارد و هم قاعده
 * `react-hooks/set-state-in-effect` را می‌شکند.
 */
function PricingFormFields({
  type,
  document,
  onClose,
}: {
  type: PriceableType;
  document: PricingDocument;
  onClose: () => void;
}) {
  const save = useSavePricing(type, document.id);

  const [state, setState] = useState<FormState>(() => ({
    base_price_rial: document.base_price_rial,
    credit_cap_per_unit_rial: document.credit_cap_per_unit_rial,
    base_cheque_price_rial: document.base_cheque_price_rial ?? null,
    base_cheque_max_days: document.base_cheque_max_days ?? null,
    tiers: Object.fromEntries(
      document.groups.map((group) => [group.group_id, group.rows]),
    ),
    chequeTiers: Object.fromEntries(
      document.groups.map((group) => [group.group_id, group.cheque_rows ?? []]),
    ),
    limits: Object.fromEntries(
      document.groups.map((group) => [group.group_id, group.limit ?? EMPTY_LIMIT]),
    ),
    festival:
      document.festival === null
        ? null
        : {
            discount_type: document.festival.discount_type,
            percent_bp: document.festival.percent_bp,
            amount_rial: document.festival.amount_rial,
            starts_at: document.festival.starts_at,
            ends_at: document.festival.ends_at,
            is_active: document.festival.is_active,
          },
  }));

  const [tried, setTried] = useState(false);
  const basePriceMissing = state.base_price_rial === null || state.base_price_rial <= 0;

  // خطای هر ردیف پله: تعداد مثبت و یکتا، و قیمت مثبت و حداکثر قیمت پایه.
  const tierErrors: Record<number, Record<number, string>> = {};
  let hasTierError = false;
  for (const group of document.groups) {
    const rows = state.tiers[group.group_id] ?? [];
    rows.forEach((row, rowIndex) => {
      let message: string | undefined;
      if (!(row.min_qty > 0)) message = "تعداد پله باید بزرگ‌تر از صفر باشد.";
      else if (rows.some((other, i) => i !== rowIndex && other.min_qty === row.min_qty))
        message = "دو پله نمی‌توانند «از تعداد» یکسان داشته باشند.";
      else if (!(row.price_rial > 0)) message = "قیمت پله باید بزرگ‌تر از صفر باشد.";
      else if (state.base_price_rial !== null && row.price_rial > state.base_price_rial)
        message = "قیمت پله نمی‌تواند از قیمت پایه بیشتر باشد.";

      if (message !== undefined) {
        (tierErrors[group.group_id] ??= {})[rowIndex] = message;
        hasTierError = true;
      }
    });
  }

  // پله چکی: تعداد مثبت و یکتا، قیمت مثبت و مدت ۱ تا ۳۶۵ روز.
  const chequeTierErrors: Record<number, Record<number, string>> = {};
  let hasChequeTierError = false;
  for (const group of document.groups) {
    const rows = state.chequeTiers[group.group_id] ?? [];
    rows.forEach((row, rowIndex) => {
      let message: string | undefined;
      if (!(row.min_qty > 0)) message = "تعداد پله باید بزرگ‌تر از صفر باشد.";
      else if (rows.some((other, i) => i !== rowIndex && other.min_qty === row.min_qty))
        message = "دو پله چکی نمی‌توانند «از تعداد» یکسان داشته باشند.";
      else if (!(row.price_rial > 0)) message = "قیمت پله باید بزرگ‌تر از صفر باشد.";
      else if (!(row.max_cheque_days >= 1 && row.max_cheque_days <= 365))
        message = "حداکثر مدت چک باید بین ۱ تا ۳۶۵ روز باشد.";

      if (message !== undefined) {
        (chequeTierErrors[group.group_id] ??= {})[rowIndex] = message;
        hasChequeTierError = true;
      }
    });
  }

  const chequeBaseProblem = chequeBaseError(
    state.base_cheque_price_rial,
    state.base_cheque_max_days,
  );

  const submit = () => {
    setTried(true);
    // قیمت پایه خالی‌شده را به صفر تبدیل نمی‌کنیم؛ صفر یعنی کالای رایگان.
    if (state.base_price_rial === null || state.base_price_rial <= 0) return;
    if (hasTierError || hasChequeTierError || chequeBaseProblem !== undefined) return;

    save.mutate(
      {
        base_price_rial: state.base_price_rial,
        base_cheque_price_rial: state.base_cheque_price_rial,
        base_cheque_max_days: state.base_cheque_max_days,
        credit_cap_per_unit_rial: state.credit_cap_per_unit_rial,
        groups: document.groups.map((group) => ({
          group_id: group.group_id,
          rows: state.tiers[group.group_id] ?? [],
          cheque_rows: state.chequeTiers[group.group_id] ?? [],
        })),
        festival: state.festival,
        limits: document.groups.map((group) => ({
          group_id: group.group_id,
          ...(state.limits[group.group_id] ?? EMPTY_LIMIT),
        })),
      },
      { onSuccess: onClose },
    );
  };

  return (
    <Modal
      open
      size="xl"
      title={`قیمت و سقف — ${document.name}`}
      description={document.sku}
      onClose={onClose}
      footer={
        <>
          <Button variant="ghost" onClick={onClose}>
            بستن
          </Button>
          <Button loading={save.isPending} onClick={submit}>
            ذخیره
          </Button>
        </>
      }
    >
      <div className="space-y-6">
        {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}

        {tried && (hasTierError || hasChequeTierError) && (
          <Alert tone="error">
            پله‌های قیمتی خطا دارند؛ ردیف‌های مشخص‌شده را اصلاح کنید.
          </Alert>
        )}

        <Field
          label="قیمت نقدی (پایه)"
          required
          hint="قیمت گروه «عمومی» برای تعداد ۱، شامل مالیات. همیشه سقف قیمت است: هیچ گروهی گران‌تر از این نمی‌خرد."
          error={
            tried && basePriceMissing
              ? "قیمت پایه را وارد کنید؛ باید بزرگ‌تر از صفر باشد."
              : fieldError(save.error, "base_price_rial")
          }
        >
          {(props) => (
            <MoneyInput
              {...props}
              valueRial={state.base_price_rial}
              onChangeRial={(rial) =>
                setState((old) => ({ ...old, base_price_rial: rial }))
              }
            />
          )}
        </Field>

        <ChequeBaseFields
          priceRial={state.base_cheque_price_rial}
          days={state.base_cheque_max_days}
          onPriceChange={(rial) =>
            setState((old) => ({ ...old, base_cheque_price_rial: rial }))
          }
          onDaysChange={(days) =>
            setState((old) => ({ ...old, base_cheque_max_days: days }))
          }
          priceError={
            (tried ? chequeBaseProblem : undefined) ??
            fieldError(save.error, "base_cheque_price_rial")
          }
          daysError={fieldError(save.error, "base_cheque_max_days")}
        />

        <Field
          label="سقف اعتبار هر واحد"
          hint="خالی یعنی این کالا اصلاً اعتبار نمی‌دهد — عمدی، نه فراموشی. یک عدد برای همه گروه‌هاست: درصد اعتبار مشتری و سودِ واقعیِ هر سفارش خودشان با قیمت هر گروه کم‌وزیاد می‌شوند."
          error={fieldError(save.error, "credit_cap_per_unit_rial")}
        >
          {(props) => (
            <MoneyInput
              {...props}
              valueRial={state.credit_cap_per_unit_rial}
              onChangeRial={(rial) =>
                setState((old) => ({ ...old, credit_cap_per_unit_rial: rial }))
              }
            />
          )}
        </Field>

        {document.is_tax_exempt === true && (
          <Alert tone="info">
            این کالا معاف از مالیات است، پس قیمت پایه همان مبلغ بدون مالیات است.
          </Alert>
        )}

        <FestivalPanel
          state={state.festival}
          basePriceRial={state.base_price_rial ?? 0}
          running={document.festival?.is_running ?? false}
          error={save.error}
          onChange={(festival) => setState((old) => ({ ...old, festival }))}
        />

        {document.groups.map((group) => (
          <GroupPanel
            key={group.group_id}
            group={group}
            tiers={state.tiers[group.group_id] ?? []}
            limit={state.limits[group.group_id] ?? EMPTY_LIMIT}
            error={save.error}
            index={document.groups.indexOf(group)}
            tierErrors={tried ? (tierErrors[group.group_id] ?? {}) : {}}
            chequeTiers={state.chequeTiers[group.group_id] ?? []}
            chequeTierErrors={tried ? (chequeTierErrors[group.group_id] ?? {}) : {}}
            onChequeTiersChange={(rows) =>
              setState((old) => ({
                ...old,
                chequeTiers: { ...old.chequeTiers, [group.group_id]: rows },
              }))
            }
            onTiersChange={(rows) =>
              setState((old) => ({
                ...old,
                tiers: { ...old.tiers, [group.group_id]: rows },
              }))
            }
            onLimitChange={(limit) =>
              setState((old) => ({
                ...old,
                limits: { ...old.limits, [group.group_id]: limit },
              }))
            }
          />
        ))}

        <HistoryPanel document={document} />
      </div>
    </Modal>
  );
}

/* ─── جشنواره ────────────────────────────────────────────────────────── */

function FestivalPanel({
  state,
  basePriceRial,
  running,
  error,
  onChange,
}: {
  state: FestivalInput | null;
  basePriceRial: number;
  running: boolean;
  error: unknown;
  onChange: (festival: FestivalInput | null) => void;
}) {
  /*
   | قیمت جشنواره همین‌جا محاسبه و نشان داده می‌شود، چون روی قیمت **پایه**
   | می‌نشیند و فرمولش یک تفریق است. بقیه قیمت‌ها از سرور می‌آیند، چون
   | آن‌ها قاعده چندمرحله‌ای SPEC بخش ۶ را دارند.
   */
  const preview =
    state === null
      ? null
      : state.discount_type === "percent"
        ? Math.max(
            0,
            basePriceRial -
              Math.round((basePriceRial * (state.percent_bp ?? 0)) / 10_000),
          )
        : Math.max(0, basePriceRial - (state.amount_rial ?? 0));

  return (
    <section className="plain-surface space-y-4 rounded-2xl p-4">
      <header className="flex flex-wrap items-center gap-2">
        <h2 className="flex-1 font-bold">جشنواره</h2>

        {state !== null && (
          <Badge tone={running ? "success" : "neutral"}>
            {running ? "در جریان" : "در جریان نیست"}
          </Badge>
        )}

        <Button
          variant={state === null ? "secondary" : "ghost"}
          size="sm"
          onClick={() =>
            onChange(
              state === null
                ? {
                    discount_type: "percent",
                    percent_bp: 1000,
                    amount_rial: null,
                    starts_at: null,
                    ends_at: null,
                    is_active: true,
                  }
                : null,
            )
          }
        >
          {state === null ? "افزودن جشنواره" : "حذف جشنواره"}
        </Button>
      </header>

      {state === null ? (
        <p className="text-ink-muted text-sm">
          این کالا جشنواره ندارد. تخفیف جشنواره همیشه از قیمت پایه حساب می‌شود، نه از قیمت
          گروه.
        </p>
      ) : (
        <>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="نوع تخفیف" error={fieldError(error, "festival.discount_type")}>
              {(props) => (
                <select
                  {...props}
                  className={inputClass}
                  value={state.discount_type}
                  onChange={(event) => {
                    const discountType = event.target.value as DiscountType;

                    // ستون نوع دیگر پاک می‌شود، وگرنه قاعده دیتابیس ردش می‌کند.
                    onChange({
                      ...state,
                      discount_type: discountType,
                      percent_bp:
                        discountType === "percent" ? (state.percent_bp ?? 1000) : null,
                      amount_rial:
                        discountType === "fixed" ? (state.amount_rial ?? 0) : null,
                    });
                  }}
                >
                  <option value="percent">درصدی</option>
                  <option value="fixed">مبلغ ثابت</option>
                </select>
              )}
            </Field>

            {state.discount_type === "percent" ? (
              <Field
                label="درصد تخفیف"
                hint="از قیمت پایه"
                error={fieldError(error, "festival.percent_bp")}
              >
                {(props) => (
                  <div className="relative">
                    <input
                      {...props}
                      type="number"
                      min={0}
                      max={100}
                      step="0.01"
                      dir="ltr"
                      className={inputClass + " pe-10"}
                      value={state.percent_bp === null ? "" : state.percent_bp / 100}
                      onChange={(event) =>
                        onChange({
                          ...state,
                          percent_bp:
                            event.target.value === ""
                              ? null
                              : Math.round(Number(event.target.value) * 100),
                        })
                      }
                    />
                    <span className="text-ink-muted pointer-events-none absolute inset-y-0 end-3 flex items-center text-xs">
                      ٪
                    </span>
                  </div>
                )}
              </Field>
            ) : (
              <Field label="مبلغ تخفیف" error={fieldError(error, "festival.amount_rial")}>
                {(props) => (
                  <MoneyInput
                    {...props}
                    valueRial={state.amount_rial}
                    onChangeRial={(rial) => onChange({ ...state, amount_rial: rial })}
                  />
                )}
              </Field>
            )}
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field
              label="شروع"
              hint="خالی یعنی از همین حالا"
              error={fieldError(error, "festival.starts_at")}
            >
              {(props) => (
                <input
                  {...props}
                  type="date"
                  dir="ltr"
                  className={inputClass}
                  value={state.starts_at?.slice(0, 10) ?? ""}
                  onChange={(event) =>
                    onChange({
                      ...state,
                      starts_at: event.target.value === "" ? null : event.target.value,
                    })
                  }
                />
              )}
            </Field>

            <Field
              label="پایان"
              hint="خالی یعنی بدون پایان؛ با تاریخ، در فروشگاه شمارش معکوس نشان داده می‌شود"
              error={fieldError(error, "festival.ends_at")}
            >
              {(props) => (
                <input
                  {...props}
                  type="date"
                  dir="ltr"
                  className={inputClass}
                  value={state.ends_at?.slice(0, 10) ?? ""}
                  onChange={(event) =>
                    onChange({
                      ...state,
                      ends_at: event.target.value === "" ? null : event.target.value,
                    })
                  }
                />
              )}
            </Field>
          </div>

          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              className="size-4 accent-current"
              checked={state.is_active}
              onChange={(event) =>
                onChange({ ...state, is_active: event.target.checked })
              }
            />
            فعال باشد
          </label>

          {preview !== null && (
            <p className="text-ink-muted text-sm">
              قیمت جشنواره:{" "}
              <span data-numeric className="font-medium">
                <Money rial={preview} />
              </span>{" "}
              به‌جای{" "}
              <span data-numeric>
                <Money rial={basePriceRial} />
              </span>
            </p>
          )}
        </>
      )}
    </section>
  );
}

/* ─── گروه: پله‌ها، سقف و پیش‌نمایش ──────────────────────────────────── */

function GroupPanel({
  group,
  tiers,
  limit,
  error,
  index,
  tierErrors,
  chequeTiers,
  chequeTierErrors,
  onChequeTiersChange,
  onTiersChange,
  onLimitChange,
}: {
  group: GroupPricing;
  tiers: PriceTier[];
  limit: PurchaseLimit;
  error: unknown;
  index: number;
  tierErrors: Record<number, string>;
  chequeTiers: ChequeTier[];
  chequeTierErrors: Record<number, string>;
  onChequeTiersChange: (rows: ChequeTier[]) => void;
  onTiersChange: (rows: PriceTier[]) => void;
  onLimitChange: (limit: PurchaseLimit) => void;
}) {
  return (
    <section className="plain-surface space-y-4 rounded-2xl p-4">
      <header className="flex flex-wrap items-center gap-2">
        <h2 className="flex-1 font-bold">{group.group_name}</h2>

        {group.is_default && <Badge tone="brand">گروه پیش‌فرض</Badge>}
      </header>

      {group.is_default && (
        <p className="text-ink-muted text-xs leading-5">
          مهمان‌ها و مشتری‌های تازه در این گروه‌اند. گروهی که پله خودش را نداشته باشد،
          پله‌های همین گروه را می‌گیرد.
        </p>
      )}

      {/* ─── پله‌ها ─── */}
      <div className="space-y-2">
        <div className="flex items-center gap-2">
          <h3 className="text-sm font-medium">پله‌های قیمت نقدی</h3>
          <Button
            variant="ghost"
            size="sm"
            onClick={() =>
              onTiersChange([
                ...tiers,
                {
                  // پله تازه از بزرگ‌ترین پله فعلی بالاتر شروع می‌شود، تا
                  // دو پله با یک «حداقل تعداد» ساخته نشود.
                  min_qty:
                    tiers.length === 0
                      ? 1
                      : Math.max(...tiers.map((row) => row.min_qty)) + 1,
                  price_rial: 0,
                },
              ])
            }
          >
            افزودن پله
          </Button>
        </div>

        {fieldError(error, `groups.${index}.rows`) !== undefined && (
          <Alert tone="error">{fieldError(error, `groups.${index}.rows`)}</Alert>
        )}

        {tiers.length === 0 ? (
          <p className="text-ink-muted text-xs">
            پله‌ای ندارد؛ قیمت این گروه از قیمت پایه می‌آید.
          </p>
        ) : (
          <ul className="space-y-2">
            {tiers.map((row, rowIndex) => (
              <li
                key={rowIndex}
                className="grid items-end gap-2 sm:grid-cols-[8rem_minmax(0,1fr)_auto]"
              >
                <Field
                  label="از تعداد"
                  error={
                    tierErrors[rowIndex] ??
                    fieldError(error, `groups.${index}.rows.${rowIndex}.min_qty`)
                  }
                >
                  {(props) => (
                    <input
                      {...props}
                      type="number"
                      min={1}
                      dir="ltr"
                      className={inputClass}
                      value={row.min_qty}
                      onChange={(event) =>
                        onTiersChange(
                          tiers.map((old, i) =>
                            i === rowIndex
                              ? {
                                  ...old,
                                  min_qty:
                                    Number(toEnglishDigits(event.target.value)) || 1,
                                }
                              : old,
                          ),
                        )
                      }
                    />
                  )}
                </Field>

                <Field
                  label="قیمت هر واحد"
                  error={fieldError(error, `groups.${index}.rows.${rowIndex}.price_rial`)}
                >
                  {(props) => (
                    <MoneyInput
                      {...props}
                      valueRial={row.price_rial}
                      onChangeRial={(rial) =>
                        onTiersChange(
                          tiers.map((old, i) =>
                            i === rowIndex ? { ...old, price_rial: rial ?? 0 } : old,
                          ),
                        )
                      }
                    />
                  )}
                </Field>

                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => onTiersChange(tiers.filter((_, i) => i !== rowIndex))}
                >
                  حذف
                </Button>
              </li>
            ))}
          </ul>
        )}
      </div>

      {/* ─── پله‌های چکی ─── */}
      <div className="space-y-2">
        <div className="flex items-center gap-2">
          <h3 className="text-sm font-medium">پله‌های قیمت چکی</h3>
          <Button
            variant="ghost"
            size="sm"
            onClick={() =>
              onChequeTiersChange([
                ...chequeTiers,
                {
                  min_qty:
                    chequeTiers.length === 0
                      ? 1
                      : Math.max(...chequeTiers.map((row) => row.min_qty)) + 1,
                  price_rial: 0,
                  max_cheque_days: 30,
                },
              ])
            }
          >
            افزودن پله چکی
          </Button>
        </div>

        {fieldError(error, `groups.${index}.cheque_rows`) !== undefined && (
          <Alert tone="error">{fieldError(error, `groups.${index}.cheque_rows`)}</Alert>
        )}

        {chequeTiers.length === 0 ? (
          <p className="text-ink-muted text-xs">
            پله چکی ندارد؛ قیمت چکی این گروه از قیمت پایه چکی (یا پله‌های گروه پیش‌فرض)
            می‌آید.
          </p>
        ) : (
          <ul className="space-y-2">
            {chequeTiers.map((row, rowIndex) => (
              <li
                key={rowIndex}
                className="grid items-end gap-2 sm:grid-cols-[8rem_minmax(0,1fr)_9rem_auto]"
              >
                <Field
                  label="از تعداد"
                  error={
                    chequeTierErrors[rowIndex] ??
                    fieldError(error, `groups.${index}.cheque_rows.${rowIndex}.min_qty`)
                  }
                >
                  {(props) => (
                    <input
                      {...props}
                      type="number"
                      min={1}
                      dir="ltr"
                      className={inputClass}
                      value={row.min_qty}
                      onChange={(event) =>
                        onChequeTiersChange(
                          chequeTiers.map((old, i) =>
                            i === rowIndex
                              ? {
                                  ...old,
                                  min_qty:
                                    Number(toEnglishDigits(event.target.value)) || 1,
                                }
                              : old,
                          ),
                        )
                      }
                    />
                  )}
                </Field>

                <Field
                  label="قیمت چکی هر واحد"
                  error={fieldError(
                    error,
                    `groups.${index}.cheque_rows.${rowIndex}.price_rial`,
                  )}
                >
                  {(props) => (
                    <MoneyInput
                      {...props}
                      valueRial={row.price_rial}
                      onChangeRial={(rial) =>
                        onChequeTiersChange(
                          chequeTiers.map((old, i) =>
                            i === rowIndex ? { ...old, price_rial: rial ?? 0 } : old,
                          ),
                        )
                      }
                    />
                  )}
                </Field>

                <Field
                  label="حداکثر مدت چک (روز)"
                  error={fieldError(
                    error,
                    `groups.${index}.cheque_rows.${rowIndex}.max_cheque_days`,
                  )}
                >
                  {(props) => (
                    <input
                      {...props}
                      type="number"
                      min={1}
                      max={365}
                      dir="ltr"
                      className={inputClass}
                      value={row.max_cheque_days}
                      onChange={(event) =>
                        onChequeTiersChange(
                          chequeTiers.map((old, i) =>
                            i === rowIndex
                              ? {
                                  ...old,
                                  max_cheque_days:
                                    Number(toEnglishDigits(event.target.value)) || 0,
                                }
                              : old,
                          ),
                        )
                      }
                    />
                  )}
                </Field>

                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() =>
                    onChequeTiersChange(chequeTiers.filter((_, i) => i !== rowIndex))
                  }
                >
                  حذف
                </Button>
              </li>
            ))}
          </ul>
        )}
      </div>

      {/* ─── سقف خرید ─── */}
      <div className="space-y-2">
        <h3 className="text-sm font-medium">سقف خرید</h3>
        <p className="text-ink-muted text-xs">هر فیلد خالی یعنی بدون محدودیت.</p>

        <div className="grid gap-3 sm:grid-cols-4">
          <LimitField
            label="حداقل هر سفارش"
            value={limit.min_qty}
            error={fieldError(error, `limits.${index}.min_qty`)}
            onChange={(value) => onLimitChange({ ...limit, min_qty: value })}
          />
          <LimitField
            label="حداکثر هر سفارش"
            value={limit.max_per_order}
            error={fieldError(error, `limits.${index}.max_per_order`)}
            onChange={(value) => onLimitChange({ ...limit, max_per_order: value })}
          />
          <LimitField
            label="حداکثر در ماه"
            hint="ماه شمسی"
            value={limit.max_per_month}
            error={fieldError(error, `limits.${index}.max_per_month`)}
            onChange={(value) => onLimitChange({ ...limit, max_per_month: value })}
          />
          <LimitField
            label="مضرب خرید"
            value={limit.step}
            error={fieldError(error, `limits.${index}.step`)}
            onChange={(value) => onLimitChange({ ...limit, step: value })}
          />
        </div>
      </div>

      {/* ─── پیش‌نمایش ─── */}
      <div className="space-y-2">
        <h3 className="text-sm font-medium">قیمت نقدی که این گروه می‌بیند</h3>
        <p className="text-ink-muted text-xs">
          بر اساس داده ذخیره‌شده. پس از ذخیره تازه می‌شود.
        </p>

        <div className="overflow-x-auto">
          <table className="w-full text-xs">
            <thead className="text-ink-muted">
              <tr>
                <th className="py-1 text-start font-medium">تعداد</th>
                <th className="py-1 text-start font-medium">قیمت هر واحد</th>
                <th className="py-1 text-start font-medium">از کجا</th>
              </tr>
            </thead>
            <tbody className="divide-line divide-y">
              {group.preview.map((row) => (
                <tr key={row.qty}>
                  <td className="py-1.5" data-numeric>
                    {formatNumber(row.qty)}
                  </td>
                  <td className="py-1.5" data-numeric>
                    <span className="font-medium">
                      <Money rial={row.unit_price_rial} />
                    </span>
                    {row.compare_at_rial !== null && (
                      <span className="text-ink-muted ms-2 line-through">
                        <Money rial={row.compare_at_rial} />
                      </span>
                    )}
                  </td>
                  <td className="py-1.5">
                    <Badge tone={row.source === "festival" ? "warning" : "neutral"}>
                      {row.source_label}
                    </Badge>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        <h3 className="pt-2 text-sm font-medium">قیمت چکی که این گروه می‌بیند</h3>

        <div className="overflow-x-auto">
          <table className="w-full text-xs">
            <thead className="text-ink-muted">
              <tr>
                <th className="py-1 text-start font-medium">تعداد</th>
                <th className="py-1 text-start font-medium">قیمت چکی هر واحد</th>
                <th className="py-1 text-start font-medium">حداکثر مدت</th>
                <th className="py-1 text-start font-medium">از کجا</th>
              </tr>
            </thead>
            <tbody className="divide-line divide-y">
              {(group.cheque_preview ?? []).map((row) => (
                <tr key={row.qty}>
                  <td className="py-1.5" data-numeric>
                    {formatNumber(row.qty)}
                  </td>
                  <td className="py-1.5" data-numeric>
                    {row.unit_price_rial === null ? (
                      <span className="text-ink-muted">قیمت چکی ندارد</span>
                    ) : (
                      <span className="font-medium">
                        <Money rial={row.unit_price_rial} />
                      </span>
                    )}
                  </td>
                  <td className="py-1.5" data-numeric>
                    {row.max_cheque_days === null
                      ? "—"
                      : `${formatNumber(row.max_cheque_days)} روز`}
                  </td>
                  <td className="py-1.5">
                    {row.source_label === null ? "—" : <Badge>{row.source_label}</Badge>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </section>
  );
}

function LimitField({
  label,
  hint,
  value,
  error,
  onChange,
}: {
  label: string;
  hint?: string;
  value: number | null;
  error?: string;
  onChange: (value: number | null) => void;
}) {
  return (
    <Field label={label} hint={hint} error={error}>
      {(props) => (
        <input
          {...props}
          type="number"
          min={1}
          dir="ltr"
          className={inputClass}
          placeholder="—"
          value={value ?? ""}
          onChange={(event) => {
            const text = toEnglishDigits(event.target.value);

            onChange(text === "" ? null : Number(text));
          }}
        />
      )}
    </Field>
  );
}

/* ─── تاریخچه ────────────────────────────────────────────────────────── */

function HistoryPanel({ document }: { document: PricingDocument }) {
  if (document.history.length === 0) {
    return null;
  }

  const groupName = (groupId: number | null) =>
    groupId === null
      ? "قیمت پایه"
      : (document.groups.find((group) => group.group_id === groupId)?.group_name ??
        "گروه حذف‌شده");

  return (
    <section className="plain-surface space-y-2 rounded-2xl p-4">
      <h2 className="font-bold">تاریخچه قیمت</h2>
      <p className="text-ink-muted text-xs">۲۰ تغییر آخر.</p>

      <div className="overflow-x-auto">
        <table className="w-full text-xs">
          <thead className="text-ink-muted">
            <tr>
              <th className="py-1 text-start font-medium">تاریخ</th>
              <th className="py-1 text-start font-medium">گروه</th>
              <th className="py-1 text-start font-medium">پله</th>
              <th className="py-1 text-start font-medium">تغییر</th>
              <th className="py-1 text-start font-medium">توسط</th>
            </tr>
          </thead>
          <tbody className="divide-line divide-y">
            {document.history.map((change) => (
              <tr key={change.id}>
                <td className="py-1.5" data-numeric>
                  {formatJalaliDate(change.created_at)}
                </td>
                <td className="py-1.5">{groupName(change.group_id)}</td>
                <td className="py-1.5" data-numeric>
                  {change.payment_type === "cheque" && (
                    <Badge tone="brand" className="me-1">
                      چکی
                    </Badge>
                  )}
                  {change.min_qty === null ? "—" : `از ${formatNumber(change.min_qty)}`}
                </td>
                <td className="py-1.5" data-numeric>
                  {/* قیمت قبلی خالی یعنی ردیف تازه؛ قیمت جدید خالی یعنی حذف. */}
                  {change.old_price_rial === null ? (
                    <Badge tone="success">
                      <Money rial={change.new_price_rial ?? 0} />
                    </Badge>
                  ) : change.new_price_rial === null ? (
                    <Badge tone="danger">حذف شد</Badge>
                  ) : (
                    <>
                      <span className="text-ink-muted line-through">
                        <Money rial={change.old_price_rial} />
                      </span>
                      <span className="ms-2 font-medium">
                        <Money rial={change.new_price_rial} />
                      </span>
                    </>
                  )}
                </td>
                <td className="text-ink-muted py-1.5">{change.user_name ?? "—"}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  );
}
