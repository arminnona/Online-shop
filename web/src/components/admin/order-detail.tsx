"use client";

import { ChequeReviewPanel } from "@/components/admin/cheque-review";
import { OrderTimeline } from "@/components/shop/order-timeline";
import { useState, type ReactNode } from "react";

import {
  BounceDateField,
  checkBounceDate,
  todayJalaliIso,
} from "@/components/admin/bounce-date-field";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { Modal } from "@/components/ui/modal";
import { PaymentInfoCard } from "@/components/shop/payment-info-card";
import { useStockLots } from "@/lib/api/inventory";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useReassignAllocation, useReturnOrderLine } from "@/lib/api/ledger";
import {
  invoiceUrl,
  useAdvanceStage,
  useApprovePayment,
  useOrder,
  useRecordRefund,
  useRejectPayment,
  useUpdateBouncedAt,
  useUpdateChequeStatus,
  type ChequeStatus,
  type OrderAllocation,
  type OrderDetail,
  type OrderLine,
  type OrderPayment,
  type OrderRefundBlock,
  type OrderStage,
  type RefundMethod,
  REFUND_METHODS,
} from "@/lib/api/orders";
import { useAuth } from "@/lib/auth";
import { durationLabel, formatPercent } from "@/lib/cheque-math";
import { formatJalaliIso, gregorianToJalali } from "@/lib/jalali";
import { parseNumberInput } from "@/lib/number-input";
import { formatJalaliShort, formatNumber, formatToman } from "@/lib/format";

import { Money } from "@/components/ui/money";
import { MoneyInput } from "@/components/ui/money-input";
import { RefundSummary } from "@/components/shop/refund-summary";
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
      {order.refund !== null && <Refund order={order} refund={order.refund} />}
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
        {order.awaiting_cheque_settlement && (
          <Badge tone="warning">در انتظار تسویه چک</Badge>
        )}
        {order.refund !== null && order.refund.due_rial > 0 && (
          <Badge tone="danger">در انتظار استرداد</Badge>
        )}
        <Badge tone={order.payment_mode === "cheque" ? "brand" : "neutral"}>
          {order.payment_mode === "cheque" ? "سفارش چکی" : "سفارش نقدی"}
        </Badge>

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
        <Figure label="مبلغ کل" value=<Money rial={order.total_rial} /> />
        <Figure label="پرداخت‌شده" value=<Money rial={order.paid_rial} /> />
        <Figure label="مانده" value=<Money rial={order.outstanding_rial} /> />
        <Figure
          label="اعتبار این خرید"
          value={
            order.earnings_recognized ? (
              <Money rial={order.earned_credit_rial} />
            ) : (
              "پس از تأیید پرداخت"
            )
          }
        />
      </div>

      {order.payment_mode === "cheque" && (
        <div className="grid gap-3 sm:grid-cols-3">
          <Figure label="سهم چکی" value=<Money rial={order.cheque_portion_rial} /> />
          <Figure
            label="مدت چک"
            value={
              order.cheque_max_days === null
                ? "—"
                : `حداکثر ${formatNumber(order.cheque_max_days)} روز`
            }
          />
          <Figure
            label="اشغال سقف چک مشتری"
            value=<Money rial={order.cheque_exposure_rial} />
          />
        </div>
      )}

      {order.payment_mode === "cheque" && <PaymentSides order={order} />}

      {!order.earnings_recognized && order.stage !== "cancelled" && (
        <p className="text-ink-muted rounded-xl bg-amber-50 px-3 py-2 text-xs dark:bg-amber-950/30">
          سود و اعتبار این سفارش پس از تأیید کامل پرداخت محاسبه می‌شود. ارقام سود و تخصیص
          زیر موقتی‌اند.
        </p>
      )}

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

      {order.placed_by_name != null && (
        <Alert tone="info">
          این سفارش را {order.placed_by_name} به‌جای مشتری ثبت کرده است.
        </Alert>
      )}

      {order.beyond_standard === true && (
        <Alert tone="error" title="ثبت‌شده با حالت غیراستاندارد چک">
          <ul className="mt-1 list-disc space-y-1 ps-5">
            {(order.beyond_notes ?? []).map((entry) => (
              <li key={entry}>{entry}</li>
            ))}
          </ul>
        </Alert>
      )}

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

function Figure({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="plain-surface rounded-2xl p-3">
      <p className="text-ink-muted text-xs">{label}</p>
      <p className="font-semibold" data-numeric>
        {value}
      </p>
    </div>
  );
}

/**
 * دو سمت پرداخت سفارش چکی: نقد (فیش/کارت/اعتبار) و چک.
 *
 * هر سمت «تأییدشده از لازم» و «مانده برای ثبت» دارد تا حسابدار ببیند
 * کدام سمت کم است. سفارش تا هر دو سمت تأیید نشود از مرحله‌های پرداخت
 * بیرون نمی‌رود (`AdvanceStage`). چک تأییدشده کافی است و لازم نیست پاس
 * شده باشد.
 */
function PaymentSides({ order }: { order: OrderDetail }) {
  const sides = [
    {
      key: "cash",
      title: "پرداخت نقدی",
      required: order.cash_portion_rial,
      approved: order.cash_approved_rial,
      due: order.cash_due_rial,
    },
    {
      key: "cheque",
      title: "چک",
      required: order.cheque_portion_rial,
      approved: order.cheque_approved_rial,
      due: order.cheque_due_rial,
    },
  ].filter((side) => side.key === "cheque" || side.required > 0 || side.approved > 0);

  return (
    <div className="grid gap-3 sm:grid-cols-2">
      {sides.map((side) => {
        const confirmed = side.approved >= side.required;

        return (
          <div
            key={side.key}
            className="plain-surface space-y-1.5 rounded-2xl p-3 text-sm"
          >
            <div className="flex items-center justify-between gap-2">
              <p className="font-medium">{side.title}</p>
              <Badge tone={confirmed ? "success" : "warning"}>
                {confirmed ? "تأیید شده" : "تأیید نشده"}
              </Badge>
            </div>

            <dl className="space-y-1 text-xs">
              <div className="flex justify-between gap-2">
                <dt className="text-ink-muted">مبلغ لازم</dt>
                <dd data-numeric>
                  <Money rial={side.required} />
                </dd>
              </div>
              <div className="flex justify-between gap-2">
                <dt className="text-ink-muted">تأییدشده</dt>
                <dd data-numeric>
                  <Money rial={side.approved} />
                </dd>
              </div>
              <div className="flex justify-between gap-2">
                <dt className="text-ink-muted">مانده برای ثبت (با احتساب در انتظار)</dt>
                <dd data-numeric>
                  <Money rial={side.due} />
                </dd>
              </div>
            </dl>
          </div>
        );
      })}
    </div>
  );
}

/* ─── مرحله‌ها ────────────────────────────────────────────────────────── */

function StageActions({ order }: { order: OrderDetail }) {
  const { can } = useAuth();
  const advance = useAdvanceStage();

  const [target, setTarget] = useState<OrderStage | null>(null);
  const [note, setNote] = useState("");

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
            onClick={() => setTarget(stage.value)}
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
  const { can } = useAuth();
  const [reassigning, setReassigning] = useState<{
    line: OrderLine;
    allocation: OrderAllocation;
  } | null>(null);
  const [returning, setReturning] = useState<OrderLine | null>(null);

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
                <Money rial={line.unit_price_rial} />
              </span>
              <span className="flex-1" />
              <span className="font-semibold" data-numeric>
                <Money rial={line.gross_rial} />
              </span>
            </div>

            <p className="text-ink-muted text-xs">
              منبع قیمت: {line.price_source_label} — نوع قیمت:{" "}
              {line.price_type === "cheque" ? "چکی" : "نقدی"}
              {line.price_type === "cheque" && line.cheque_days != null && (
                <ChequeTermNote
                  days={line.cheque_days}
                  percent={line.cheque_percent ?? null}
                  placedAt={order.placed_at}
                />
              )}{" "}
              — بدون مالیات{" "}
              <span data-numeric>
                <Money rial={line.net_rial} />
              </span>{" "}
              + مالیات{" "}
              <span data-numeric>
                <Money rial={line.vat_rial} />
              </span>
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
                      <span data-numeric>
                        <Money rial={share.gross_rial} />
                      </span>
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
                  {!order.earnings_recognized && " (موقت)"}
                </p>
                <ul className="space-y-0.5">
                  {line.allocations.map((allocation) => (
                    <li key={allocation.id} className="flex flex-wrap items-center gap-2">
                      <span className="min-w-0 flex-1">{allocation.owner_name}</span>
                      <span data-numeric>×{formatNumber(allocation.qty)}</span>
                      <span className="text-ink-muted" data-numeric>
                        خرید <Money rial={allocation.unit_cost_rial} />
                      </span>
                      <span data-numeric>
                        سود <Money rial={allocation.profit_rial} />
                      </span>

                      {can("ownership.transfer") && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setReassigning({ line, allocation })}
                        >
                          جابجایی
                        </Button>
                      )}
                    </li>
                  ))}
                </ul>
              </div>
            )}

            {can("orders.return") && line.returned_qty < line.qty && (
              <div className="flex items-center gap-2 text-xs">
                {line.returned_qty > 0 && (
                  <span className="text-ink-muted">
                    تا الان {formatNumber(line.returned_qty)} عدد مرجوع شده
                  </span>
                )}
                <Button variant="ghost" size="sm" onClick={() => setReturning(line)}>
                  ثبت مرجوعی
                </Button>
              </div>
            )}

            {line.owner_shares !== undefined && line.owner_shares.length > 0 && (
              <div className="text-xs">
                <p className="text-ink-muted mb-1">
                  سهم نهایی شرکا از این ردیف{!order.earnings_recognized && " (موقت)"}
                </p>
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
                          کارمزد −<Money rial={share.commission_paid_rial} />
                        </span>
                      )}
                      {share.commission_share_rial > 0 && (
                        <span className="text-ink-muted" data-numeric>
                          سهم کارمزد +<Money rial={share.commission_share_rial} />
                        </span>
                      )}
                      {share.credit_cost_rial > 0 && (
                        <span className="text-ink-muted" data-numeric>
                          اعتبار −<Money rial={share.credit_cost_rial} />
                        </span>
                      )}

                      <span className="font-medium" data-numeric>
                        <Money rial={share.final_profit_rial} />
                      </span>
                    </li>
                  ))}
                </ul>
              </div>
            )}
          </li>
        ))}
      </ul>

      {reassigning !== null && (
        <ReassignModal
          line={reassigning.line}
          allocation={reassigning.allocation}
          onClose={() => setReassigning(null)}
        />
      )}

      {returning !== null && (
        <ReturnModal
          orderId={order.id}
          line={returning}
          onClose={() => setReturning(null)}
        />
      )}
    </section>
  );
}

/**
 * جابجایی دستی: تعدادی از این تخصیص را از دسته (و مالک) دیگری حساب کن.
 *
 * دسته مقصد باید از همین کالا باشد؛ شناسه‌اش را از فهرست دسته‌های انبار
 * (صفحه «انبار») پیدا کنید.
 *
 * @see docs/SPEC.md بخش ۱۱
 */
/**
 * مدت و سررسیدی که قیمت چکیِ ردیف با آن حساب شد؛ روزها از روز ثبت سفارش.
 * (`cheque_days` و `cheque_percent` لحظهٔ ثبت روی ردیف قفل شده‌اند.)
 */
function ChequeTermNote({
  days,
  percent,
  placedAt,
}: {
  days: number;
  percent: number | null;
  placedAt: string;
}) {
  const due = new Date(new Date(placedAt).getTime() + days * 86_400_000).toISOString();

  return (
    <b className="text-brand-deep font-semibold">
      {" "}
      ({durationLabel(days)}، سررسید {formatJalaliShort(due)}
      {percent !== null && percent > 0 && <>، +{formatPercent(percent)} روی نقد</>})
    </b>
  );
}

function ReassignModal({
  line,
  allocation,
  onClose,
}: {
  line: OrderLine;
  allocation: OrderAllocation;
  onClose: () => void;
}) {
  const reassign = useReassignAllocation();
  const candidates =
    line.item_type === "product"
      ? [{ id: line.item_id, name: line.item_name }]
      : line.shares.map((share) => ({ id: share.product_id, name: share.product_name }));
  const [productId, setProductId] = useState<number | null>(candidates[0]?.id ?? null);
  const lots = useStockLots(productId);
  const [toLotId, setToLotId] = useState("");
  const [qty, setQty] = useState(String(allocation.qty));
  const [reason, setReason] = useState("");
  const [tried, setTried] = useState(false);

  const lotValue = parseNumberInput(toLotId);
  const qtyValue = parseNumberInput(qty);
  const lotError =
    tried && (lotValue === null || lotValue < 1)
      ? "دسته مقصد را انتخاب کنید."
      : undefined;
  const qtyError =
    tried && (qtyValue === null || qtyValue < 1 || qtyValue > allocation.qty)
      ? `تعداد باید بین ۱ و ${formatNumber(allocation.qty)} باشد.`
      : undefined;

  return (
    <Modal
      open
      title={`جابجایی دستی — ${allocation.owner_name}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>
          <Button
            loading={reassign.isPending}
            onClick={() => {
              setTried(true);
              if (
                lotValue === null ||
                lotValue < 1 ||
                qtyValue === null ||
                qtyValue < 1 ||
                qtyValue > allocation.qty
              ) {
                return;
              }

              reassign.mutate(
                {
                  allocationId: allocation.id,
                  lineId: line.id,
                  to_stock_lot_id: lotValue,
                  qty: qtyValue,
                  reason,
                },
                { onSuccess: onClose },
              );
            }}
          >
            ثبت جابجایی
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {reassign.isError && <Alert tone="error">{errorMessage(reassign.error)}</Alert>}

        <p className="text-ink-muted text-xs">
          الان {formatNumber(allocation.qty)} عدد از دسته شماره {allocation.stock_lot_id}{" "}
          به نام «{allocation.owner_name}» حساب شده.
        </p>

        {candidates.length > 1 && (
          <Field label="کالا">
            {(props) => (
              <select
                {...props}
                className={inputClass}
                value={productId ?? ""}
                onChange={(event) => {
                  setProductId(Number(event.target.value));
                  setToLotId("");
                }}
              >
                {candidates.map((one) => (
                  <option key={one.id} value={one.id}>
                    {one.name}
                  </option>
                ))}
              </select>
            )}
          </Field>
        )}

        <Field label="دسته مقصد" required error={lotError}>
          {(props) => (
            <select
              {...props}
              className={inputClass}
              value={toLotId}
              onChange={(event) => setToLotId(event.target.value)}
            >
              <option value="">
                {lots.isLoading ? "در حال بارگذاری…" : "یک دسته انتخاب کنید"}
              </option>
              {(lots.data?.lots ?? [])
                .filter((lot) => lot.id !== allocation.stock_lot_id)
                .map((lot) => (
                  <option key={lot.id} value={lot.id}>
                    {`دسته ${formatNumber(lot.id)} — ${lot.owner_name} — آزاد ${formatNumber(lot.free)}`}
                    {lot.batch_no !== null ? ` — ${lot.batch_no}` : ""}
                  </option>
                ))}
            </select>
          )}
        </Field>

        <Field label="تعداد" required error={qtyError}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              inputMode="numeric"
              value={qty}
              onChange={(event) => setQty(event.target.value)}
            />
          )}
        </Field>

        <Field label="دلیل" required>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={reason}
              onChange={(event) => setReason(event.target.value)}
            />
          )}
        </Field>
      </div>
    </Modal>
  );
}

/** مرجوعی کامل یا جزئی یک ردیف. */
function ReturnModal({
  orderId,
  line,
  onClose,
}: {
  orderId: number;
  line: OrderLine;
  onClose: () => void;
}) {
  const returnLine = useReturnOrderLine();
  const remaining = line.qty - line.returned_qty;
  const [qty, setQty] = useState(String(remaining));
  const [reason, setReason] = useState("");
  const [tried, setTried] = useState(false);

  const qtyValue = parseNumberInput(qty);
  const qtyError =
    tried && (qtyValue === null || qtyValue < 1 || qtyValue > remaining)
      ? `تعداد باید بین ۱ و ${formatNumber(remaining)} باشد.`
      : undefined;

  return (
    <Modal
      open
      title={`مرجوعی — ${line.item_name}`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>
          <Button
            loading={returnLine.isPending}
            onClick={() => {
              setTried(true);
              if (qtyValue === null || qtyValue < 1 || qtyValue > remaining) return;

              returnLine.mutate(
                { orderId, lineId: line.id, qty: qtyValue, reason },
                { onSuccess: onClose },
              );
            }}
          >
            ثبت مرجوعی
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {returnLine.isError && (
          <Alert tone="error">{errorMessage(returnLine.error)}</Alert>
        )}

        <Field
          label="تعداد"
          required
          hint={`حداکثر ${formatNumber(remaining)} عدد`}
          error={qtyError}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              inputMode="numeric"
              value={qty}
              onChange={(event) => setQty(event.target.value)}
            />
          )}
        </Field>

        <Field label="دلیل" required>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={reason}
              onChange={(event) => setReason(event.target.value)}
            />
          )}
        </Field>
      </div>
    </Modal>
  );
}

/* ─── پرداخت‌ها ──────────────────────────────────────────────────────── */

/**
 * استرداد پول مرجوعی: خلاصه، و برای حسابدار فرم ثبت پولی که برگرداند. فرم
 * فقط همان عدد «باید برگردانده شود» را می‌گیرد؛ سهم اعتبار هدیه خودکار به
 * کیف مشتری برگشته و اینجا کاری ندارد.
 */
function Refund({ order, refund }: { order: OrderDetail; refund: OrderRefundBlock }) {
  const { can } = useAuth();
  const record = useRecordRefund(order.id);
  const [amount, setAmount] = useState<number | null>(null);
  const [method, setMethod] = useState<RefundMethod>("bank");
  const [reference, setReference] = useState("");
  const [note, setNote] = useState("");

  const value = amount ?? refund.due_rial;

  return (
    <section className="space-y-3">
      <h3 className="text-sm font-medium">استرداد مرجوعی</h3>

      <div className="plain-surface space-y-4 rounded-2xl p-4">
        <RefundSummary refund={refund} />

        {can("payments.review") && refund.due_rial > 0 && (
          <div className="border-line space-y-3 border-t pt-4">
            {record.isError && <Alert tone="error">{errorMessage(record.error)}</Alert>}

            <div className="grid gap-3 sm:grid-cols-2">
              <Field label="مبلغ" error={fieldError(record.error, "amount_rial")}>
                {(props) => (
                  <MoneyInput {...props} valueRial={value} onChangeRial={setAmount} />
                )}
              </Field>
              <Field label="روش" error={fieldError(record.error, "method")}>
                {(props) => (
                  <select
                    {...props}
                    className={inputClass}
                    value={method}
                    onChange={(event) => setMethod(event.target.value as RefundMethod)}
                  >
                    {REFUND_METHODS.map((one) => (
                      <option key={one.value} value={one.value}>
                        {one.label}
                      </option>
                    ))}
                  </select>
                )}
              </Field>
              <Field label="شماره پیگیری (اختیاری)">
                {(props) => (
                  <input
                    {...props}
                    dir="ltr"
                    className={inputClass}
                    value={reference}
                    onChange={(event) => setReference(event.target.value)}
                  />
                )}
              </Field>
              <Field label="یادداشت (اختیاری)">
                {(props) => (
                  <input
                    {...props}
                    className={inputClass}
                    value={note}
                    onChange={(event) => setNote(event.target.value)}
                  />
                )}
              </Field>
            </div>

            <Button
              loading={record.isPending}
              disabled={value <= 0}
              onClick={() =>
                record.mutate(
                  {
                    amount_rial: value,
                    method,
                    reference: reference.trim() || undefined,
                    note: note.trim() || undefined,
                  },
                  {
                    onSuccess: () => {
                      setAmount(null);
                      setReference("");
                      setNote("");
                    },
                  },
                )
              }
            >
              ثبت استرداد
            </Button>
          </div>
        )}
      </div>
    </section>
  );
}

function Payments({ order }: { order: OrderDetail }) {
  const { can } = useAuth();

  if (order.payments.length === 0) {
    return (
      <section className="space-y-3">
        <h3 className="text-sm font-medium">پرداخت‌ها</h3>
        <p className="text-ink-muted text-sm">پرداختی ثبت نشده است.</p>
        <PaymentInfoCard
          title="اطلاعاتی که به مشتری گفته شده"
          allowedMethods={order.allowed_methods}
        />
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

      <PaymentInfoCard
        title="اطلاعاتی که به مشتری گفته شده"
        allowedMethods={order.allowed_methods}
      />
    </section>
  );
}

/** لحظه ISO سرور → «YYYY-MM-DD» شمسی به وقت تهران (برای مقدار اولیه انتخاب‌گر). */
function isoToJalaliIso(iso: string): string {
  const parts = new Intl.DateTimeFormat("en-US", {
    timeZone: "Asia/Tehran",
    year: "numeric",
    month: "numeric",
    day: "numeric",
  }).formatToParts(new Date(iso));
  const pick = (type: string) => Number(parts.find((part) => part.type === type)?.value);

  return formatJalaliIso(gregorianToJalali(pick("year"), pick("month"), pick("day")));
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
  const bouncedAt = useUpdateBouncedAt();

  const [bounceDate, setBounceDate] = useState(todayJalaliIso);
  const [bounceDateError, setBounceDateError] = useState<string | undefined>();
  const [editingBounce, setEditingBounce] = useState(false);
  const [rejecting, setRejecting] = useState(false);
  const [reason, setReason] = useState("");
  const [confirmApprove, setConfirmApprove] = useState(false);
  const [confirmCheque, setConfirmCheque] = useState<ChequeStatus | null>(null);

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
        <span data-numeric>
          <Money rial={payment.amount_rial} />
        </span>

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
          {payment.cheque.due_date !== null &&
            ` — سررسید ${formatJalaliShort(payment.cheque.due_date)}`}
          {payment.cheque.sayad_id !== null && ` — صیاد ${payment.cheque.sayad_id}`}
        </p>
      )}

      {payment.cheque?.review !== undefined && payment.cheque.review.step !== null && (
        <div className="bg-page-tint/60 rounded-2xl p-3">
          <ChequeReviewPanel paymentId={payment.id} review={payment.cheque.review} />
        </div>
      )}

      {payment.cheque?.status === "bounced" && (
        <div className="flex flex-wrap items-center gap-2 text-xs">
          <Badge tone="danger">
            تاریخ برگشت:{" "}
            <span className="ms-1" data-numeric>
              {payment.cheque.bounced_at === null
                ? "—"
                : formatJalaliShort(payment.cheque.bounced_at)}
            </span>
          </Badge>

          {canManageCheques && (
            <Button
              variant="ghost"
              size="sm"
              onClick={() => {
                bouncedAt.reset();
                setBounceDateError(undefined);
                setBounceDate(
                  payment.cheque?.bounced_at != null
                    ? isoToJalaliIso(payment.cheque.bounced_at)
                    : todayJalaliIso(),
                );
                setEditingBounce(true);
              }}
            >
              ویرایش تاریخ برگشت
            </Button>
          )}

          <span className="text-ink-muted">
            جریمه روزانه امتیاز از این تاریخ تا تسویه بدهی این چک ثبت می‌شود.
          </span>
        </div>
      )}

      {payment.reject_reason !== null && (
        <p className="text-xs text-red-700 dark:text-red-300">
          دلیل رد: {payment.reject_reason}
        </p>
      )}

      {payment.note !== null && <p className="text-ink-muted text-xs">{payment.note}</p>}

      {payment.document_url !== null && (
        <a
          href={payment.document_url}
          target="_blank"
          rel="noreferrer"
          className="border-line block w-fit overflow-hidden rounded-xl border"
        >
          {/* eslint-disable-next-line @next/next/no-img-element -- عکس آپلودی کاربر، نه دارایی سایت */}
          <img
            src={payment.document_thumb_url ?? payment.document_url}
            alt="عکس فیش یا چک"
            className="block h-28 w-auto object-cover"
          />
        </a>
      )}

      {reject.isError && <Alert tone="error">{errorMessage(reject.error)}</Alert>}

      {/* بررسی فقط یک بار ممکن است؛ تغییر نظر با پرداخت تازه. */}
      {canReview &&
        payment.status === "pending" &&
        !rejecting &&
        payment.cheque?.review?.step == null && (
          <div className="flex justify-end gap-2">
            <Button variant="ghost" size="sm" onClick={() => setRejecting(true)}>
              رد
            </Button>
            <Button
              size="sm"
              loading={approve.isPending}
              onClick={() => setConfirmApprove(true)}
            >
              تأیید
            </Button>
          </div>
        )}

      <ConfirmDialog
        open={confirmApprove}
        danger={false}
        title="تأیید پرداخت"
        description={`پرداخت ${payment.method_label} به مبلغ ${formatToman(payment.amount_rial)} تأیید شود؟`}
        confirmLabel="تأیید پرداخت"
        loading={approve.isPending}
        error={approve.error ?? undefined}
        onClose={() => setConfirmApprove(false)}
        onConfirm={() =>
          approve.mutate(payment.id, { onSuccess: () => setConfirmApprove(false) })
        }
      />

      <ConfirmDialog
        open={confirmCheque !== null}
        danger={confirmCheque === "bounced"}
        title="تغییر وضعیت چک"
        description={
          confirmCheque === null
            ? undefined
            : `وضعیت چک ${formatToman(payment.amount_rial)} به «${chequeLabels[confirmCheque]}» تغییر کند؟`
        }
        loading={cheque.isPending}
        error={cheque.error ?? undefined}
        onClose={() => setConfirmCheque(null)}
        onConfirm={() => {
          if (confirmCheque === null) return;

          if (confirmCheque === "bounced") {
            const checked = checkBounceDate(bounceDate);
            if (!checked.ok) {
              setBounceDateError(checked.message);
              return;
            }

            cheque.mutate(
              { paymentId: payment.id, status: "bounced", bouncedAt: checked.gregorian },
              { onSuccess: () => setConfirmCheque(null) },
            );
            return;
          }

          cheque.mutate(
            { paymentId: payment.id, status: confirmCheque },
            { onSuccess: () => setConfirmCheque(null) },
          );
        }}
      >
        {confirmCheque === "bounced" && (
          <BounceDateField
            value={bounceDate}
            onChange={(next) => {
              setBounceDate(next);
              setBounceDateError(undefined);
            }}
            error={bounceDateError}
          />
        )}
      </ConfirmDialog>

      <ConfirmDialog
        open={editingBounce}
        danger={false}
        title="ویرایش تاریخ برگشت چک"
        confirmLabel="ذخیره تاریخ"
        loading={bouncedAt.isPending}
        error={bouncedAt.error ?? undefined}
        onClose={() => setEditingBounce(false)}
        onConfirm={() => {
          const checked = checkBounceDate(bounceDate);
          if (!checked.ok) {
            setBounceDateError(checked.message);
            return;
          }

          bouncedAt.mutate(
            { paymentId: payment.id, bouncedAt: checked.gregorian },
            { onSuccess: () => setEditingBounce(false) },
          );
        }}
      >
        <BounceDateField
          value={bounceDate}
          onChange={(next) => {
            setBounceDate(next);
            setBounceDateError(undefined);
          }}
          error={bounceDateError}
        />
      </ConfirmDialog>

      {rejecting && (
        <div className="space-y-2">
          <p className="text-xs">
            رد پرداخت{" "}
            <span data-numeric>
              <Money rial={payment.amount_rial} />
            </span>
          </p>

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
              disabled={reason.trim() === ""}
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
        payment.cheque.review?.next_step == null &&
        chequeNext[payment.cheque.status].length > 0 && (
          <div className="flex flex-wrap justify-end gap-2">
            {chequeNext[payment.cheque.status].map((next) => (
              <Button
                key={next}
                variant="secondary"
                size="sm"
                loading={cheque.isPending && cheque.variables?.status === next}
                onClick={() => {
                  cheque.reset();
                  setBounceDate(todayJalaliIso());
                  setBounceDateError(undefined);
                  setConfirmCheque(next);
                }}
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
      <OrderTimeline stage={order.stage} history={order.timeline} showActor />
    </section>
  );
}
