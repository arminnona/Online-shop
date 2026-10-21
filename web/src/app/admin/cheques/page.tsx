"use client";

import { useQueryClient } from "@tanstack/react-query";
import { useState } from "react";

import {
  BounceDateField,
  checkBounceDate,
  todayJalaliIso,
} from "@/components/admin/bounce-date-field";
import {
  ChequeEvents,
  ChequeReviewPanel,
  ChequeStepper,
} from "@/components/admin/cheque-review";
import { OrderDetailPanel } from "@/components/admin/order-detail";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import {
  chequeKeys,
  useCheques,
  type ChequeBucket,
  type ChequeRow,
} from "@/lib/api/cheques";
import { errorMessage } from "@/lib/api/errors";
import { useUpdateChequeStatus, type ChequeStatus } from "@/lib/api/orders";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatJalaliShort, formatToman, toPersianDigits } from "@/lib/format";
import { useDebouncedValue } from "@/lib/use-debounced-value";

import { Money } from "@/components/ui/money";
const BUCKETS: { key: ChequeBucket; label: string; tone: string }[] = [
  { key: "review", label: "در انتظار بررسی", tone: "text-brand-deep" },
  { key: "all", label: "همه نقدنشده", tone: "" },
  { key: "overdue", label: "معوق", tone: "text-red-700 dark:text-red-300" },
  { key: "today", label: "امروز", tone: "text-amber-700 dark:text-amber-300" },
  { key: "week", label: "۷ روز آینده", tone: "" },
  { key: "later", label: "بعدتر", tone: "" },
  { key: "bounced", label: "برگشتی (بدهکار)", tone: "text-red-700 dark:text-red-300" },
];

const ACTION_LABELS: Record<ChequeStatus, string> = {
  received: "دریافت‌شده",
  deposited: "به بانک رفت",
  cleared: "پاس شد",
  bounced: "برگشت خورد",
};

/**
 * میز چک.
 *
 * سفارشی که تحویل شده و فقط منتظر پاس شدن چک است ماه‌ها منتظر می‌ماند و
 * کار صف انبار نیست؛ جایش اینجاست، نه تخته. چک‌ها به ترتیب سررسید می‌آیند
 * (قدیمی‌ترین معوق اول)، و هر چک همین‌جا به بانک می‌رود، پاس می‌شود یا
 * برمی‌گردد — همان قواعد «پرداخت‌ها و چک‌ها». آخرین چکِ پاس‌شده، سفارش
 * تحویل‌شده را خودکار می‌بندد.
 *
 * وضعیت‌ها برگشت‌ناپذیرند (پاس‌شده برنمی‌گردد و برگشتی دوباره پاس
 * نمی‌شود)، برای همین «پاس شد» و «برگشت» تأیید دوباره می‌خواهند.
 */
export default function AdminChequesPage() {
  const { can } = useAuth();
  const [bucket, setBucket] = useState<ChequeBucket>("review");
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [openOrderId, setOpenOrderId] = useState<number | null>(null);

  const debounced = useDebouncedValue(search, 300);
  const cheques = useCheques(bucket, debounced, page);
  const summary = cheques.data?.meta.summary;

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-brand text-2xl font-bold">میز چک</h1>
        <p className="text-ink-muted mt-1 text-sm">
          چک‌های تازه اول از سه مرحله می‌گذرند (مبلغ و تاریخ، صیادی، اصل چک) و نام
          تأییدکنندهٔ هر مرحله ثبت می‌شود. بعد به ترتیب سررسید به بانک می‌روند؛ با پاس شدن
          آخرین چک، سفارش تحویل‌شده خودکار بسته می‌شود.
        </p>
      </header>

      <div className="grid gap-3 sm:grid-cols-4 xl:grid-cols-7">
        {BUCKETS.map((one) => {
          const stats = summary?.[one.key];
          const active = bucket === one.key;

          return (
            <button
              key={one.key}
              type="button"
              onClick={() => {
                setBucket(one.key);
                setPage(1);
              }}
              className={cn(
                "plain-surface rounded-2xl p-3 text-start transition",
                active ? "ring-brand ring-2" : "hover:bg-page-tint",
              )}
            >
              <span className={cn("block text-xs", one.tone || "text-ink-muted")}>
                {one.label}
              </span>
              <span className="mt-1 block text-lg font-bold" data-numeric>
                {stats === undefined ? "…" : toPersianDigits(stats.count)}
              </span>
              <span className="text-ink-muted block truncate text-xs" data-numeric>
                {stats === undefined ? "" : <Money rial={stats.total_rial} />}
              </span>
            </button>
          );
        })}
      </div>

      <input
        className={cn(inputClass, "max-w-80")}
        placeholder="جستجو: شماره چک، صیاد، بانک، سفارش، مشتری"
        value={search}
        onChange={(event) => {
          setSearch(event.target.value);
          setPage(1);
        }}
        aria-label="جستجو در چک‌ها"
      />

      {cheques.isError && <Alert tone="error">{errorMessage(cheques.error)}</Alert>}

      {cheques.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">سررسید</th>
                <th className="px-4 py-3 text-start font-medium">سفارش</th>
                <th className="px-4 py-3 text-start font-medium">مشتری</th>
                <th className="px-4 py-3 text-start font-medium">مبلغ</th>
                <th className="px-4 py-3 text-start font-medium">چک</th>
                <th className="px-4 py-3 text-start font-medium">وضعیت</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {(cheques.data?.rows ?? []).map((row) => (
                <ChequeRowView
                  key={row.id}
                  row={row}
                  canManage={can("cheques.manage")}
                  onOpen={() => setOpenOrderId(row.order_id)}
                />
              ))}

              {(cheques.data?.rows ?? []).length === 0 && (
                <tr>
                  <td colSpan={7} className="text-ink-muted px-4 py-10 text-center">
                    چکی در این دسته نیست.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      <Pagination
        page={Number(cheques.data?.meta.page ?? 1)}
        lastPage={Number(cheques.data?.meta.last_page ?? 1)}
        total={Number(cheques.data?.meta.total ?? 0)}
        onChange={setPage}
        noun="چک"
      />

      {openOrderId !== null && (
        <Modal
          open
          size="xl"
          title="سفارش"
          onClose={() => setOpenOrderId(null)}
          description="عکس چک و جزئیات پرداخت‌های این سفارش."
        >
          <OrderDetailPanel orderId={openOrderId} />
        </Modal>
      )}
    </div>
  );
}

/** سررسید به زبان آدمی: «۳ روز دیگر»، «امروز»، «۲ روز معوق». */
function dueLabel(days: number | null): {
  text: string;
  tone: "danger" | "warning" | "neutral";
} {
  if (days === null) return { text: "بدون سررسید", tone: "neutral" };
  if (days < 0)
    return { text: `${toPersianDigits(Math.abs(days))} روز معوق`, tone: "danger" };
  if (days === 0) return { text: "امروز", tone: "warning" };
  if (days === 1) return { text: "فردا", tone: "warning" };

  return { text: `${toPersianDigits(days)} روز دیگر`, tone: "neutral" };
}

function ChequeRowView({
  row,
  canManage,
  onOpen,
}: {
  row: ChequeRow;
  canManage: boolean;
  onOpen: () => void;
}) {
  const queryClient = useQueryClient();
  const update = useUpdateChequeStatus();
  const [confirm, setConfirm] = useState<ChequeStatus | null>(null);
  const [bounceDate, setBounceDate] = useState(todayJalaliIso);
  const [bounceError, setBounceError] = useState<string | undefined>();

  const bounced = row.cheque_status === "bounced";
  const due = dueLabel(row.days_to_due);

  function apply(status: ChequeStatus, bouncedAt?: string) {
    update.mutate(
      { paymentId: row.id, status, bouncedAt },
      {
        onSuccess: () => {
          setConfirm(null);
          // چک پاس‌شده/برگشتی از این فهرست بیرون می‌رود؛ ردیف خودش ناپدید می‌شود.
          void queryClient.invalidateQueries({ queryKey: chequeKeys.all });
        },
      },
    );
  }

  return (
    <tr>
      <td className="px-4 py-3">
        {bounced ? (
          <span className="text-ink-muted text-xs" data-numeric>
            برگشت: {row.bounced_at !== null && formatJalaliShort(row.bounced_at)}
          </span>
        ) : (
          <>
            <span className="block" data-numeric>
              {row.cheque_due_date === null
                ? "—"
                : formatJalaliShort(row.cheque_due_date)}
            </span>
            <Badge tone={due.tone}>{due.text}</Badge>
          </>
        )}
      </td>

      <td className="px-4 py-3">
        <button
          type="button"
          onClick={onOpen}
          className="hover:text-brand font-medium"
          data-numeric
        >
          {row.order_number}
        </button>
        <span className="text-ink-muted block text-xs">{row.order_stage_label}</span>
      </td>

      <td className="px-4 py-3">
        {row.customer_name}
        <span className="text-ink-muted block text-xs" dir="ltr" data-numeric>
          {toPersianDigits(row.customer_mobile)}
        </span>
      </td>

      <td className="px-4 py-3" data-numeric>
        <Money rial={row.amount_rial} />
        {bounced && (
          <span className="block text-xs text-red-700 dark:text-red-300">
            مانده سفارش: <Money rial={row.order_outstanding_rial} />
          </span>
        )}
      </td>

      <td className="text-ink-muted px-4 py-3 text-xs" data-numeric>
        {row.cheque_number !== null && (
          <span className="block">شماره {row.cheque_number}</span>
        )}
        {row.cheque_bank !== null && <span className="block">{row.cheque_bank}</span>}
        {row.cheque_sayad_id !== null && (
          <span className="block">صیاد {row.cheque_sayad_id}</span>
        )}
      </td>

      <td className="min-w-40 px-4 py-3">
        {row.review ? (
          <div className="space-y-1.5">
            <span className="text-xs font-semibold">{row.review.stage_label}</span>
            <ChequeStepper stage={row.review.stage} compact />
            <details className="text-xs">
              <summary className="text-ink-muted cursor-pointer">تاریخچه</summary>
              <div className="mt-2">
                <ChequeEvents events={row.review.events} />
              </div>
            </details>
          </div>
        ) : (
          <Badge tone={bounced ? "danger" : "warning"}>{row.cheque_status_label}</Badge>
        )}
      </td>

      <td className="px-4 py-3 text-end">
        {row.review?.next_step != null && row.status !== "rejected" && (
          <div className="flex justify-end">
            <ChequeReviewPanel
              paymentId={row.id}
              review={row.review}
              showTimeline={false}
              actionsOnly
            />
          </div>
        )}

        {row.review?.next_step == null && canManage && row.next_statuses.length > 0 && (
          <div className="flex flex-wrap justify-end gap-2">
            {row.next_statuses.map((next) => (
              <Button
                key={next}
                size="sm"
                variant={
                  next === "bounced"
                    ? "danger"
                    : next === "cleared"
                      ? "primary"
                      : "secondary"
                }
                onClick={() => {
                  update.reset();
                  setBounceError(undefined);

                  // «به بانک رفت» برگشت‌پذیر نیست ولی بی‌ضرر است؛ بدون تأیید.
                  if (next === "deposited") {
                    apply("deposited");
                  } else {
                    setConfirm(next);
                  }
                }}
              >
                {ACTION_LABELS[next]}
              </Button>
            ))}
          </div>
        )}

        {update.isError && confirm === null && (
          <span className="mt-1 block text-xs text-red-700">
            {errorMessage(update.error)}
          </span>
        )}

        <ConfirmDialog
          open={confirm !== null}
          danger={confirm === "bounced"}
          title={confirm === "bounced" ? "چک برگشت خورد؟" : "چک پاس شد؟"}
          description={
            confirm === "bounced"
              ? `چک ${formatToman(row.amount_rial)} سفارش ${toPersianDigits(row.order_number)} برگشتی ثبت شود؟ سفارش دوباره بدهکار می‌شود و جریمه امتیاز از تاریخ برگشت شروع می‌شود.`
              : `چک ${formatToman(row.amount_rial)} سفارش ${toPersianDigits(row.order_number)} پاس شده و پول رسیده است؟${row.will_close_order ? " با این کار سفارش خودکار بسته می‌شود." : ""}`
          }
          confirmLabel={confirm === "bounced" ? "ثبت برگشت" : "ثبت پاس شدن"}
          loading={update.isPending}
          error={update.error ?? undefined}
          onClose={() => setConfirm(null)}
          onConfirm={() => {
            if (confirm === "bounced") {
              const checked = checkBounceDate(bounceDate);

              if (!checked.ok) {
                setBounceError(checked.message);
                return;
              }

              apply("bounced", checked.gregorian);
            } else if (confirm !== null) {
              apply(confirm);
            }
          }}
        >
          {confirm === "bounced" && (
            <BounceDateField
              value={bounceDate}
              onChange={(next) => {
                setBounceDate(next);
                setBounceError(undefined);
              }}
              error={bounceError}
            />
          )}
        </ConfirmDialog>
      </td>
    </tr>
  );
}
