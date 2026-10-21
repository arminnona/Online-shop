"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { useEffect, useMemo, useState, type ReactNode } from "react";

import { ChequeStepper } from "@/components/admin/cheque-review";
import { OrderTimeline } from "@/components/shop/order-timeline";
import { PaymentInfoCard } from "@/components/shop/payment-info-card";
import { ReorderButton } from "@/components/shop/reorder-button";
import { Alert } from "@/components/ui/alert";
import { BackLink } from "@/components/ui/back-link";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { JalaliDatePicker } from "@/components/ui/jalali-date-picker";
import { LoadingBlock } from "@/components/ui/spinner";
import {
  accountInvoiceUrl,
  useAccountOrder,
  usePayOrder,
  usePayOrderBatch,
  useWallet,
  type AccountOrderDetail as OrderDetail,
  type PayBatchInput,
  type PayOrderInput,
} from "@/lib/api/account";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { stageTone } from "@/lib/api/orders";
import { cn } from "@/lib/cn";
import { jalaliIsoToGregorianIso } from "@/lib/jalali";
import {
  formatJalaliDate,
  formatJalaliDateTime,
  toEnglishDigits,
  toPersianDigits,
} from "@/lib/format";

import { Money } from "@/components/ui/money";
/** سقف حجم عکس مدرک؛ همان ۵ مگابایتِ AccountPaymentRequest. */
const MAX_DOCUMENT_BYTES = 5 * 1024 * 1024;

/** روش‌های پرداختِ باقیمانده — اعتبار دیگر یک انتخاب نیست، خودکار است. */
type RemainderMethod = "receipt" | "card_transfer";

/**
 * صفحه یک سفارش در پنل مشتری.
 *
 * **سه چیز، به همین ترتیب:** مانده پرداخت و فرم پرداخت، ردیف‌ها، و خط
 * زمانی. مشتری که این صفحه را باز می‌کند معمولاً آمده پول بدهد یا
 * بپرسد «کجاست»؛ هر دو باید بالا باشند.
 *
 * **سود و قیمت خرید شرکا در پاسخ این مسیر نیست** — سرور آن‌ها را
 * برمی‌دارد. پنهان کردن در فرانت کافی نبود: داده در شبکه می‌رفت.
 *
 * @see docs/SPEC.md بخش ۱۴ و ۱۸
 */
export default function AccountOrderPage() {
  const params = useParams<{ id: string }>();
  const id = Number(params.id);

  const order = useAccountOrder(Number.isFinite(id) ? id : null);

  if (order.isLoading) {
    return <LoadingBlock />;
  }

  if (order.isError || order.data === undefined) {
    return (
      <div className="space-y-4">
        <Alert tone="error">
          {order.isError ? errorMessage(order.error) : "این سفارش پیدا نشد."}
        </Alert>
        <BackLink fallback="/account/orders" className="text-brand text-sm underline">
          بازگشت
        </BackLink>
      </div>
    );
  }

  const data = order.data;

  return (
    <div className="space-y-6">
      <header className="glass-card space-y-3 rounded-2xl p-4">
        <div className="flex flex-wrap items-center gap-2">
          <h2 className="font-bold" dir="ltr" data-numeric>
            {data.number}
          </h2>

          <Badge tone={stageTone(data.stage)}>{data.stage_label}</Badge>
          {data.is_overdue && <Badge tone="danger">معوق</Badge>}

          <Link
            href={`/account/tickets/new?order=${data.id}`}
            className="text-ink-muted ms-auto text-sm hover:underline"
          >
            پشتیبانی
          </Link>

          <a
            href={accountInvoiceUrl(data.id)}
            target="_blank"
            rel="noopener"
            className="text-brand text-sm hover:underline"
          >
            {data.paid_rial > 0 ? "فاکتور PDF" : "پیش‌فاکتور PDF"}
          </a>
        </div>

        <ReorderButton orderId={data.id} />

        <dl className="grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
          <Cell label="مبلغ کل" value=<Money rial={data.total_rial} /> />
          <Cell label="پرداخت‌شده" value=<Money rial={data.paid_rial} /> />
          <Cell
            label="مانده"
            value=<Money rial={data.outstanding_rial} />
            urgent={data.outstanding_rial > 0}
          />
          <Cell
            label="مهلت پرداخت"
            value={
              data.payment_due_at === null
                ? "—"
                : formatJalaliDateTime(data.payment_due_at)
            }
          />
        </dl>

        <dl className="grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
          <Cell
            label="نوع پرداخت"
            value={data.payment_mode === "cheque" ? "چکی" : "نقدی"}
          />
          {data.payment_mode === "cheque" && (
            <>
              <Cell label="سهم چکی" value=<Money rial={data.cheque_portion_rial} /> />
              {!data.cheque_only && (
                <Cell label="سهم نقدی" value=<Money rial={data.cash_portion_rial} /> />
              )}
              <Cell
                label="مدت چک"
                value={
                  data.cheque_max_days === null
                    ? "—"
                    : `حداکثر ${toPersianDigits(data.cheque_max_days)} روز پس از ثبت`
                }
              />
            </>
          )}
        </dl>

        {data.awaiting_cheque_settlement && (
          <Alert tone="info">
            در انتظار پاس شدن چک: سفارش ارسال شده است و پس از پاس شدن چک‌ها بسته می‌شود.
          </Alert>
        )}

        {data.cancel_reason !== null && (
          <Alert tone="error">دلیل لغو: {data.cancel_reason}</Alert>
        )}
      </header>

      {data.outstanding_rial > 0 && data.stage !== "cancelled" && (
        <PaySections order={data} />
      )}

      <Payments order={data} />

      <Lines order={data} />

      <Timeline order={data} />
    </div>
  );
}

function Cell({
  label,
  value,
  urgent = false,
}: {
  label: string;
  value: ReactNode;
  urgent?: boolean;
}) {
  return (
    <div>
      <dt className="text-ink-muted text-xs">{label}</dt>
      <dd
        className={cn("font-medium", urgent && "text-amber-700 dark:text-amber-400")}
        data-numeric
      >
        {value}
      </dd>
    </div>
  );
}

/**
 * آخرین سررسید مجاز چک، به‌صورت `YYYY-MM-DD` به وقت تهران:
 * تاریخ ثبت سفارش + مدت چک (همان `RecordPayment::assertChequeTerms`).
 */
function chequeLatestDate(order: OrderDetail): string | null {
  // سفارش رأس‌دار: دیرترین تاریخی که رأس چک‌ها را از تاریخ تسویه رد نکند.
  if (order.cheque_window != null) return order.cheque_window.latest_date;

  if (order.payment_mode !== "cheque" || order.cheque_max_days === null) return null;

  const placed = new Date(order.placed_at);
  placed.setUTCDate(placed.getUTCDate() + order.cheque_max_days);

  return new Intl.DateTimeFormat("en-CA", {
    timeZone: "Asia/Tehran",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(placed);
}

/* ─── ثبت پرداخت ─────────────────────────────────────────────────── */

/**
 * فرم پرداخت مشتری — **یک دکمه‌ی «ثبت پرداخت» برای همه‌ی بخش‌ها.**
 *
 * - سفارش نقدی: یک بخش (کل مانده) و همان endpoint قدیمی.
 * - سفارش چکی: بخش‌های «پرداخت با چک» و «پرداخت نقدی» جدا و هرکدام با مبلغ
 *   ثابتِ خودش، ولی با یک دکمه و یک درخواست اتمیک (`usePayOrderBatch`).
 *   فقط بخش‌هایی که هنوز باز است نشان داده می‌شود (چک برگشتی بخش خودش
 *   را دوباره باز می‌کند)؛ تا وقتی هر بخشِ باز کامل نشده، دکمه غیرفعال است.
 *
 * **اعتبار یک تیک جداست** (پیش‌فرض خاموش) و فقط روی بخش نقدی اعمال می‌شود.
 * مبلغ‌ها را همیشه سرور حساب می‌کند، نه چیزی که مشتری تایپ کند.
 */
function PaySections({ order }: { order: OrderDetail }) {
  const isChequeOrder = order.payment_mode === "cheque";

  const single = usePayOrder(order.id);
  const batch = usePayOrderBatch(order.id);
  const pay = isChequeOrder ? batch : single;
  const wallet = useWallet();

  // مبلغ هر بخش را سرور حساب کرده (با احتساب پرداخت‌های در انتظار).
  const chequeDue = isChequeOrder ? order.cheque_due_rial : 0;
  const cashDue = isChequeOrder ? order.cash_due_rial : order.outstanding_rial;
  const chequeOpen = chequeDue > 0;
  const cashOpen = cashDue > 0;
  const chequeLatest = chequeLatestDate(order);

  const [pickedMethod, setMethod] = useState<RemainderMethod>("receipt");
  const [reference, setReference] = useState("");
  const [cardLast4, setCardLast4] = useState("");
  const [cashFile, setCashFile] = useState<File | null>(null);
  const [useCredit, setUseCredit] = useState(false);

  const [chequeNumber, setChequeNumber] = useState("");
  const [chequeDueDate, setChequeDueDate] = useState("");
  const [chequeBank, setChequeBank] = useState("");
  const [chequeSayad, setChequeSayad] = useState("");
  const [chequeFile, setChequeFile] = useState<File | null>(null);

  const [note, setNote] = useState("");
  const [localError, setLocalError] = useState<{ field: string; message: string } | null>(
    null,
  );

  const availableCredit = cashOpen ? (wallet.data?.available_rial ?? 0) : 0;
  const creditToApply = useCredit ? Math.min(cashDue, availableCredit) : 0;
  const cashRemaining = cashDue - creditToApply;

  // فهرست روش‌های نقدی را سرور می‌دهد؛ چک هیچ‌وقت جزو آن نیست.
  const methods: { value: RemainderMethod; label: string }[] = [
    { value: "receipt" as const, label: "فیش بانکی" },
    { value: "card_transfer" as const, label: "کارت‌به‌کارت" },
  ].filter((one) => order.allowed_methods.includes(one.value));

  const method: RemainderMethod = methods.some((one) => one.value === pickedMethod)
    ? pickedMethod
    : (methods[0]?.value ?? "receipt");

  // کامل‌بودن هر بخش (همان چیزی که سرور الزامی می‌داند).
  const chequeComplete =
    chequeNumber.trim() !== "" &&
    jalaliIsoToGregorianIso(chequeDueDate) !== null &&
    chequeFile !== null;
  const cashComplete =
    cashRemaining === 0 ||
    (method === "receipt"
      ? cashFile !== null
      : method === "card_transfer"
        ? cardLast4.length === 4
        : false);

  const incomplete = [
    ...(chequeOpen && !chequeComplete ? ["چک"] : []),
    ...(cashOpen && !cashComplete ? ["پرداخت نقدی"] : []),
  ];
  const hint =
    incomplete.length === 0
      ? null
      : incomplete.length === 2
        ? "برای ثبت، هر دو بخش چک و پرداخت نقدی را کامل کنید."
        : `بخش ${incomplete[0]} هنوز کامل نیست.`;

  const submit = () => {
    for (const [file, field] of [
      [chequeOpen ? chequeFile : null, "cheque_document"],
      [cashOpen ? cashFile : null, "cash_document"],
    ] as const) {
      if (file !== null && file.size > MAX_DOCUMENT_BYTES) {
        setLocalError({ field, message: "حجم تصویر نباید بیشتر از ۵ مگابایت باشد." });
        return;
      }
    }

    // سرور تاریخ میلادی می‌خواهد؛ انتخاب‌گر شمسی است.
    const dueDateGregorian = chequeOpen ? jalaliIsoToGregorianIso(chequeDueDate) : null;

    if (chequeOpen && dueDateGregorian === null) {
      setLocalError({
        field: "cheque_due_date",
        message: "تاریخ سررسید چک را انتخاب کنید.",
      });
      return;
    }

    // همان قاعده‌ی سرور: سررسید حداکثر «تاریخ ثبت + مدت چک».
    if (
      chequeOpen &&
      dueDateGregorian !== null &&
      chequeLatest !== null &&
      dueDateGregorian > chequeLatest
    ) {
      setLocalError({
        field: "cheque_due_date",
        message: `سررسید چک نباید از ${formatJalaliDate(`${chequeLatest}T12:00:00+03:30`)} (${toPersianDigits(order.cheque_max_days ?? 0)} روز پس از ثبت سفارش) دیرتر باشد.`,
      });
      return;
    }

    setLocalError(null);

    const trimmedNote = note === "" ? undefined : note;

    if (!isChequeOrder) {
      const body: PayOrderInput = {
        use_credit: useCredit,
        note: trimmedNote,
        document: cashFile ?? undefined,
      };

      // بدهی کامل با اعتبار پوشانده شده؛ روشی لازم نیست.
      if (cashRemaining > 0) {
        body.method = method;
        body.reference = reference === "" ? undefined : reference;

        if (method === "card_transfer") {
          body.card_last4 = cardLast4;
        }
      }

      single.mutate(body);
      return;
    }

    const body: PayBatchInput = {};

    if (chequeOpen && dueDateGregorian !== null) {
      body.cheque = {
        cheque_number: chequeNumber.trim(),
        cheque_due_date: dueDateGregorian,
        cheque_bank: chequeBank === "" ? undefined : chequeBank,
        cheque_sayad_id: chequeSayad === "" ? undefined : chequeSayad,
        note: trimmedNote,
        document: chequeFile ?? undefined,
      };
    }

    if (cashOpen) {
      body.cash = {
        use_credit: useCredit,
        note: trimmedNote,
        document: cashFile ?? undefined,
      };

      if (cashRemaining > 0) {
        body.cash.method = method === "card_transfer" ? "card_transfer" : "receipt";
        body.cash.reference = reference === "" ? undefined : reference;

        if (method === "card_transfer") {
          body.cash.card_last4 = cardLast4;
        }
      }
    }

    batch.mutate(body);
  };

  const reset = () => {
    pay.reset();
    setChequeFile(null);
    setCashFile(null);
    setReference("");
    setCardLast4("");
    setChequeNumber("");
    setChequeSayad("");
    setNote("");
  };

  if (pay.isSuccess) {
    const creditOnly =
      !isChequeOrder && single.data?.remainder_payment === null && single.isSuccess;

    return (
      <div className="space-y-2">
        <Alert tone="success">
          {creditOnly
            ? "پرداخت از اعتبار انجام شد."
            : "پرداخت ثبت شد و در انتظار تأیید است. پس از بررسی، وضعیت سفارش به‌روز می‌شود."}
        </Alert>

        {/* اگر پرداخت رد شود یا مبلغی بماند، مشتری باید بتواند دوباره پرداخت کند. */}
        {(chequeOpen || cashOpen) && (
          <Button variant="secondary" size="sm" onClick={reset}>
            ثبت پرداخت دیگر
          </Button>
        )}
      </div>
    );
  }

  // هر بخش قبلاً پر شده و منتظر تأیید است؛ فرمی لازم نیست.
  if (!chequeOpen && !cashOpen) {
    return (
      <section className="glass-card rounded-2xl p-4">
        <p className="text-ink-muted text-sm">
          پرداخت‌های ثبت‌شده‌ی این سفارش پس از بررسی تأیید می‌شوند.
        </p>
      </section>
    );
  }

  const documentError = (side: "cheque" | "cash") =>
    localError?.field === `${side}_document`
      ? localError.message
      : fieldError(pay.error, isChequeOrder ? `${side}.document` : "document");

  // همه‌ی بخش‌ها (چک، نقدی، توضیح و دکمه) در یک کارت‌اند تا مشتری
  // دکمه‌ی «ثبت پرداخت» را در انتهای همان فرم ببیند و جا نیندازد.
  return (
    <section className="glass-card space-y-6 rounded-2xl p-4">
      {chequeOpen && (
        <div className="space-y-4">
          <h3 className="font-bold">پرداخت با چک</h3>

          <Alert tone="info">
            <p>
              مبلغ چک ثابت است و سیستم حساب کرده:{" "}
              <span className="font-bold" data-numeric>
                <Money rial={chequeDue} />
              </span>
              .
            </p>
            {order.cheque_max_days !== null && (
              <p className="mt-1">
                سررسید چک حداکثر {toPersianDigits(order.cheque_max_days)} روز بعد از ثبت
                سفارش
                {chequeLatest !== null &&
                  ` (تا ${formatJalaliDate(`${chequeLatest}T12:00:00+03:30`)})`}{" "}
                است.
              </p>
            )}
          </Alert>

          <PaymentInfoCard
            method="cheque"
            allowedMethods={order.allowed_methods}
            title="اطلاعات پرداخت با چک"
          />

          <div className="grid gap-4 sm:grid-cols-2">
            <Field
              label="شماره چک"
              required
              error={fieldError(pay.error, "cheque.cheque_number")}
            >
              {(props) => (
                <input
                  {...props}
                  className={inputClass}
                  dir="ltr"
                  value={chequeNumber}
                  onChange={(event) =>
                    setChequeNumber(toEnglishDigits(event.target.value))
                  }
                />
              )}
            </Field>

            <Field
              label="تاریخ سررسید"
              required
              error={
                localError?.field === "cheque_due_date"
                  ? localError.message
                  : fieldError(pay.error, "cheque.cheque_due_date")
              }
            >
              {(props) => (
                <JalaliDatePicker
                  {...props}
                  value={chequeDueDate}
                  onChange={setChequeDueDate}
                />
              )}
            </Field>

            <Field
              label="شناسه صیاد چک"
              error={fieldError(pay.error, "cheque.cheque_sayad_id")}
            >
              {(props) => (
                <input
                  {...props}
                  className={inputClass}
                  dir="ltr"
                  inputMode="numeric"
                  maxLength={16}
                  value={chequeSayad}
                  onChange={(event) =>
                    setChequeSayad(toEnglishDigits(event.target.value))
                  }
                />
              )}
            </Field>

            <Field label="بانک" error={fieldError(pay.error, "cheque.cheque_bank")}>
              {(props) => (
                <input
                  {...props}
                  className={inputClass}
                  value={chequeBank}
                  onChange={(event) => setChequeBank(event.target.value)}
                />
              )}
            </Field>

            <DocumentField
              label="عکس چک"
              required
              file={chequeFile}
              onChange={(file) => {
                setChequeFile(file);
                setLocalError(null);
              }}
              error={documentError("cheque")}
            />
          </div>
        </div>
      )}

      {cashOpen && (
        <div className={`space-y-4 ${chequeOpen ? "border-line border-t pt-6" : ""}`}>
          <h3 className="font-bold">{isChequeOrder ? "پرداخت نقدی" : "ثبت پرداخت"}</h3>

          {availableCredit > 0 && (
            <label className="border-line flex items-center gap-2 rounded-xl border p-3 text-sm">
              <input
                type="checkbox"
                checked={useCredit}
                onChange={(event) => setUseCredit(event.target.checked)}
              />
              استفاده از اعتبار (<Money rial={availableCredit} />)
              {useCredit && (
                <span className="text-brand ms-auto font-medium" data-numeric>
                  <Money rial={creditToApply} /> کسر می‌شود
                </span>
              )}
            </label>
          )}

          {cashRemaining === 0 ? (
            <p className="text-sm">
              اعتبار هدیهٔ شما کل این بخش را می‌پوشاند؛ نیازی به روش دیگری نیست.
            </p>
          ) : (
            <>
              <p className="text-sm">
                {isChequeOrder ? "مبلغ نقدی:" : "مبلغ باقیمانده برای پرداخت:"}{" "}
                <span className="font-bold" data-numeric>
                  <Money rial={cashRemaining} />
                </span>
              </p>

              <div className="flex flex-wrap gap-2">
                {methods.map((one) => (
                  <button
                    key={one.value}
                    type="button"
                    aria-pressed={method === one.value}
                    onClick={() => setMethod(one.value)}
                    className={cn(
                      "rounded-xl border px-3 py-1.5 text-sm transition",
                      method === one.value
                        ? "bg-brand border-brand text-white"
                        : "border-line hover:bg-page-tint",
                    )}
                  >
                    {one.label}
                  </button>
                ))}
              </div>

              <PaymentInfoCard
                method={method}
                allowedMethods={order.allowed_methods}
                title="اطلاعات پرداخت این روش"
              />

              <div className="grid gap-4 sm:grid-cols-2">
                {method === "card_transfer" && (
                  <Field
                    label="چهار رقم آخر کارت"
                    required
                    error={fieldError(
                      pay.error,
                      isChequeOrder ? "cash.card_last4" : "card_last4",
                    )}
                  >
                    {(props) => (
                      <input
                        {...props}
                        className={inputClass}
                        dir="ltr"
                        inputMode="numeric"
                        maxLength={4}
                        value={cardLast4}
                        onChange={(event) =>
                          setCardLast4(toEnglishDigits(event.target.value))
                        }
                      />
                    )}
                  </Field>
                )}

                <Field
                  label="شماره پیگیری"
                  error={fieldError(
                    pay.error,
                    isChequeOrder ? "cash.reference" : "reference",
                  )}
                >
                  {(props) => (
                    <input
                      {...props}
                      className={inputClass}
                      dir="ltr"
                      value={reference}
                      onChange={(event) => setReference(event.target.value)}
                    />
                  )}
                </Field>

                <DocumentField
                  label={method === "receipt" ? "عکس فیش" : "عکس مدرک پرداخت (اختیاری)"}
                  required={method === "receipt"}
                  file={cashFile}
                  onChange={(file) => {
                    setCashFile(file);
                    setLocalError(null);
                  }}
                  error={documentError("cash")}
                />
              </div>
            </>
          )}
        </div>
      )}

      <div className="border-line space-y-4 border-t pt-6">
        <Field label="توضیح" error={fieldError(pay.error, "note")}>
          {(props) => (
            <textarea
              {...props}
              rows={2}
              className={inputClass}
              value={note}
              onChange={(event) => setNote(event.target.value)}
            />
          )}
        </Field>

        {pay.isError && <Alert tone="error">{errorMessage(pay.error)}</Alert>}

        {hint !== null && (
          <p className="text-sm text-amber-700 dark:text-amber-400">{hint}</p>
        )}

        <Button loading={pay.isPending} disabled={hint !== null} onClick={submit}>
          ثبت پرداخت
        </Button>

        <p className="text-ink-muted text-xs leading-6">
          پرداخت پس از بررسی تأیید می‌شود. تا آن موقع «در انتظار تأیید» می‌ماند و از مانده
          کم نمی‌شود.
        </p>
      </div>
    </section>
  );
}

/** انتخاب عکس مدرک، با پیش‌نمایش. */
function DocumentField({
  label,
  required,
  file,
  onChange,
  error,
}: {
  label: string;
  required: boolean;
  file: File | null;
  onChange: (file: File | null) => void;
  error: string | undefined;
}) {
  const previewUrl = useMemo(
    () => (file === null ? null : URL.createObjectURL(file)),
    [file],
  );
  useEffect(
    () => () => {
      if (previewUrl !== null) URL.revokeObjectURL(previewUrl);
    },
    [previewUrl],
  );

  return (
    <>
      <Field label={label} required={required} className="sm:col-span-2" error={error}>
        {(props) => (
          <input
            {...props}
            type="file"
            accept="image/jpeg,image/png,image/webp"
            className={inputClass}
            onChange={(event) => onChange(event.target.files?.[0] ?? null)}
          />
        )}
      </Field>

      {previewUrl !== null && (
        // eslint-disable-next-line @next/next/no-img-element
        <img
          src={previewUrl}
          alt="پیش‌نمایش مدرک"
          className="border-line max-h-48 rounded-xl border sm:col-span-2"
        />
      )}
    </>
  );
}

/* ─── بخش‌های نمایشی ─────────────────────────────────────────────── */

function Payments({ order }: { order: OrderDetail }) {
  if (order.payments.length === 0) {
    return null;
  }

  return (
    <section className="space-y-2">
      <h3 className="font-bold">پرداخت‌ها</h3>

      <ul className="glass-card divide-line divide-y rounded-2xl">
        {order.payments.map((payment) => (
          <li key={payment.id} className="flex flex-wrap items-center gap-2 p-3 text-sm">
            <span className="font-medium">{payment.method_label}</span>

            <Badge
              tone={
                payment.status === "approved"
                  ? "success"
                  : payment.status === "rejected"
                    ? "danger"
                    : "warning"
              }
            >
              {payment.status_label}
            </Badge>

            {payment.cheque !== null &&
              payment.cheque.review === undefined &&
              payment.cheque.status_label !== null && (
                <Badge tone="neutral">چک: {payment.cheque.status_label}</Badge>
              )}

            <span className="ms-auto font-bold" data-numeric>
              <Money rial={payment.amount_rial} />
            </span>

            {payment.cheque?.review !== undefined && (
              <div className="w-full space-y-1.5 pt-1">
                <div
                  className="text-ink-muted flex flex-wrap gap-x-3 text-xs"
                  data-numeric
                >
                  {payment.cheque.due_date !== null && (
                    <span>
                      سررسید{" "}
                      {formatJalaliDate(`${payment.cheque.due_date}T12:00:00+03:30`)}
                    </span>
                  )}
                  {payment.cheque.bank !== null && <span>{payment.cheque.bank}</span>}
                  <span className="text-ink font-semibold">
                    {payment.cheque.review.stage_label}
                  </span>
                </div>
                <ChequeStepper stage={payment.cheque.review.stage} />
              </div>
            )}

            {payment.reject_reason !== null && (
              <p className="w-full text-xs text-rose-600 dark:text-rose-400">
                دلیل رد: {payment.reject_reason}
              </p>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
}

function Lines({ order }: { order: OrderDetail }) {
  return (
    <section className="space-y-2">
      <h3 className="font-bold">کالاها</h3>

      <ul className="glass-card divide-line divide-y rounded-2xl">
        {order.lines.map((line) => (
          <li key={line.id} className="space-y-1 p-3 text-sm">
            <div className="flex flex-wrap items-baseline gap-2">
              <span className="min-w-0 flex-1 font-medium">
                {line.item_name}
                {line.price_type === "cheque" && (
                  <Badge tone="brand" className="ms-2">
                    قیمت چکی
                  </Badge>
                )}
              </span>

              <span className="text-ink-muted" data-numeric>
                {toPersianDigits(line.qty)} {line.unit_name ?? "عدد"}
              </span>

              <span className="font-bold" data-numeric>
                <Money rial={line.gross_rial} />
              </span>
            </div>

            {line.earned_credit_rial > 0 && (
              <p className="text-ink-muted text-xs">
                اعتبار این ردیف:{" "}
                <span data-numeric>
                  <Money rial={line.earned_credit_rial} />
                </span>
              </p>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
}

function Timeline({ order }: { order: OrderDetail }) {
  if (order.timeline.length === 0) {
    return null;
  }

  return (
    <section className="space-y-2">
      <h3 className="font-bold">خط زمانی</h3>
      <OrderTimeline stage={order.stage} history={order.timeline} />
    </section>
  );
}
