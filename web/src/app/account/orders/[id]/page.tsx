"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { useEffect, useMemo, useState } from "react";

import { OrderTimeline } from "@/components/shop/order-timeline";
import { PaymentInfoCard } from "@/components/shop/payment-info-card";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { JalaliDatePicker } from "@/components/ui/jalali-date-picker";
import { LoadingBlock } from "@/components/ui/spinner";
import {
  accountInvoiceUrl,
  useAccountOrder,
  usePayOrder,
  useWallet,
  type AccountOrderDetail as OrderDetail,
  type PayOrderInput,
} from "@/lib/api/account";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { stageTone } from "@/lib/api/orders";
import { cn } from "@/lib/cn";
import { jalaliIsoToGregorianIso } from "@/lib/jalali";
import {
  formatJalaliDate,
  formatJalaliDateTime,
  formatToman,
  toEnglishDigits,
  toPersianDigits,
} from "@/lib/format";

/** سقف حجم عکس مدرک؛ همان ۵ مگابایتِ AccountPaymentRequest. */
const MAX_DOCUMENT_BYTES = 5 * 1024 * 1024;

/** روش‌های پرداختِ باقیمانده — اعتبار دیگر یک انتخاب نیست، خودکار است. */
type RemainderMethod = "receipt" | "card_transfer" | "cheque";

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
        <Link href="/account/orders" className="text-brand text-sm underline">
          بازگشت به سفارش‌ها
        </Link>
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

          <a
            href={accountInvoiceUrl(data.id)}
            target="_blank"
            rel="noopener"
            className="text-brand ms-auto text-sm hover:underline"
          >
            {data.paid_rial > 0 ? "فاکتور PDF" : "پیش‌فاکتور PDF"}
          </a>
        </div>

        <dl className="grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
          <Cell label="مبلغ کل" value={formatToman(data.total_rial)} />
          <Cell label="پرداخت‌شده" value={formatToman(data.paid_rial)} />
          <Cell
            label="مانده"
            value={formatToman(data.outstanding_rial)}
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
              <Cell label="سهم چکی" value={formatToman(data.cheque_portion_rial)} />
              {!data.cheque_only && (
                <Cell label="سهم نقدی" value={formatToman(data.cash_portion_rial)} />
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
  value: string;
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
 * فرم پرداخت مشتری.
 *
 * **اعتبار دیگر یک روش در کنار بقیه نیست — یک تیک جداست** که پیش‌فرض
 * خاموش است؛ با زدنش تا سقف بدهی خرج می‌شود (خواسته کاربر، ۱۴۰۵/۰۷/۱۳).
 * مبلغ همیشه خودِ سرور حساب می‌کند، نه چیزی که مشتری تایپ کند: اگر
 * اعتبار (در صورت تیک خوردن) کل بدهی را پوشاند همان کافی است، وگرنه
 * فقط مبلغ **باقیمانده** (محاسبه‌شده، نه قابل ویرایش) با روش انتخابی
 * پرداخت می‌شود.
 *
 * چک فقط اگر گروه مشتری اجازه داشته باشد — ولی تصمیم واقعی سمت سرور
 * گرفته می‌شود و اینجا فقط گزینه بی‌فایده نشان داده نمی‌شود.
 */
function PaySections({ order }: { order: OrderDetail }) {
  // سفارش نقدی: همان فرم همیشگی. سفارش چکی: دو بخش جدا، هرکدام با مبلغِ
  // ثابتِ خودش؛ سهم نقدی فقط وقتی هست که سفارش فقط‌چکی نباشد (یا چکی
  // برگشته و بدهی‌اش با روش دیگر هم قابل پرداخت باشد).
  if (order.payment_mode !== "cheque") {
    return <PayForm order={order} side="order" />;
  }

  const hasCash = order.cash_portion_rial > 0 || order.cash_due_rial > 0;

  return (
    <div className="space-y-4">
      <PayForm order={order} side="cheque" />
      {hasCash && <PayForm order={order} side="cash" />}
    </div>
  );
}

/**
 * - `order`: سفارش نقدی؛ کل مانده، روش‌های نقدی.
 * - `cheque`: سهم چکیِ باقی‌مانده؛ فقط فرم چک، مبلغ ثابت.
 * - `cash`: سهم نقدیِ باقی‌مانده؛ فیش، کارت‌به‌کارت و اعتبار، بدون چک.
 */
type PaySide = "order" | "cheque" | "cash";

function PayForm({ order, side }: { order: OrderDetail; side: PaySide }) {
  const pay = usePayOrder(order.id);
  const wallet = useWallet();

  const [pickedMethod, setMethod] = useState<RemainderMethod>("receipt");
  const [reference, setReference] = useState("");
  const [cardLast4, setCardLast4] = useState("");
  const [chequeNumber, setChequeNumber] = useState("");
  const [chequeDueDate, setChequeDueDate] = useState("");
  const [chequeBank, setChequeBank] = useState("");
  const [chequeSayad, setChequeSayad] = useState("");
  const [note, setNote] = useState("");
  const [documentFile, setDocumentFile] = useState<File | null>(null);
  const [useCredit, setUseCredit] = useState(false);
  const [localError, setLocalError] = useState<{ field: string; message: string } | null>(
    null,
  );

  // مبلغ این بخش را سرور حساب کرده (با احتساب پرداخت‌های در انتظار)؛
  // مشتری مبلغ را انتخاب نمی‌کند. چک فقط از سهم چکی، نقد فقط از سهم نقدی.
  const due =
    side === "cheque"
      ? order.cheque_due_rial
      : side === "cash"
        ? order.cash_due_rial
        : order.outstanding_rial;
  const availableCredit = side === "cheque" ? 0 : (wallet.data?.available_rial ?? 0);
  const creditToApply = useCredit ? Math.min(due, availableCredit) : 0;
  const remaining = due - creditToApply;
  const chequeLatest = chequeLatestDate(order);

  const previewUrl = useMemo(
    () => (documentFile === null ? null : URL.createObjectURL(documentFile)),
    [documentFile],
  );
  useEffect(
    () => () => {
      if (previewUrl !== null) URL.revokeObjectURL(previewUrl);
    },
    [previewUrl],
  );

  // فهرست روش‌ها را سرور می‌دهد. بخش چک فقط چک دارد و بقیه بخش‌ها
  // هرگز چک ندارند.
  const methods: { value: RemainderMethod; label: string }[] = [
    { value: "receipt" as const, label: "فیش بانکی" },
    { value: "card_transfer" as const, label: "کارت‌به‌کارت" },
    { value: "cheque" as const, label: "چک" },
  ].filter(
    (one) =>
      order.allowed_methods.includes(one.value) &&
      (side === "cheque" ? one.value === "cheque" : one.value !== "cheque"),
  );

  const method: RemainderMethod =
    side === "cheque"
      ? "cheque"
      : methods.some((one) => one.value === pickedMethod)
        ? pickedMethod
        : (methods[0]?.value ?? "receipt");
  const needsDocument = method === "receipt" || method === "cheque";

  const submit = () => {
    if (remaining > 0 && needsDocument && documentFile === null) {
      setLocalError({ field: "document", message: "عکس فیش یا چک را انتخاب کنید." });
      return;
    }

    if (documentFile !== null && documentFile.size > MAX_DOCUMENT_BYTES) {
      setLocalError({
        field: "document",
        message: "حجم تصویر نباید بیشتر از ۵ مگابایت باشد.",
      });
      return;
    }

    // سرور تاریخ میلادی می‌خواهد؛ انتخاب‌گر شمسی است.
    const dueDateGregorian =
      method === "cheque" && remaining > 0
        ? jalaliIsoToGregorianIso(chequeDueDate)
        : null;

    if (method === "cheque" && remaining > 0 && dueDateGregorian === null) {
      setLocalError({
        field: "cheque_due_date",
        message: "تاریخ سررسید چک را انتخاب کنید.",
      });
      return;
    }

    // همان قاعده‌ی سرور: سررسید حداکثر «تاریخ ثبت + مدت چک».
    if (
      method === "cheque" &&
      remaining > 0 &&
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

    const body: PayOrderInput = {
      use_credit: useCredit,
      note: note === "" ? undefined : note,
      document: documentFile ?? undefined,
    };

    // بدهی کامل با اعتبار پوشانده شده؛ روشی لازم نیست.
    if (remaining > 0) {
      body.method = method;

      if (method === "receipt" || method === "card_transfer") {
        body.reference = reference === "" ? undefined : reference;
      }

      if (method === "card_transfer") {
        body.card_last4 = cardLast4;
      }

      if (method === "cheque") {
        body.cheque_number = chequeNumber;
        body.cheque_due_date = dueDateGregorian ?? undefined;
        body.cheque_bank = chequeBank === "" ? undefined : chequeBank;
        body.cheque_sayad_id = chequeSayad === "" ? undefined : chequeSayad;
      }
    }

    pay.mutate(body);
  };

  if (pay.isSuccess) {
    return (
      <div className="space-y-2">
        <Alert tone="success">
          {side === "cheque"
            ? "چک ثبت شد و در انتظار تأیید است. پس از بررسی، وضعیت سفارش به‌روز می‌شود."
            : pay.data.remainder_payment === null
              ? "پرداخت از اعتبار انجام شد."
              : "اعتبار اعمال شد و باقیمانده ثبت شد؛ در انتظار تأیید است. پس از بررسی، وضعیت سفارش به‌روز می‌شود."}
        </Alert>

        {/* اگر پرداخت رد شود یا مبلغی بماند، مشتری باید بتواند دوباره پرداخت کند. */}
        {due > 0 && (
          <Button
            variant="secondary"
            size="sm"
            onClick={() => {
              pay.reset();
              setDocumentFile(null);
              setReference("");
              setCardLast4("");
              setChequeNumber("");
              setChequeSayad("");
              setNote("");
            }}
          >
            ثبت پرداخت دیگر
          </Button>
        )}
      </div>
    );
  }

  // این بخش قبلاً پر شده و منتظر تأیید است؛ فرمی لازم نیست.
  if (side !== "order" && due === 0) {
    return (
      <section className="glass-card space-y-1 rounded-2xl p-4">
        <h3 className="font-bold">
          {side === "cheque" ? "پرداخت با چک" : "پرداخت نقدی"}
        </h3>
        <p className="text-ink-muted text-sm">
          {side === "cheque"
            ? "چک این سفارش ثبت شده است و پس از بررسی تأیید می‌شود."
            : "پرداخت نقدی این سفارش ثبت شده است و پس از بررسی تأیید می‌شود."}
        </p>
      </section>
    );
  }

  return (
    <section className="glass-card space-y-4 rounded-2xl p-4">
      <h3 className="font-bold">
        {side === "cheque"
          ? "پرداخت با چک"
          : side === "cash"
            ? "پرداخت نقدی"
            : "ثبت پرداخت"}
      </h3>

      {availableCredit > 0 && (
        <label className="border-line flex items-center gap-2 rounded-xl border p-3 text-sm">
          <input
            type="checkbox"
            checked={useCredit}
            onChange={(event) => setUseCredit(event.target.checked)}
          />
          استفاده از اعتبار ({formatToman(availableCredit)})
          {useCredit && (
            <span className="text-brand ms-auto font-medium" data-numeric>
              {formatToman(creditToApply)} کسر می‌شود
            </span>
          )}
        </label>
      )}

      {remaining === 0 ? (
        <p className="text-sm">
          اعتبار شما کل بدهی این سفارش را می‌پوشاند؛ نیازی به روش دیگری نیست.
        </p>
      ) : (
        <>
          <p className="text-sm">
            {side === "cheque"
              ? "مبلغ چک:"
              : side === "cash"
                ? "مبلغ نقدی:"
                : "مبلغ باقیمانده برای پرداخت:"}{" "}
            <span className="font-bold" data-numeric>
              {formatToman(remaining)}
            </span>
          </p>

          {side !== "cheque" && (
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
          )}

          {method === "cheque" && (
            <Alert tone="info">
              <p>
                مبلغ چک ثابت است و سیستم حساب کرده:{" "}
                <span className="font-bold" data-numeric>
                  {formatToman(remaining)}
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
          )}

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
                error={fieldError(pay.error, "card_last4")}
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

            {method !== "cheque" && (
              <Field label="شماره پیگیری" error={fieldError(pay.error, "reference")}>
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
            )}

            {method === "cheque" && (
              <>
                <Field
                  label="شماره چک"
                  required
                  error={fieldError(pay.error, "cheque_number")}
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
                      : fieldError(pay.error, "cheque_due_date")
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
                  error={fieldError(pay.error, "cheque_sayad_id")}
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

                <Field label="بانک" error={fieldError(pay.error, "cheque_bank")}>
                  {(props) => (
                    <input
                      {...props}
                      className={inputClass}
                      value={chequeBank}
                      onChange={(event) => setChequeBank(event.target.value)}
                    />
                  )}
                </Field>
              </>
            )}

            <Field
              label={needsDocument ? "عکس فیش یا چک" : "عکس مدرک پرداخت (اختیاری)"}
              required={needsDocument}
              className="sm:col-span-2"
              error={
                localError?.field === "document"
                  ? localError.message
                  : fieldError(pay.error, "document")
              }
            >
              {(props) => (
                <input
                  {...props}
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  className={inputClass}
                  onChange={(event) => {
                    setDocumentFile(event.target.files?.[0] ?? null);
                    setLocalError(null);
                  }}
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
          </div>
        </>
      )}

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

      <Button loading={pay.isPending} onClick={submit}>
        ثبت پرداخت
      </Button>

      <p className="text-ink-muted text-xs leading-6">
        پرداخت پس از بررسی تأیید می‌شود. تا آن موقع «در انتظار تأیید» می‌ماند و از مانده
        کم نمی‌شود.
      </p>
    </section>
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

            {payment.cheque !== null && payment.cheque.status_label !== null && (
              <Badge tone="neutral">چک: {payment.cheque.status_label}</Badge>
            )}

            <span className="ms-auto font-bold" data-numeric>
              {formatToman(payment.amount_rial)}
            </span>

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
                {formatToman(line.gross_rial)}
              </span>
            </div>

            {line.earned_credit_rial > 0 && (
              <p className="text-ink-muted text-xs">
                اعتبار این ردیف:{" "}
                <span data-numeric>{formatToman(line.earned_credit_rial)}</span>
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
