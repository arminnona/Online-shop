"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  invoiceUrl,
  useAdvanceStage,
  useApprovePayment,
  useOrder,
  useRejectPayment,
  useUpdateChequeStatus,
  type ChequeStatus,
  type OrderDetail,
  type OrderPayment,
  type OrderStage,
} from "@/lib/api/orders";
import { useAuth } from "@/lib/auth";
import { formatJalaliDateTime, formatNumber, formatToman } from "@/lib/format";

/**
 * صفحه یک سفارش.
 *
 * دکمه‌های مرحله از `next_stages` خود پاسخ ساخته می‌شوند، نه از فهرست
 * دستی: نقشه گذارها در بک‌اند است و تکرارش اینجا یعنی روزی یکی از دو
 * فهرست عقب بماند. دسترسی هر مرحله هم همراه خودش می‌آید، پس دکمه‌ای
 * که کاربر اجازه‌اش را ندارد نشان داده نمی‌شود — ولی محافظ واقعی API
 * است.
 *
 * @see docs/SPEC.md بخش ۱۳ و ۱۴
 */
export function OrderDetailPanel({ orderId }: { orderId: number }) {
  const order = useOrder(orderId);

  if (order.isLoading) return <LoadingBlock />;
  if (order.isError) return <Alert tone="error">{errorMessage(order.error)}</Alert>;
  if (order.data === undefined) return null;

  return <OrderBody order={order.data} />;
}

function OrderBody({ order }: { order: OrderDetail }) {
  return (
    <div className="space-y-6">
      <Header order={order} />
      <StageActions order={order} />
      <Lines order={order} />
      <Payments order={order} />
      <Timeline order={order} />
    </div>
  );
}

function Header({ order }: { order: OrderDetail }) {
  return (
    <section className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <span className="text-lg font-bold" data-numeric>
          {order.number}
        </span>
        <Badge>{order.stage_label}</Badge>
        {order.is_overdue && <Badge tone="danger">معوق</Badge>}
        {order.has_uncleared_cheque && <Badge tone="warning">چک نقد نشده</Badge>}

        <span className="flex-1" />

        {/* فاکتور در تب تازه باز می‌شود؛ PDF است، نه JSON. */}
        <a
          href={invoiceUrl(order.id)}
          target="_blank"
          rel="noreferrer"
          className="text-brand text-sm underline"
        >
          {order.paid_rial > 0 ? "فاکتور" : "پیش‌فاکتور"} PDF
        </a>
      </div>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Figure label="مبلغ کل" value={formatToman(order.total_rial)} />
        <Figure label="پرداخت‌شده" value={formatToman(order.paid_rial)} />
        <Figure label="مانده" value={formatToman(order.outstanding_rial)} />
        <Figure label="اعتبار این خرید" value={formatToman(order.earned_credit_rial)} />
      </div>

      <div className="plain-surface grid gap-3 rounded-2xl p-3 text-sm sm:grid-cols-2">
        <div>
          <p className="text-ink-muted text-xs">مشتری</p>
          <p>
            {order.customer_name}{" "}
            <span className="text-ink-muted" data-numeric>
              ({order.customer_mobile})
            </span>
          </p>
          <p className="text-ink-muted text-xs">گروه: {order.group_name}</p>
        </div>

        <div>
          <p className="text-ink-muted text-xs">نشانی</p>
          {order.ship_to.address === null ? (
            <p className="text-ink-muted">ثبت نشده</p>
          ) : (
            <p>
              {order.ship_to.province}، {order.ship_to.city}، {order.ship_to.address}
              {order.ship_to.postal_code !== null && (
                <span className="text-ink-muted" data-numeric>
                  {" "}
                  — {order.ship_to.postal_code}
                </span>
              )}
            </p>
          )}
        </div>
      </div>

      {order.customer_note !== null && (
        <Alert tone="info" title="یادداشت مشتری">
          {order.customer_note}
        </Alert>
      )}

      {order.cancel_reason !== null && (
        <Alert tone="error" title="دلیل لغو">
          {order.cancel_reason}
        </Alert>
      )}
    </section>
  );
}

function Figure({ label, value }: { label: string; value: string }) {
  return (
    <div className="plain-surface rounded-2xl p-3">
      <p className="text-ink-muted text-xs">{label}</p>
      <p className="font-semibold" data-numeric>
        {value}
      </p>
    </div>
  );
}

/* ─── مرحله‌ها ────────────────────────────────────────────────────────── */

function StageActions({ order }: { order: OrderDetail }) {
  const { can } = useAuth();
  const advance = useAdvanceStage();

  const [target, setTarget] = useState<OrderStage | null>(null);
  const [note, setNote] = useState("");
  const [confirmCheque, setConfirmCheque] = useState(false);

  const allowed = order.next_stages.filter((stage) => can(stage.permission));

  if (allowed.length === 0) {
    return (
      <p className="text-ink-muted text-sm">
        {order.next_stages.length === 0
          ? "این سفارش به مرحله پایانی رسیده است."
          : "برای بردن این سفارش به مرحله بعد دسترسی ندارید."}
      </p>
    );
  }

  const chosen = allowed.find((stage) => stage.value === target);
  const needsReason = target === "cancelled";

  return (
    <section className="plain-surface space-y-3 rounded-2xl p-4">
      <h3 className="text-sm font-medium">مرحله بعد</h3>

      {advance.isError && <Alert tone="error">{errorMessage(advance.error)}</Alert>}

      <div className="flex flex-wrap gap-2">
        {allowed.map((stage) => (
          <Button
            key={stage.value}
            variant={target === stage.value ? "primary" : "secondary"}
            size="sm"
            onClick={() => {
              setTarget(stage.value);
              setConfirmCheque(false);
            }}
          >
            {stage.label}
          </Button>
        ))}
      </div>

      {chosen !== undefined && (
        <div className="space-y-3">
          <Field
            label={needsReason ? "دلیل لغو" : "یادداشت"}
            required={needsReason}
            hint={
              needsReason
                ? "لغو بی‌دلیل ثبت نمی‌شود: رزرو آزاد و اعتبار برگشت می‌خورد."
                : "اختیاری — در خط زمانی سفارش می‌ماند."
            }
          >
            {(props) => (
              <input
                {...props}
                className={inputClass}
                value={note}
                onChange={(event) => setNote(event.target.value)}
              />
            )}
          </Field>

          {/* «پیام تأیید» SPEC بخش ۱۴، برای ارسال با چک نقدنشده. */}
          {chosen.value === "shipped" && order.has_uncleared_cheque && (
            <Alert tone="warning" title="چک این سفارش نقد نشده است">
              <label className="mt-2 flex items-center gap-2">
                <input
                  type="checkbox"
                  checked={confirmCheque}
                  onChange={(event) => setConfirmCheque(event.target.checked)}
                />
                می‌دانم و با مسئولیت خودم ارسال می‌کنم.
              </label>
            </Alert>
          )}

          <div className="flex justify-end gap-2">
            <Button variant="secondary" size="sm" onClick={() => setTarget(null)}>
              انصراف
            </Button>

            <Button
              size="sm"
              loading={advance.isPending}
              onClick={() =>
                advance.mutate(
                  {
                    orderId: order.id,
                    stage: chosen.value,
                    note: note.trim() === "" ? undefined : note.trim(),
                    confirmUnclearedCheque: confirmCheque,
                  },
                  {
                    onSuccess: () => {
                      setTarget(null);
                      setNote("");
                    },
                  },
                )
              }
            >
              بردن به «{chosen.label}»
            </Button>
          </div>
        </div>
      )}
    </section>
  );
}

/* ─── ردیف‌ها و دفتر مالکیت ──────────────────────────────────────────── */

function Lines({ order }: { order: OrderDetail }) {
  return (
    <section className="space-y-3">
      <h3 className="text-sm font-medium">ردیف‌ها</h3>

      <ul className="space-y-3">
        {order.lines.map((line) => (
          <li key={line.id} className="plain-surface space-y-3 rounded-2xl p-4">
            <div className="flex flex-wrap items-baseline gap-2">
              <span className="font-medium">{line.item_name}</span>
              <span className="text-ink-muted text-xs" data-numeric>
                {formatNumber(line.qty)} {line.unit_name ?? ""} ×{" "}
                {formatToman(line.unit_price_rial)}
              </span>
              <span className="flex-1" />
              <span className="font-semibold" data-numeric>
                {formatToman(line.gross_rial)}
              </span>
            </div>

            <p className="text-ink-muted text-xs">
              منبع قیمت: {line.price_source_label} — بدون مالیات{" "}
              <span data-numeric>{formatToman(line.net_rial)}</span> + مالیات{" "}
              <span data-numeric>{formatToman(line.vat_rial)}</span>
            </p>

            {/* سهم اجزا: برای پکیج چند ردیف، برای محصول یک ردیف. */}
            {line.shares.length > 1 && (
              <div className="text-xs">
                <p className="text-ink-muted mb-1">اجزای پکیج</p>
                <ul className="space-y-0.5">
                  {line.shares.map((share) => (
                    <li key={share.product_id} className="flex gap-2">
                      <span className="min-w-0 flex-1">{share.product_name}</span>
                      <span data-numeric>×{formatNumber(share.qty)}</span>
                      <span data-numeric>{formatToman(share.gross_rial)}</span>
                      {share.is_tax_exempt && <Badge>معاف</Badge>}
                    </li>
                  ))}
                </ul>
              </div>
            )}

            {/* دفتر مالکیت — مشتری این بخش را نمی‌بیند. */}
            {line.allocations !== undefined && line.allocations.length > 0 && (
              <div className="text-xs">
                <p className="text-ink-muted mb-1">
                  دفتر مالکیت: هر واحد از کدام دسته و کدام شریک
                </p>
                <ul className="space-y-0.5">
                  {line.allocations.map((allocation) => (
                    <li key={allocation.id} className="flex flex-wrap gap-2">
                      <span className="min-w-0 flex-1">{allocation.owner_name}</span>
                      <span data-numeric>×{formatNumber(allocation.qty)}</span>
                      <span className="text-ink-muted" data-numeric>
                        خرید {formatToman(allocation.unit_cost_rial)}
                      </span>
                      <span data-numeric>سود {formatToman(allocation.profit_rial)}</span>
                    </li>
                  ))}
                </ul>
              </div>
            )}

            {line.owner_shares !== undefined && line.owner_shares.length > 0 && (
              <div className="text-xs">
                <p className="text-ink-muted mb-1">سهم نهایی شرکا از این ردیف</p>
                <ul className="space-y-0.5">
                  {line.owner_shares.map((share) => (
                    <li key={share.owner_id} className="flex flex-wrap gap-2">
                      <span className="min-w-0 flex-1">
                        {share.owner_name}
                        <span className="text-ink-muted">
                          {" "}
                          ({share.owner_type === "core" ? "اصلی" : "عادی"})
                        </span>
                      </span>

                      {share.commission_paid_rial > 0 && (
                        <span className="text-ink-muted" data-numeric>
                          کارمزد −{formatToman(share.commission_paid_rial)}
                        </span>
                      )}
                      {share.commission_share_rial > 0 && (
                        <span className="text-ink-muted" data-numeric>
                          سهم کارمزد +{formatToman(share.commission_share_rial)}
                        </span>
                      )}
                      {share.credit_cost_rial > 0 && (
                        <span className="text-ink-muted" data-numeric>
                          اعتبار −{formatToman(share.credit_cost_rial)}
                        </span>
                      )}

                      <span className="font-medium" data-numeric>
                        {formatToman(share.final_profit_rial)}
                      </span>
                    </li>
                  ))}
                </ul>
              </div>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
}

/* ─── پرداخت‌ها ──────────────────────────────────────────────────────── */

function Payments({ order }: { order: OrderDetail }) {
  const { can } = useAuth();

  if (order.payments.length === 0) {
    return (
      <section>
        <h3 className="mb-2 text-sm font-medium">پرداخت‌ها</h3>
        <p className="text-ink-muted text-sm">پرداختی ثبت نشده است.</p>
      </section>
    );
  }

  return (
    <section className="space-y-3">
      <h3 className="text-sm font-medium">پرداخت‌ها</h3>

      <ul className="space-y-2">
        {order.payments.map((payment) => (
          <PaymentCard
            key={payment.id}
            payment={payment}
            canReview={can("payments.review")}
            canManageCheques={can("cheques.manage")}
          />
        ))}
      </ul>
    </section>
  );
}

function PaymentCard({
  payment,
  canReview,
  canManageCheques,
}: {
  payment: OrderPayment;
  canReview: boolean;
  canManageCheques: boolean;
}) {
  const approve = useApprovePayment();
  const reject = useRejectPayment();
  const cheque = useUpdateChequeStatus();

  const [rejecting, setRejecting] = useState(false);
  const [reason, setReason] = useState("");

  // گذارهای مجاز چک — همان نقشه بک‌اند، کوتاه‌شده برای دکمه‌ها.
  const chequeNext: Record<ChequeStatus, ChequeStatus[]> = {
    received: ["deposited", "bounced"],
    deposited: ["cleared", "bounced"],
    cleared: [],
    bounced: [],
  };

  const chequeLabels: Record<ChequeStatus, string> = {
    received: "دریافت‌شده",
    deposited: "به بانک رفته",
    cleared: "پاس‌شده",
    bounced: "برگشتی",
  };

  return (
    <li className="plain-surface space-y-2 rounded-2xl p-3 text-sm">
      <div className="flex flex-wrap items-center gap-2">
        <span className="font-medium">{payment.method_label}</span>
        <span data-numeric>{formatToman(payment.amount_rial)}</span>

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
          <Badge tone={payment.cheque.status === "cleared" ? "success" : "warning"}>
            چک: {payment.cheque.status_label}
          </Badge>
        )}

        <span className="flex-1" />

        {payment.reference !== null && (
          <span className="text-ink-muted text-xs" data-numeric>
            پیگیری {payment.reference}
          </span>
        )}
      </div>

      {payment.cheque !== null && (
        <p className="text-ink-muted text-xs" data-numeric>
          شماره {payment.cheque.number ?? "—"}
          {payment.cheque.bank !== null && ` — ${payment.cheque.bank}`}
          {payment.cheque.due_date !== null && ` — سررسید ${payment.cheque.due_date}`}
        </p>
      )}

      {payment.reject_reason !== null && (
        <p className="text-xs text-red-700 dark:text-red-300">
          دلیل رد: {payment.reject_reason}
        </p>
      )}

      {payment.note !== null && <p className="text-ink-muted text-xs">{payment.note}</p>}

      {approve.isError && <Alert tone="error">{errorMessage(approve.error)}</Alert>}
      {reject.isError && <Alert tone="error">{errorMessage(reject.error)}</Alert>}
      {cheque.isError && <Alert tone="error">{errorMessage(cheque.error)}</Alert>}

      {/* بررسی فقط یک بار ممکن است؛ تغییر نظر با پرداخت تازه. */}
      {canReview && payment.status === "pending" && !rejecting && (
        <div className="flex justify-end gap-2">
          <Button variant="ghost" size="sm" onClick={() => setRejecting(true)}>
            رد
          </Button>
          <Button
            size="sm"
            loading={approve.isPending}
            onClick={() => approve.mutate(payment.id)}
          >
            تأیید
          </Button>
        </div>
      )}

      {rejecting && (
        <div className="space-y-2">
          <Field label="دلیل رد" required>
            {(props) => (
              <input
                {...props}
                className={inputClass}
                placeholder="مثلاً: فیش ناخوانا بود"
                value={reason}
                onChange={(event) => setReason(event.target.value)}
              />
            )}
          </Field>

          <div className="flex justify-end gap-2">
            <Button variant="secondary" size="sm" onClick={() => setRejecting(false)}>
              انصراف
            </Button>
            <Button
              size="sm"
              loading={reject.isPending}
              onClick={() =>
                reject.mutate(
                  { paymentId: payment.id, reason },
                  { onSuccess: () => setRejecting(false) },
                )
              }
            >
              ثبت رد
            </Button>
          </div>
        </div>
      )}

      {/* وضعیت بانکی چک — دسترسی جدا دارد. */}
      {canManageCheques &&
        payment.cheque !== null &&
        payment.cheque.status !== null &&
        chequeNext[payment.cheque.status].length > 0 && (
          <div className="flex flex-wrap justify-end gap-2">
            {chequeNext[payment.cheque.status].map((next) => (
              <Button
                key={next}
                variant="secondary"
                size="sm"
                loading={cheque.isPending}
                onClick={() => cheque.mutate({ paymentId: payment.id, status: next })}
              >
                {chequeLabels[next]}
              </Button>
            ))}
          </div>
        )}
    </li>
  );
}

/* ─── خط زمانی ───────────────────────────────────────────────────────── */

function Timeline({ order }: { order: OrderDetail }) {
  return (
    <section className="space-y-2">
      <h3 className="text-sm font-medium">خط زمانی</h3>

      <ol className="border-line space-y-2 border-s ps-4 text-sm">
        {order.timeline.map((entry) => (
          <li key={entry.id}>
            <p>
              {entry.from_label !== null && (
                <span className="text-ink-muted">{entry.from_label} ← </span>
              )}
              <strong>{entry.to_label}</strong>
            </p>
            <p className="text-ink-muted text-xs">
              {formatJalaliDateTime(entry.created_at)}
              {/* کاربر خالی یعنی خود سامانه. */}
              {entry.user_name !== null ? ` — ${entry.user_name}` : " — سامانه"}
              {entry.note !== null && ` — ${entry.note}`}
            </p>
          </li>
        ))}
      </ol>
    </section>
  );
}
