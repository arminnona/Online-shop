"use client";

import Link from "next/link";
import { useMemo, useState, type ReactNode } from "react";

import { CustomerPicker } from "@/components/admin/order-desk/customer-picker";
import { DeskCart } from "@/components/admin/order-desk/desk-cart";
import { CashPayments, paymentProblem } from "@/components/admin/order-desk/desk-cash";
import { ModeCards, TermSlider } from "@/components/admin/order-desk/desk-controls";
import { ChequeLimits } from "@/components/admin/order-desk/desk-payment";
import {
  StepFrame,
  WizardSteps,
  type WizardStep,
} from "@/components/admin/order-desk/wizard";
import {
  ChequeBuilder,
  draftDueDate,
  presetCheques,
  type ChequeDraft,
} from "@/components/shop/cheque/cheque-builder";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Money } from "@/components/ui/money";
import { MoneyInput } from "@/components/ui/money-input";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  useDesk,
  useDeskPreview,
  usePlaceDeskOrder,
  type Desk,
  type DeskNewAddress,
  type DeskPaymentDraft,
  type DeskOrderInput,
  type DeskPlacedOrder,
} from "@/lib/api/order-desk";
import { formatJalaliDate, toEnglishDigits, toPersianDigits } from "@/lib/format";
import { uuid } from "@/lib/uuid";

/**
 * ثبت سفارش برای مشتری — مرحله‌به‌مرحله: مشتری ← سبد ← آدرس ← پرداخت ← (چک‌ها) ← ثبت.
 *
 * هیچ قاعدهٔ قیمت یا سقفی اینجا نیست. هر تغییر، پیش‌نمایش زندهٔ سرور را دوباره
 * می‌گیرد و آنچه در مرحلهٔ آخر می‌بینید همان است که ثبت می‌شود. ادمینِ دارای
 * دسترسی می‌تواند از سقف اعتبار، مدت و نرخ چک بگذرد؛ هر عبور با هشدار قرمز بالای
 * دکمهٔ ثبت اعلام می‌شود و بدون تأیید صریح ثبت نمی‌شود (سرور هم اجبار می‌کند).
 */
const PICKER_STEPS: WizardStep[] = [
  { key: "customer", label: "مشتری" },
  { key: "cart", label: "سبد" },
  { key: "address", label: "آدرس" },
  { key: "payment", label: "پرداخت" },
  { key: "review", label: "ثبت" },
];

export function OrderDesk({ initialCustomerId }: { initialCustomerId: number | null }) {
  const [customerId, setCustomerId] = useState<number | null>(initialCustomerId);

  if (customerId === null) {
    return (
      <div className="space-y-5">
        <WizardSteps steps={PICKER_STEPS} current={0} onJump={() => undefined} />
        <CustomerPicker onPick={setCustomerId} />
      </div>
    );
  }

  return (
    <DeskLoader
      key={customerId}
      customerId={customerId}
      onChangeCustomer={() => setCustomerId(null)}
    />
  );
}

function DeskLoader({
  customerId,
  onChangeCustomer,
}: {
  customerId: number;
  onChangeCustomer: () => void;
}) {
  const desk = useDesk(customerId);

  if (desk.isLoading) return <LoadingBlock />;

  if (desk.isError || desk.data === undefined) {
    return (
      <div className="space-y-3">
        <Alert tone="error">{errorMessage(desk.error)}</Alert>
        <Button variant="secondary" onClick={onChangeCustomer}>
          انتخاب مشتری دیگر
        </Button>
      </div>
    );
  }

  return (
    <Wizard
      desk={desk.data}
      customerId={customerId}
      onChangeCustomer={onChangeCustomer}
    />
  );
}

type Mode = "cash" | "cheque";

function parseDays(text: string | null): number | null {
  if (text === null || text.trim() === "") return null;
  const value = Number.parseInt(toEnglishDigits(text), 10);

  return Number.isNaN(value) ? null : Math.max(0, value);
}

function parsePercent(text: string | null): number | null {
  if (text === null || text.trim() === "") return null;
  const value = Number.parseFloat(
    toEnglishDigits(text).replace("٫", ".").replace(",", "."),
  );

  return Number.isNaN(value) ? null : Math.max(0, value);
}

function formatPercent(value: number | null | undefined): string {
  if (value === null || value === undefined) return "";

  return toPersianDigits(String(Math.round(value * 100) / 100)).replace(".", "٫");
}

function Wizard({
  desk,
  customerId,
  onChangeCustomer,
}: {
  desk: Desk;
  customerId: number;
  onChangeCustomer: () => void;
}) {
  const place = usePlaceDeskOrder(customerId);

  const [stepKey, setStepKey] = useState("cart");
  const [mode, setMode] = useState<Mode>("cash");
  const [termText, setTermText] = useState<string | null>(null);
  const [portionOverride, setPortionOverride] = useState<number | null>(null);
  // «کل سفارش چکی»: مبلغ را سرور با مدت و نرخ فعلی حساب می‌کند، پس عددش با عوض شدن مدت می‌چرخد.
  const [portionAll, setPortionAll] = useState(false);
  const [markupText, setMarkupText] = useState<string | null>(null);
  const [later, setLater] = useState(false);
  // پرداخت‌های نقدیِ همراه ثبت (فیش، کارت‌به‌کارت، اعتبار)؛ خالی یعنی بعداً از صفحهٔ سفارش.
  const [payments, setPayments] = useState<DeskPaymentDraft[]>([]);
  // چک‌های فرم؛ خالی یعنی هنوز دست نخورده و پیشنهاد خودکار نشان داده می‌شود.
  const [drafts, setDrafts] = useState<ChequeDraft[] | null>(null);

  const defaultAddress = desk.addresses.find((a) => a.is_default) ?? desk.addresses[0];
  const [addressId, setAddressId] = useState<number | "new" | null>(
    defaultAddress?.id ?? (desk.addresses.length === 0 ? "new" : null),
  );
  const [newAddress, setNewAddress] = useState<DeskNewAddress>({
    province: "",
    city: "",
    address: "",
    postal_code: "",
    phone: "",
  });
  const [note, setNote] = useState("");
  const [acked, setAcked] = useState("");
  const [idempotencyKey, setIdempotencyKey] = useState(() => uuid());
  const [placed, setPlaced] = useState<DeskPlacedOrder | null>(null);

  const lines = desk.cart.lines;
  const hasLines = lines.length > 0;
  const hasProblem = lines.some((line) => line.problem !== null);
  const chequeAllowed = desk.customer.group.allow_cheque;
  const termDays = parseDays(termText);
  const markup = desk.can_exceed ? parsePercent(markupText) : null;
  const ceiling = desk.cheque.ceiling_days;

  const resetSuggestions = () => setDrafts(null);

  const quoteInput: DeskOrderInput = {
    payment_mode: mode,
    cheque_term_days: termDays,
    cheque_portion_rial: portionAll ? null : portionOverride,
    cheque_portion_all: portionAll && desk.can_exceed,
    markup_percent: markup,
    exceed: desk.can_exceed,
  };

  // امضای سبد: با عوض شدن ردیف‌ها یا قیمت‌ها پیش‌نمایش دوباره حساب شود.
  const signature = `${lines.map((l) => `${l.id}:${l.qty}:${l.unit_id ?? 0}`).join("|")}#${desk.cart.totals.total_rial}`;

  const quote = useDeskPreview(customerId, quoteInput, signature, hasLines);
  const base = quote.data;

  const chequeMode = mode === "cheque";
  const needsCheques =
    chequeMode && !later && base?.ok === true && (base.cheque_portion_rial ?? 0) > 0;

  const portion = base?.cheque_portion_rial ?? 0;
  const term = base?.term_days ?? 0;
  const standardSingleMax = base?.single_max_days ?? term;
  // ادمینِ دارای اجازه می‌تواند چک را دورتر از استاندارد بگذارد؛ سقفِ نمایش با دورترین چک بالا می‌رود.
  const singleMax = desk.can_exceed
    ? Math.max(standardSingleMax, term, ...(drafts ?? []).map((draft) => draft.day))
    : standardSingleMax;

  // چک‌های پیشنهادی یک بار برای هر مبلغ و روز ساخته می‌شود تا کلیدها ثابت بمانند.
  const defaultDrafts = useMemo(
    () => (portion > 0 ? presetCheques(2, portion, term, singleMax) : []),
    [portion, term, singleMax],
  );
  const list: ChequeDraft[] = needsCheques ? (drafts ?? defaultDrafts) : [];

  const apiCheques =
    list.length > 0 && list.every((draft) => (draft.amount ?? 0) > 0)
      ? list.map((draft) => ({
          amount_rial: draft.amount ?? 0,
          due_date: draftDueDate(draft.day),
          sayad_id: draft.sayad.replace(/\D/g, ""),
          bank: draft.bank,
          number: draft.number.trim(),
          image: draft.image,
        }))
      : null;

  /*
   | دومین پیش‌نمایش: همان ورودی + مبلغ و تاریخ چک‌ها. صیادی، بانک و عکس
   | هیچ هشداری نمی‌سازند و فرستادنشان با هر کلید یک درخواست اضافه بود.
   */
  const check = useDeskPreview(
    customerId,
    {
      ...quoteInput,
      cheques: apiCheques?.map((cheque) => ({
        amount_rial: cheque.amount_rial,
        due_date: cheque.due_date,
        sayad_id: "",
        bank: "",
      })),
    },
    signature,
    hasLines && needsCheques && apiCheques !== null,
  );

  const result = needsCheques && apiCheques !== null && check.data ? check.data : base;
  const notes = result?.ok === true ? result.notes : [];
  const noteKey = notes.join("|");
  const confirmed = notes.length === 0 || acked === noteKey;

  const rowsSum = list.reduce((sum, draft) => sum + (draft.amount ?? 0), 0);
  const rowsComplete =
    list.length > 0 &&
    list.every(
      (draft) => draft.sayad.replace(/\D/g, "").length === 16 && draft.bank !== "",
    );
  const addressOk =
    addressId !== "new" ||
    (newAddress.province.trim() !== "" &&
      newAddress.city.trim() !== "" &&
      newAddress.address.trim() !== "");

  const chequeReady =
    !needsCheques || (rowsComplete && apiCheques !== null && rowsSum === portion);
  const busy = quote.isFetching || check.isFetching;

  // بخش نقدی (کل مبلغ در پرداخت نقدی، یا سهم نقدی در چکی) فیش می‌خواهد.
  const cashRial = result?.ok === true ? (result.cash_portion_rial ?? 0) : 0;
  const paymentsOk = payments.every(
    (payment) => paymentProblem(payment, desk.credit_available_rial) === null,
  );
  const paymentsSum = payments.reduce(
    (sum, payment) => sum + (payment.amount_rial ?? 0),
    0,
  );
  const paymentsReady = paymentsOk && paymentsSum <= cashRial;

  const steps: WizardStep[] = [
    { key: "customer", label: "مشتری" },
    { key: "cart", label: "سبد" },
    { key: "address", label: "آدرس" },
    { key: "payment", label: "پرداخت" },
    ...(chequeMode ? [{ key: "cheques", label: "چک‌ها" }] : []),
    ...(cashRial > 0 ? [{ key: "cash", label: "فیش" }] : []),
    { key: "review", label: "ثبت" },
  ];
  const current = Math.max(
    0,
    steps.findIndex((step) => step.key === stepKey),
  );
  const go = (offset: number) => {
    const next = steps[current + offset];
    if (next !== undefined) setStepKey(next.key);
  };
  const jump = (index: number) => {
    const target = steps[index];
    if (target === undefined) return;
    if (target.key === "customer") onChangeCustomer();
    else setStepKey(target.key);
  };

  const submit = () => {
    const input: DeskOrderInput = {
      ...quoteInput,
      confirmed: notes.length > 0 && confirmed,
      address_id: typeof addressId === "number" ? addressId : null,
      new_address: addressId === "new" ? newAddress : null,
      note,
      cheques: needsCheques ? (apiCheques ?? []) : [],
      payments: cashRial > 0 ? payments : [],
    };

    place.mutate(
      { input, idempotencyKey },
      {
        onSuccess: (order) => {
          setPlaced(order);
          setIdempotencyKey(uuid());
        },
      },
    );
  };

  if (placed !== null) {
    return <Placed order={placed} onAnother={onChangeCustomer} />;
  }

  const markupShown = markupText ?? formatPercent(base?.markup_percent);
  const sliderMax = desk.can_exceed
    ? Math.min(365, Math.max((ceiling ?? 30) * 2, (ceiling ?? 30) + 60))
    : (ceiling ?? 0);

  const cartBlocker = !hasLines
    ? "ابتدا کالا به سبد اضافه کنید."
    : hasProblem
      ? "یکی از ردیف‌های سبد مشکل دارد."
      : desk.cart.totals.below_minimum
        ? "مبلغ سبد کمتر از حداقل سفارش است."
        : null;

  const paymentBlocker =
    result?.ok === false ? result.error : busy ? "در حال محاسبه…" : null;

  const chequesBlocker = !rowsComplete
    ? "بانک و شناسهٔ صیادی همهٔ چک‌ها را وارد کنید."
    : rowsSum !== portion
      ? "جمع چک‌ها باید با سهم چکی برابر باشد."
      : result?.ok === false
        ? result.error
        : busy
          ? "در حال محاسبه…"
          : null;

  const canSubmit =
    hasLines &&
    !hasProblem &&
    result?.ok === true &&
    chequeReady &&
    confirmed &&
    addressOk &&
    paymentsReady &&
    !busy;

  return (
    <div className="space-y-5">
      <WizardSteps steps={steps} current={current} onJump={jump} />

      <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_17rem]">
        <div className="min-w-0 space-y-5">
          {stepKey === "cart" && (
            <StepFrame
              title="سبد خرید"
              hint="کالاها را جستجو و اضافه کنید. اگر مشتری قبلاً سبد پر کرده، همان‌جاست."
              onBack={onChangeCustomer}
              onNext={() => go(1)}
              nextDisabled={cartBlocker !== null}
              blocker={cartBlocker}
            >
              {desk.open_orders.length > 0 && (
                <Alert tone="info" title="این مشتری سفارش ناتمام دارد">
                  <ul className="mt-1 space-y-1">
                    {desk.open_orders.map((order) => (
                      <li key={order.id} className="flex flex-wrap items-center gap-2">
                        <span>
                          سفارش {toPersianDigits(order.number)} · مانده{" "}
                          <Money rial={order.outstanding_rial} />
                        </span>
                        <Link
                          href={`/admin/orders?q=${order.number}`}
                          className="text-brand font-medium underline"
                        >
                          ادامه و ثبت پرداخت
                        </Link>
                      </li>
                    ))}
                  </ul>
                </Alert>
              )}
              <DeskCart desk={desk} customerId={customerId} />
            </StepFrame>
          )}

          {stepKey === "address" && (
            <StepFrame
              title="آدرس و توضیح"
              hint="آدرس ارسال را انتخاب کنید یا آدرس تازه بنویسید. آدرس اختیاری است."
              onBack={() => go(-1)}
              onNext={() => go(1)}
              nextDisabled={!addressOk}
              blocker="استان، شهر و نشانی آدرس تازه را کامل کنید."
            >
              <AddressStep
                desk={desk}
                addressId={addressId}
                setAddressId={setAddressId}
                newAddress={newAddress}
                setNewAddress={setNewAddress}
                note={note}
                setNote={setNote}
              />
            </StepFrame>
          )}

          {stepKey === "payment" && (
            <StepFrame
              title="نوع پرداخت"
              hint="نقدی یا چکی را انتخاب کنید."
              onBack={() => go(-1)}
              onNext={() => go(1)}
              nextDisabled={result?.ok !== true || busy}
              blocker={paymentBlocker}
            >
              <ModeCards
                mode={mode}
                onChange={(next) => {
                  setMode(next);
                  resetSuggestions();
                }}
                cashTotalRial={desk.cart.totals.total_rial}
                chequeTotalRial={desk.cheque.cheque_total_rial}
                chequeDays={ceiling}
                chequeAllowed={chequeAllowed}
              />

              {chequeMode && (
                <div className="space-y-5">
                  <ChequeLimits quote={desk.cheque} />

                  {ceiling !== null && (
                    <div className="space-y-2">
                      <p className="text-sm font-medium">مدت چک</p>
                      <TermSlider
                        value={termDays ?? ceiling}
                        ceiling={ceiling}
                        max={Math.max(sliderMax, ceiling)}
                        step={1}
                        onChange={(days) => {
                          setTermText(days === ceiling ? null : String(days));
                          resetSuggestions();
                        }}
                      />
                    </div>
                  )}

                  <Field
                    label="مبلغ چکی"
                    hint={
                      portionAll
                        ? "کل سفارش چکی می‌شود؛ با تغییر مدت یا نرخ، مبلغ خودکار هم‌گام می‌ماند."
                        : portionOverride === null
                          ? "پیشنهاد سیستم: تا سقف اعتبار چکی مشتری؛ بقیه نقدی."
                          : desk.can_exceed
                            ? "مبلغ دستی؛ بالاتر از اعتبار هم می‌شود (با هشدار)."
                            : undefined
                    }
                  >
                    {(props) => (
                      <div className="space-y-2">
                        <p className="text-sm">
                          اعتبار چکی باقی‌مانده مشتری:{" "}
                          <b>
                            <Money rial={desk.cheque.available_limit_rial} />
                          </b>
                          <span className="text-ink-muted"> (پیشنهاد سیستم)</span>
                        </p>
                        <MoneyInput
                          {...props}
                          valueRial={
                            portionAll
                              ? (base?.cheque_portion_rial ?? null)
                              : (portionOverride ?? (base?.cheque_portion_rial || null))
                          }
                          onChangeRial={(rial) => {
                            setPortionAll(false);
                            setPortionOverride(rial);
                            resetSuggestions();
                          }}
                        />
                        <div className="flex flex-wrap gap-2">
                          <Button
                            variant="secondary"
                            size="sm"
                            onClick={() => {
                              setPortionAll(false);
                              setPortionOverride(null);
                              resetSuggestions();
                            }}
                          >
                            پیشنهاد سیستم
                          </Button>
                          {desk.can_exceed &&
                            desk.cheque.full_cheque_total_rial !== null && (
                              <Button
                                variant="secondary"
                                size="sm"
                                onClick={() => {
                                  setPortionOverride(null);
                                  setPortionAll(true);
                                  resetSuggestions();
                                }}
                              >
                                کل سفارش چکی
                              </Button>
                            )}
                        </div>
                      </div>
                    )}
                  </Field>

                  {desk.can_exceed && (
                    <Field
                      label="نرخ افزودهٔ چک (٪)"
                      hint={
                        markupText === null
                          ? "نرخ پیشنهادی سیستم؛ برای تغییر، عدد را بنویسید."
                          : "نرخ دستی؛ قیمت‌ها با همین حساب می‌شود."
                      }
                    >
                      {(props) => (
                        <div className="flex items-center gap-2">
                          <input
                            {...props}
                            value={markupShown}
                            onChange={(event) => setMarkupText(event.target.value)}
                            inputMode="decimal"
                            className={`${inputClass} max-w-40`}
                          />
                          {markupText !== null && (
                            <Button
                              variant="ghost"
                              size="sm"
                              onClick={() => setMarkupText(null)}
                            >
                              پیشنهاد سیستم
                            </Button>
                          )}
                        </div>
                      )}
                    </Field>
                  )}

                  {result?.ok === true && (
                    <div className="bg-page-tint grid grid-cols-2 gap-3 rounded-xl p-3 text-sm">
                      <div>
                        <p className="text-ink-muted text-xs">سهم چکی</p>
                        <p className="font-semibold">
                          <Money rial={result.cheque_portion_rial ?? 0} />
                        </p>
                      </div>
                      <div>
                        <p className="text-ink-muted text-xs">سهم نقدی</p>
                        <p className="font-semibold">
                          <Money rial={result.cash_portion_rial ?? 0} />
                        </p>
                      </div>
                    </div>
                  )}

                  {notes.length > 0 && (
                    <div
                      role="alert"
                      className="space-y-1 rounded-xl border border-red-300 bg-red-50 p-3 text-sm font-medium text-red-900 dark:border-red-900 dark:bg-red-950/40 dark:text-red-100"
                    >
                      <ul className="list-disc space-y-1 ps-5">
                        {notes.map((entry) => (
                          <li key={entry}>{entry}</li>
                        ))}
                      </ul>
                      <p className="text-xs font-normal">
                        در مرحلهٔ آخر باید این موارد را صریح تأیید کنید.
                      </p>
                    </div>
                  )}

                  {result?.ok === false && <Alert tone="error">{result.error}</Alert>}
                </div>
              )}
            </StepFrame>
          )}

          {stepKey === "cheques" && (
            <StepFrame
              title="چک‌ها"
              hint="چک‌ها خودکار چیده می‌شوند؛ مبلغ یا تاریخ هر چک را عوض کنید تا دستی شود و بقیه خودشان را تنظیم کنند."
              onBack={() => go(-1)}
              onNext={() => go(1)}
              nextDisabled={needsCheques && !chequeReady}
              blocker={chequesBlocker}
            >
              <label className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  checked={later}
                  onChange={(event) => setLater(event.target.checked)}
                />
                چک‌ها را بعداً از صفحهٔ سفارش ثبت می‌کنم
              </label>

              {later ? (
                <Alert tone="info">
                  سفارش بدون چک ثبت می‌شود و سهم چکی (<Money rial={portion} />) تا ثبت
                  چک‌ها از سقف اعتبار رزرو می‌ماند.
                </Alert>
              ) : (
                needsCheques &&
                list.length > 0 && (
                  <ChequeBuilder
                    portion={portion}
                    termDays={term}
                    singleMaxDays={singleMax}
                    maxCount={desk.cheque.max_count}
                    minAmount={desk.cheque.min_amount_rial}
                    drafts={list}
                    onChange={setDrafts}
                    serverError={(field) => check.data?.errors?.[field]?.[0]}
                  />
                )
              )}
            </StepFrame>
          )}

          {stepKey === "cash" && (
            <StepFrame
              title="فیش و پرداخت نقدی"
              hint="اگر مشتری همین حالا پول یا فیش داده، اینجا ثبت کنید. اختیاری است."
              onBack={() => go(-1)}
              onNext={() => go(1)}
              nextDisabled={!paymentsReady}
              blocker={
                paymentsSum > cashRial
                  ? "مجموع پرداخت‌ها بیشتر از مبلغ نقدی است."
                  : "اطلاعات یکی از پرداخت‌ها کامل نیست."
              }
            >
              <CashPayments
                cashRial={cashRial}
                creditAvailableRial={desk.credit_available_rial}
                drafts={payments}
                onChange={setPayments}
              />
              {paymentsSum > cashRial && (
                <Alert tone="error">
                  مجموع پرداخت‌ها <Money rial={paymentsSum} /> است و از مبلغ نقدی (
                  <Money rial={cashRial} />) بیشتر است.
                </Alert>
              )}
            </StepFrame>
          )}

          {stepKey === "review" && (
            <StepFrame
              title="بازبینی و ثبت"
              hint="همه‌چیز را یک بار مرور کنید."
              onBack={() => go(-1)}
              onNext={submit}
              nextLabel={
                notes.length > 0 ? "تأیید و ثبت با حالت غیراستاندارد" : "ثبت سفارش"
              }
              nextDisabled={!canSubmit}
              nextLoading={place.isPending}
              blocker={
                notes.length > 0 && !confirmed
                  ? "برای ادامه، تیک «مطمئنم» را بزنید."
                  : busy
                    ? "در حال محاسبه…"
                    : null
              }
            >
              <Review
                desk={desk}
                result={result}
                mode={mode}
                cheques={list.map((draft) => ({
                  bank: draft.bank,
                  dueIso: draftDueDate(draft.day),
                  amount: draft.amount ?? 0,
                }))}
                later={later}
                payments={cashRial > 0 ? payments : []}
                addressLabel={
                  addressId === "new"
                    ? `${newAddress.city} — ${newAddress.address}`
                    : (desk.addresses.find((a) => a.id === addressId)?.address ?? null)
                }
                note={note}
              />

              {notes.length > 0 && (
                <div
                  role="alert"
                  className="space-y-2 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:border-red-900 dark:bg-red-950/40 dark:text-red-100"
                >
                  <p className="font-semibold">
                    این سفارش از حالت استاندارد چک فراتر رفته است. آیا مطمئن هستید؟
                  </p>
                  <ul className="list-disc space-y-1 ps-5">
                    {notes.map((entry) => (
                      <li key={entry}>{entry}</li>
                    ))}
                  </ul>
                  <label className="flex items-center gap-2 font-medium">
                    <input
                      type="checkbox"
                      checked={acked === noteKey}
                      onChange={(event) => setAcked(event.target.checked ? noteKey : "")}
                    />
                    مطمئنم و می‌خواهم ثبت شود
                  </label>
                </div>
              )}

              {result?.ok === false && <Alert tone="error">{result.error}</Alert>}
              {place.isError && <Alert tone="error">{errorMessage(place.error)}</Alert>}
            </StepFrame>
          )}
        </div>

        <aside className="plain-surface space-y-3 rounded-2xl p-4 lg:sticky lg:top-4">
          <div>
            <p className="text-ink-muted text-xs">سفارش برای</p>
            <p className="font-semibold">{desk.customer.name}</p>
            <p className="text-ink-muted text-xs">
              <span dir="ltr">{toPersianDigits(desk.customer.mobile)}</span> ·{" "}
              {desk.customer.group.name}
            </p>
          </div>

          <dl className="border-line space-y-1.5 border-t pt-3 text-sm">
            <div className="flex justify-between">
              <dt className="text-ink-muted">ردیف سبد</dt>
              <dd>{toPersianDigits(lines.length)}</dd>
            </div>
            <div className="flex justify-between font-semibold">
              <dt>{result?.ok === true && chequeMode ? "مبلغ چکی‌ شده" : "جمع"}</dt>
              <dd>
                <Money
                  rial={
                    result?.ok === true && chequeMode
                      ? (result.total_rial ?? 0)
                      : desk.cart.totals.total_rial
                  }
                />
              </dd>
            </div>
            {notes.length > 0 && <Badge tone="danger">خارج از استاندارد</Badge>}
          </dl>
        </aside>
      </div>
    </div>
  );
}

function AddressStep({
  desk,
  addressId,
  setAddressId,
  newAddress,
  setNewAddress,
  note,
  setNote,
}: {
  desk: Desk;
  addressId: number | "new" | null;
  setAddressId: (value: number | "new" | null) => void;
  newAddress: DeskNewAddress;
  setNewAddress: (value: DeskNewAddress) => void;
  note: string;
  setNote: (value: string) => void;
}) {
  return (
    <div className="space-y-4">
      <div className="grid gap-2 sm:grid-cols-2">
        {desk.addresses.map((address) => (
          <button
            key={address.id}
            type="button"
            onClick={() => setAddressId(address.id)}
            aria-pressed={addressId === address.id}
            className={`rounded-xl border-2 p-3 text-start text-sm transition ${
              addressId === address.id
                ? "border-brand bg-brand-tint-2"
                : "border-line hover:border-brand/50"
            }`}
          >
            <span className="block font-medium">
              {address.province}، {address.city}
              {address.is_default && <Badge className="ms-2">پیش‌فرض</Badge>}
            </span>
            <span className="text-ink-muted block">{address.address}</span>
          </button>
        ))}

        <button
          type="button"
          onClick={() => setAddressId("new")}
          aria-pressed={addressId === "new"}
          className={`rounded-xl border-2 border-dashed p-3 text-sm transition ${
            addressId === "new"
              ? "border-brand bg-brand-tint-2"
              : "border-line hover:border-brand/50"
          }`}
        >
          + آدرس تازه
        </button>

        <button
          type="button"
          onClick={() => setAddressId(null)}
          aria-pressed={addressId === null}
          className={`rounded-xl border-2 border-dashed p-3 text-sm transition ${
            addressId === null
              ? "border-brand bg-brand-tint-2"
              : "border-line hover:border-brand/50"
          }`}
        >
          بدون آدرس
        </button>
      </div>

      {addressId === "new" && (
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="استان" required>
            {(props) => (
              <input
                {...props}
                value={newAddress.province}
                onChange={(e) =>
                  setNewAddress({ ...newAddress, province: e.target.value })
                }
                className={inputClass}
              />
            )}
          </Field>
          <Field label="شهر" required>
            {(props) => (
              <input
                {...props}
                value={newAddress.city}
                onChange={(e) => setNewAddress({ ...newAddress, city: e.target.value })}
                className={inputClass}
              />
            )}
          </Field>
          <Field label="نشانی" required className="sm:col-span-2">
            {(props) => (
              <input
                {...props}
                value={newAddress.address}
                onChange={(e) =>
                  setNewAddress({ ...newAddress, address: e.target.value })
                }
                className={inputClass}
              />
            )}
          </Field>
          <Field label="کد پستی">
            {(props) => (
              <input
                {...props}
                value={newAddress.postal_code}
                onChange={(e) =>
                  setNewAddress({ ...newAddress, postal_code: e.target.value })
                }
                inputMode="numeric"
                dir="ltr"
                className={inputClass}
              />
            )}
          </Field>
          <Field label="تلفن گیرنده">
            {(props) => (
              <input
                {...props}
                value={newAddress.phone}
                onChange={(e) => setNewAddress({ ...newAddress, phone: e.target.value })}
                inputMode="tel"
                dir="ltr"
                className={inputClass}
              />
            )}
          </Field>
        </div>
      )}

      <Field label="توضیح سفارش (اختیاری)">
        {(props) => (
          <textarea
            {...props}
            value={note}
            onChange={(event) => setNote(event.target.value)}
            rows={2}
            maxLength={1000}
            className={inputClass}
          />
        )}
      </Field>
    </div>
  );
}

function Review({
  desk,
  result,
  mode,
  cheques,
  later,
  payments,
  addressLabel,
  note,
}: {
  desk: Desk;
  result: ReturnType<typeof useDeskPreview>["data"];
  mode: Mode;
  cheques: { bank: string; dueIso: string; amount: number }[];
  later: boolean;
  payments: DeskPaymentDraft[];
  addressLabel: string | null;
  note: string;
}) {
  const ok = result?.ok === true ? result : null;

  return (
    <div className="space-y-4">
      <div className="border-line divide-line divide-y rounded-xl border text-sm">
        {desk.cart.lines.map((line) => (
          <div
            key={line.id}
            className="flex items-center justify-between gap-3 px-3 py-2"
          >
            <span>
              {line.name}
              <span className="text-ink-muted"> × {toPersianDigits(line.qty)}</span>
            </span>
            <Money rial={line.gross_rial} />
          </div>
        ))}
      </div>

      {ok !== null && (
        <dl className="space-y-1.5 text-sm">
          <ReviewRow
            label="جمع کالاها"
            value={<Money rial={ok.items_gross_rial ?? 0} />}
          />
          <ReviewRow label="ارسال" value={<Money rial={ok.shipping_rial ?? 0} />} />
          <div className="border-line flex justify-between border-t pt-2 text-base font-bold">
            <dt>مبلغ سفارش</dt>
            <dd>
              <Money rial={ok.total_rial ?? 0} />
            </dd>
          </div>

          {mode === "cheque" && (
            <>
              <ReviewRow
                label="سهم چکی"
                value={<Money rial={ok.cheque_portion_rial ?? 0} />}
              />
              <ReviewRow
                label="سهم نقدی"
                value={<Money rial={ok.cash_portion_rial ?? 0} />}
              />
              {ok.term_days !== null && ok.term_days !== undefined && (
                <ReviewRow
                  label="تاریخ تسویه"
                  value={`${toPersianDigits(ok.term_days)} روز`}
                />
              )}
              {ok.markup_percent !== null && ok.markup_percent !== undefined && (
                <ReviewRow
                  label="نرخ افزوده"
                  value={`${formatPercent(ok.markup_percent)}٪`}
                />
              )}
            </>
          )}
        </dl>
      )}

      {mode === "cheque" && later && (
        <p className="text-ink-muted text-sm">
          چک‌ها بعد از ثبت، از صفحهٔ سفارش وارد می‌شوند.
        </p>
      )}

      {cheques.length > 0 && (
        <ul className="border-line divide-line divide-y rounded-xl border text-sm">
          {cheques.map((cheque, index) => (
            <li key={index} className="flex items-center justify-between gap-3 px-3 py-2">
              <span>
                چک {toPersianDigits(index + 1)} · {cheque.bank}
                <span className="text-ink-muted">
                  {" "}
                  · {formatJalaliDate(cheque.dueIso)}
                </span>
              </span>
              <Money rial={cheque.amount} />
            </li>
          ))}
        </ul>
      )}

      {payments.length > 0 && (
        <ul className="border-line divide-line divide-y rounded-xl border text-sm">
          {payments.map((payment, index) => (
            <li
              key={payment.key}
              className="flex items-center justify-between gap-3 px-3 py-2"
            >
              <span>
                پرداخت {toPersianDigits(index + 1)} ·{" "}
                {payment.method === "receipt"
                  ? "فیش بانکی"
                  : payment.method === "card_transfer"
                    ? "کارت‌به‌کارت"
                    : "اعتبار مشتری"}
              </span>
              <Money rial={payment.amount_rial ?? 0} />
            </li>
          ))}
        </ul>
      )}

      <p className="text-ink-muted text-sm">
        آدرس: {addressLabel ?? "بدون آدرس"}
        {note.trim() !== "" && <> · توضیح: {note}</>}
      </p>

      {mode === "cheque" && (ok?.cash_portion_rial ?? 0) > 0 && (
        <p className="text-ink-muted text-xs">
          سهم نقدی بعد از ثبت، از صفحهٔ سفارش (فیش، کارت‌به‌کارت یا اعتبار) پرداخت می‌شود.
        </p>
      )}
    </div>
  );
}

function ReviewRow({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="flex justify-between gap-2">
      <dt className="text-ink-muted">{label}</dt>
      <dd>{value}</dd>
    </div>
  );
}

function Placed({ order, onAnother }: { order: DeskPlacedOrder; onAnother: () => void }) {
  return (
    <div className="plain-surface mx-auto max-w-xl space-y-4 rounded-2xl p-6 text-center">
      <span className="mx-auto grid size-14 place-items-center rounded-full bg-emerald-100 text-2xl text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
        ✓
      </span>
      <h2 className="text-xl font-bold">سفارش {toPersianDigits(order.number)} ثبت شد</h2>
      <p className="text-ink-muted text-sm">
        مبلغ <Money rial={order.total_rial} /> · {order.stage_label}
      </p>

      {order.beyond_standard && (
        <Alert tone="warning" title="این سفارش با حالت غیراستاندارد ثبت شد">
          <ul className="mt-1 list-disc space-y-1 ps-5 text-start">
            {order.beyond_notes.map((entry) => (
              <li key={entry}>{entry}</li>
            ))}
          </ul>
        </Alert>
      )}

      <div className="flex flex-wrap justify-center gap-2">
        <Button asChild>
          <Link href={`/admin/orders?q=${order.number}`}>مشاهدهٔ سفارش و ثبت پرداخت</Link>
        </Button>
        <Button variant="secondary" onClick={onAnother}>
          ثبت سفارش برای مشتری دیگر
        </Button>
      </div>
    </div>
  );
}
