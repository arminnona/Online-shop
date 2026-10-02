"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import {
  accountInvoiceUrl,
  useAccountOrder,
  usePayOrder,
  useWallet,
} from "@/lib/api/account";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { stageTone, type OrderDetail, type PaymentMethod } from "@/lib/api/orders";
import { cn } from "@/lib/cn";
import {
  formatJalaliDateTime,
  formatToman,
  toEnglishDigits,
  toPersianDigits,
} from "@/lib/format";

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

        {data.cancel_reason !== null && (
          <Alert tone="error">دلیل لغو: {data.cancel_reason}</Alert>
        )}
      </header>

      {data.outstanding_rial > 0 && data.stage !== "cancelled" && (
        <PayForm order={data} />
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

/* ─── ثبت پرداخت ─────────────────────────────────────────────────── */

/**
 * فرم پرداخت مشتری.
 *
 * **مبلغ از پیش با مانده پر می‌شود**، چون پرداخت کامل حالت غالب است و
 * تایپ کردن مبلغ یعنی یک فرصت برای اشتباه. قابل تغییر می‌ماند برای
 * پرداخت جزئی.
 *
 * چک فقط اگر گروه مشتری اجازه داشته باشد — ولی تصمیم واقعی سمت سرور
 * گرفته می‌شود و اینجا فقط گزینه بی‌فایده نشان داده نمی‌شود.
 */
function PayForm({ order }: { order: OrderDetail }) {
  const pay = usePayOrder(order.id);
  const wallet = useWallet();

  const [method, setMethod] = useState<PaymentMethod>("receipt");
  const [amount, setAmount] = useState(String(order.outstanding_rial));
  const [reference, setReference] = useState("");
  const [cardLast4, setCardLast4] = useState("");
  const [chequeNumber, setChequeNumber] = useState("");
  const [chequeDueDate, setChequeDueDate] = useState("");
  const [chequeBank, setChequeBank] = useState("");
  const [note, setNote] = useState("");

  const availableCredit = wallet.data?.available_rial ?? 0;
  const creditCap = Math.min(order.outstanding_rial, availableCredit);

  /*
   | اعتبار فقط وقتی گزینه است که چیزی برای خرج داشته باشد. دکمه‌ای که
   | همیشه حاضر باشد و همیشه با «اعتبار کافی نیست» رد شود، یک گزینه
   | نیست — یک تله است.
   */
  const methods: { value: PaymentMethod; label: string }[] = [
    { value: "receipt", label: "فیش بانکی" },
    { value: "card_transfer", label: "کارت‌به‌کارت" },
    { value: "cheque", label: "چک" },
    ...(availableCredit > 0
      ? [
          {
            value: "credit" as PaymentMethod,
            label: `اعتبار (${formatToman(availableCredit)})`,
          },
        ]
      : []),
  ];

  const submit = () => {
    const body: Record<string, unknown> = {
      method,
      amount_rial: Number(toEnglishDigits(amount)) || 0,
      note: note === "" ? undefined : note,
    };

    if (method === "receipt") {
      body.reference = reference === "" ? undefined : reference;
    }

    if (method === "card_transfer") {
      body.card_last4 = cardLast4;
      body.reference = reference === "" ? undefined : reference;
    }

    if (method === "cheque") {
      body.cheque_number = chequeNumber;
      body.cheque_due_date = chequeDueDate;
      body.cheque_bank = chequeBank === "" ? undefined : chequeBank;
    }

    pay.mutate(body);
  };

  if (pay.isSuccess) {
    return (
      <Alert tone="success">
        {pay.data.status === "approved"
          ? // اعتبار همان لحظه تأییدشده است؛ گفتن «در انتظار بررسی» به
            // پرداختی که دیگر منتظر هیچ‌چیز نیست، دروغ است.
            "پرداخت از اعتبار انجام شد."
          : "پرداخت ثبت شد و در انتظار تأیید است. پس از بررسی، وضعیت سفارش به‌روز می‌شود."}
      </Alert>
    );
  }

  return (
    <section className="glass-card space-y-4 rounded-2xl p-4">
      <h3 className="font-bold">ثبت پرداخت</h3>

      <div className="flex flex-wrap gap-2">
        {methods.map((one) => (
          <button
            key={one.value}
            type="button"
            aria-pressed={method === one.value}
            onClick={() => {
              setMethod(one.value);
              // روی اعتبار، مبلغ خودش را با سقف واقعی هماهنگ می‌کند.
              if (one.value === "credit") {
                setAmount(String(creditCap));
              }
            }}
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

      <div className="grid gap-4 sm:grid-cols-2">
        <Field
          label="مبلغ (ریال)"
          required
          error={fieldError(pay.error, "amount_rial")}
          hint={
            method === "credit"
              ? `حداکثر قابل استفاده: ${formatToman(creditCap)}`
              : undefined
          }
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              inputMode="numeric"
              value={amount}
              onChange={(event) => setAmount(toEnglishDigits(event.target.value))}
            />
          )}
        </Field>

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
                onChange={(event) => setCardLast4(toEnglishDigits(event.target.value))}
              />
            )}
          </Field>
        )}

        {method !== "cheque" && method !== "credit" && (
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
              error={fieldError(pay.error, "cheque_due_date")}
            >
              {(props) => (
                <input
                  {...props}
                  type="date"
                  className={inputClass}
                  dir="ltr"
                  value={chequeDueDate}
                  onChange={(event) => setChequeDueDate(event.target.value)}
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
      </div>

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
              <span className="min-w-0 flex-1 font-medium">{line.item_name}</span>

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

/**
 * خط زمانی سفارش.
 *
 * ردیف «سامانه» هم می‌آید (نام کاربر خالی است): مشتری باید ببیند چه
 * اتفاقی خودکار افتاده، نه فقط کارهای دستی.
 */
function Timeline({ order }: { order: OrderDetail }) {
  if (order.timeline.length === 0) {
    return null;
  }

  return (
    <section className="space-y-2">
      <h3 className="font-bold">خط زمانی</h3>

      <ol className="glass-card space-y-3 rounded-2xl p-4">
        {order.timeline.map((entry) => (
          <li key={entry.id} className="flex gap-3 text-sm">
            <span className="bg-brand mt-1.5 size-2 shrink-0 rounded-full" aria-hidden />

            <div className="min-w-0 flex-1">
              <p className="font-medium">{entry.to_label}</p>
              {entry.note !== null && (
                <p className="text-ink-muted text-xs">{entry.note}</p>
              )}
            </div>

            <span className="text-ink-muted shrink-0 text-xs">
              {formatJalaliDateTime(entry.created_at)}
            </span>
          </li>
        ))}
      </ol>
    </section>
  );
}
