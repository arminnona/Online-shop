"use client";

import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { useMemo, useState } from "react";

import {
  CashPaymentFields,
  MAX_DOCUMENT_BYTES,
  cashReady,
  cashRemaining,
  effectiveMethod,
  emptyCashDraft,
  type CashDraft,
} from "@/components/shop/cash-payment-fields";
import {
  ChequeBuilder,
  draftDueDate,
  presetCheques,
  type ChequeDraft,
} from "@/components/shop/cheque/cheque-builder";
import { PaymentTimer } from "@/components/shop/payment-timer";
import { Steps } from "@/components/shop/steps";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Money } from "@/components/ui/money";
import {
  useAccountOrder,
  usePayOrderBatch,
  useWallet,
  type AccountOrderDetail,
  type PayBatchInput,
} from "@/lib/api/account";
import { errorMessage, fieldError } from "@/lib/api/errors";
import {
  daysBetween,
  dueLabel,
  durationLabel,
  tehranToday,
  weightedDay,
} from "@/lib/cheque-math";

/**
 * مرحلهٔ «چک و تسویه» — پس از «رزرو کالا».
 *
 * کالاها همین حالا رزرو و قیمت قفل شده‌اند، پس مشتری چک یا فیشی برای کالایی که
 * وسط کار ناموجود شود نمی‌نویسد. چک‌ها (همان فرم چند چکی) و سهم نقدی با یک
 * درخواست اتمیک ثبت می‌شوند و سفارش به بررسی پرداخت می‌رود. تایمر، مهلت گروه
 * مشتری است؛ پس از آن سفارشِ بی‌پرداخت خودکار لغو می‌شود.
 *
 * فقط برای سفارشی که هنوز هیچ پرداختی ندارد؛ بقیه به صفحهٔ سفارش می‌روند.
 */
export default function CheckoutPayPage() {
  const params = useParams<{ id: string }>();
  const id = Number(params.id);
  const order = useAccountOrder(Number.isFinite(id) ? id : null);

  if (order.isLoading) {
    return (
      <div className="space-y-6" aria-hidden>
        <Steps current={3} />
        <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
          <div className="skeleton h-72 rounded-3xl" />
          <div className="skeleton h-56 rounded-3xl" />
        </div>
      </div>
    );
  }

  if (order.isError || order.data === undefined) {
    return (
      <Alert tone="error">
        {order.isError ? errorMessage(order.error) : "این سفارش پیدا نشد."}
      </Alert>
    );
  }

  const data = order.data;
  const chequeOpen = data.cheque_due_rial > 0;
  const cashOpen = data.cash_due_rial > 0;
  const fresh =
    data.stage === "awaiting_payment" &&
    (chequeOpen || cashOpen) &&
    (!chequeOpen || data.cheque_due_rial === data.cheque_portion_rial);

  if (!fresh) {
    return (
      <div className="space-y-4">
        <Steps current={3} />
        <Alert tone="info">
          {data.stage === "cancelled"
            ? "این سفارش لغو شده است."
            : "پرداخت این سفارش ثبت شده یا باید از صفحهٔ سفارش ادامه پیدا کند."}{" "}
          <Link href={`/account/orders/${data.id}`} className="font-bold underline">
            رفتن به صفحهٔ سفارش
          </Link>
        </Alert>
      </div>
    );
  }

  return <PayForm order={data} />;
}

function PayForm({ order }: { order: AccountOrderDetail }) {
  const router = useRouter();
  const pay = usePayOrderBatch(order.id);
  const wallet = useWallet();

  const chequeOpen = order.cheque_due_rial > 0;
  const cashOpen = order.cash_due_rial > 0;
  const portion = order.cheque_portion_rial;

  // روزهای چک از امروز شمرده می‌شوند ولی رأس و سقف از روز ثبت سفارش؛ اگر روز
  // عوض شده باشد (مهلت‌های چندساعته)، همان مقدار از هر دو کم می‌شود.
  const placedDay = useMemo(
    () =>
      new Intl.DateTimeFormat("en-CA", {
        timeZone: "Asia/Tehran",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
      }).format(new Date(order.placed_at)),
    [order.placed_at],
  );
  const elapsed = Math.max(0, daysBetween(placedDay, tehranToday()));
  const termDays = Math.max(0, (order.cheque_term_days ?? 0) - elapsed);
  const singleMax = Math.max(0, (order.cheque_max_days ?? 0) - elapsed);

  const defaultCheques = useMemo(
    () => (chequeOpen ? presetCheques(1, portion, termDays, singleMax) : []),
    [chequeOpen, portion, termDays, singleMax],
  );
  const [drafts, setDrafts] = useState<ChequeDraft[] | null>(null);
  const cheques = drafts ?? defaultCheques;

  const [cash, setCash] = useState<CashDraft>(emptyCashDraft);
  const [localError, setLocalError] = useState<string | null>(null);
  const availableCredit = cashOpen ? (wallet.data?.available_rial ?? 0) : 0;

  const scheduled = cheques.map((d) => ({ amount: d.amount ?? 0, day: d.day }));
  const chequesReady =
    !chequeOpen ||
    (scheduled.reduce((t, c) => t + c.amount, 0) === portion &&
      weightedDay(scheduled) <= termDays + 1e-9 &&
      cheques.every(
        (d) =>
          (d.amount ?? 0) > 0 &&
          d.day >= 0 &&
          d.day <= singleMax &&
          d.sayad.length === 16 &&
          d.bank !== "" &&
          d.image !== null,
      ));
  const cashOk =
    !cashOpen ||
    cashReady(cash, order.cash_due_rial, availableCredit, order.allowed_methods);

  const submit = () => {
    const files = [...cheques.map((d) => d.image), cashOpen ? cash.file : null];
    if (files.some((file) => file != null && file.size > MAX_DOCUMENT_BYTES)) {
      setLocalError("حجم هر تصویر نباید بیشتر از ۵ مگابایت باشد.");
      return;
    }
    setLocalError(null);

    const body: PayBatchInput = {};

    if (chequeOpen) {
      body.cheques = cheques.map((d) => ({
        amount_rial: d.amount ?? 0,
        due_date: draftDueDate(d.day),
        sayad_id: d.sayad,
        bank: d.bank,
        number: d.number,
        image: d.image,
      }));
    }

    if (cashOpen) {
      const method = effectiveMethod(cash, order.allowed_methods);
      body.cash = {
        use_credit: cash.useCredit,
        document: cash.file ?? undefined,
      };

      if (cashRemaining(cash, order.cash_due_rial, availableCredit) > 0) {
        body.cash.method = method;
        body.cash.reference = cash.reference === "" ? undefined : cash.reference;
        if (method === "card_transfer") body.cash.card_last4 = cash.cardLast4;
      }
    }

    pay.mutate(body, {
      onSuccess: () => router.replace(`/account/orders/${order.id}`),
    });
  };

  return (
    <div className="space-y-6">
      <Steps current={3} />

      <h1 className="text-2xl font-bold">چک و تسویه</h1>

      {order.payment_due_at !== null && <PaymentTimer dueAt={order.payment_due_at} />}

      <div className="grid gap-6 lg:grid-cols-[1fr_20rem] lg:items-start">
        <div className="space-y-6">
          {chequeOpen && (
            <section className="space-y-3">
              <div className="glass-card flex flex-wrap items-center gap-3 rounded-3xl p-4 text-sm">
                <span className="bg-brand inline-block size-2 animate-pulse rounded-full" />
                <span className="text-ink-muted">رأس چک‌ها:</span>
                <b>{dueLabel(termDays, true)}</b>
                <span className="text-ink-muted text-xs">
                  ({durationLabel(termDays)})
                </span>
              </div>

              <ChequeBuilder
                portion={portion}
                termDays={termDays}
                singleMaxDays={singleMax}
                maxCount={order.cheque_rules?.max_count ?? 0}
                minAmount={order.cheque_rules?.min_amount_rial ?? 0}
                drafts={cheques}
                onChange={setDrafts}
                serverError={(field) => fieldError(pay.error, field)}
              />
            </section>
          )}

          {cashOpen && (
            <section className="glass-card rounded-3xl p-4">
              <CashPaymentFields
                title={chequeOpen ? "پرداخت سهم نقدی" : "پرداخت"}
                amountLabel={chequeOpen ? "مبلغ نقدی:" : "مبلغ قابل پرداخت:"}
                due={order.cash_due_rial}
                availableCredit={availableCredit}
                allowedMethods={order.allowed_methods}
                draft={cash}
                onChange={(next) => {
                  setCash(next);
                  setLocalError(null);
                }}
                error={(field) => fieldError(pay.error, `cash.${field}`)}
                documentError={fieldError(pay.error, "cash.document")}
              />
            </section>
          )}
        </div>

        <aside className="glass-card bg-brand-tint border-brand-line space-y-3 rounded-3xl p-4 lg:sticky lg:top-40">
          <h2 className="font-bold">جمع سفارش</h2>

          <dl className="space-y-2 text-sm">
            <div className="flex items-baseline justify-between">
              <dt className="font-medium">قابل پرداخت</dt>
              <dd className="text-brand-fg text-lg font-bold" data-numeric>
                <Money rial={order.total_rial} />
              </dd>
            </div>
            {chequeOpen && <Row label="با چک" rial={portion} />}
            {chequeOpen && cashOpen && <Row label="نقدی" rial={order.cash_due_rial} />}
          </dl>

          {chequeOpen && !chequesReady && (
            <p className="text-xs text-amber-700 dark:text-amber-400">
              چک‌ها را کامل کنید: جمع برابر مبلغ چکی، رأس در محدوده، صیادی ۱۶ رقمی، بانک و
              عکس هر چک.
            </p>
          )}
          {cashOpen && !cashOk && (
            <p className="text-xs text-amber-700 dark:text-amber-400">
              {chequeOpen
                ? "بخش پرداخت نقدی را کامل کنید."
                : "اطلاعات پرداخت را کامل کنید."}
            </p>
          )}

          {localError !== null && <Alert tone="error">{localError}</Alert>}
          {pay.isError && <Alert tone="error">{errorMessage(pay.error)}</Alert>}

          <Button
            className="h-12 w-full justify-center rounded-2xl"
            loading={pay.isPending}
            disabled={!chequesReady || !cashOk}
            onClick={submit}
          >
            تأیید پرداخت
          </Button>

          <p className="text-ink-muted text-xs leading-6">
            پرداخت پس از بررسی تأیید می‌شود. اگر الان آماده نیستید، تا پایان مهلت از صفحهٔ{" "}
            <Link href={`/account/orders/${order.id}`} className="underline">
              سفارش
            </Link>{" "}
            هم می‌توانید ثبتش کنید.
          </p>
        </aside>
      </div>
    </div>
  );
}

function Row({ label, rial }: { label: string; rial: number }) {
  return (
    <div className="flex items-baseline justify-between gap-2">
      <dt className="text-ink-muted">{label}</dt>
      <dd data-numeric>
        <Money rial={rial} />
      </dd>
    </div>
  );
}
