"use client";

import { useState } from "react";

import { ChequeDeskButton } from "@/components/admin/cheque-desk-button";
import { OrderDetailPanel } from "@/components/admin/order-detail";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { usePayments, type PaymentRow } from "@/lib/api/orders";
import { formatJalaliShort } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * پرداخت‌ها و چک‌ها.
 *
 * فهرست روی **پرداخت** است و نه سفارش: کار حسابدار «این فیش‌ها را
 * بررسی کن» است. فیلتر پیش‌فرض هم همان صف است — «در انتظار بررسی».
 *
 * **تأیید و رد از همین صفحه، ولی توی پنجره سفارش.** عکس فیش و ردیف‌های
 * خریدشده (برای چک کردن مبلغ) آنجا کنار هم‌اند — تأیید کورکورانه از یک
 * ردیف جدول، بدون دیدن عکس و فاکتور، دقیقاً همان چیزی است که این صفحه
 * دیگر نباید اجازه بدهد (خواسته کاربر، ۱۴۰۵/۰۷/۱۲).
 *
 * @see docs/SPEC.md بخش ۱۴
 */
export default function PaymentsPage() {
  const [openOrderId, setOpenOrderId] = useState<number | null>(null);

  const [status, setStatus] = useState("pending");
  const [method, setMethod] = useState("");
  const [chequeStatus, setChequeStatus] = useState("");
  const [dueWithin, setDueWithin] = useState("");
  const [page, setPage] = useState(1);

  const payments = usePayments({
    status: status || undefined,
    method: method || undefined,
    cheque_status: chequeStatus || undefined,
    due_within_days: dueWithin === "" ? undefined : Number(dueWithin),
    page,
  });

  const reset = () => setPage(1);

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-brand text-2xl font-bold">پرداخت‌ها و چک‌ها</h1>
        <p className="text-ink-muted mt-1 text-sm">
          پرداخت تأییدنشده در مبلغ سفارش شمرده نمی‌شود. «پاس شدن چک» جدا از «تأیید پرداخت»
          است.
        </p>
      </header>

      <div className="flex flex-wrap items-center gap-3">
        <select
          className={inputClass + " max-w-[11rem]"}
          aria-label="وضعیت بررسی"
          value={status}
          onChange={(event) => {
            setStatus(event.target.value);
            reset();
          }}
        >
          <option value="">همه وضعیت‌ها</option>
          {(payments.data?.statuses ?? []).map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>

        <select
          className={inputClass + " max-w-[11rem]"}
          aria-label="روش پرداخت"
          value={method}
          onChange={(event) => {
            setMethod(event.target.value);
            reset();
          }}
        >
          <option value="">همه روش‌ها</option>
          {(payments.data?.methods ?? []).map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>

        <select
          className={inputClass + " max-w-[11rem]"}
          aria-label="وضعیت چک"
          value={chequeStatus}
          onChange={(event) => {
            setChequeStatus(event.target.value);
            reset();
          }}
        >
          <option value="">همه چک‌ها</option>
          {(payments.data?.chequeStatuses ?? []).map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>

        {/* چک‌های نزدیک سررسید — همان سؤال صبح اول وقت. */}
        <select
          className={inputClass + " max-w-[13rem]"}
          aria-label="چک‌های نزدیک سررسید"
          value={dueWithin}
          onChange={(event) => {
            setDueWithin(event.target.value);
            reset();
          }}
        >
          <option value="">سررسید: مهم نیست</option>
          <option value="10">تا ۱۰ روز آینده</option>
          <option value="30">تا ۳۰ روز آینده</option>
        </select>

        <ChequeDeskButton />
      </div>

      {payments.isError && <Alert tone="error">{errorMessage(payments.error)}</Alert>}

      {payments.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">سفارش</th>
                <th className="px-4 py-3 text-start font-medium">مشتری</th>
                <th className="px-4 py-3 text-start font-medium">روش</th>
                <th className="px-4 py-3 text-start font-medium">مبلغ</th>
                <th className="px-4 py-3 text-start font-medium">وضعیت</th>
                <th className="px-4 py-3 text-start font-medium">سررسید چک</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {(payments.data?.rows ?? []).map((row) => (
                <PaymentRowView
                  key={row.id}
                  row={row}
                  onOpen={() => setOpenOrderId(row.order_id)}
                />
              ))}

              {(payments.data?.rows ?? []).length === 0 && (
                <tr>
                  <td colSpan={7} className="text-ink-muted px-4 py-8 text-center">
                    پرداختی با این فیلترها نیست.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      <Pagination
        page={Number(payments.data?.meta.page ?? 1)}
        lastPage={Number(payments.data?.meta.last_page ?? 1)}
        total={Number(payments.data?.meta.total ?? 0)}
        onChange={setPage}
      />

      {openOrderId !== null && (
        <Modal
          open
          size="xl"
          title="سفارش"
          onClose={() => setOpenOrderId(null)}
          description="عکس فیش یا چک و ردیف‌های خریدشده همین‌جاست — تأیید و رد پرداخت هم همین‌جا."
        >
          <OrderDetailPanel orderId={openOrderId} />
        </Modal>
      )}
    </div>
  );
}

function PaymentRowView({ row, onOpen }: { row: PaymentRow; onOpen: () => void }) {
  return (
    <tr>
      <td className="px-4 py-3 font-medium" data-numeric>
        <button type="button" onClick={onOpen} className="hover:text-brand">
          {row.order_number}
        </button>
      </td>

      <td className="px-4 py-3">{row.customer_name}</td>

      <td className="px-4 py-3">
        {row.method_label}
        {row.reference !== null && (
          <span className="text-ink-muted block text-xs" data-numeric>
            {row.reference}
          </span>
        )}
      </td>

      <td className="px-4 py-3" data-numeric>
        <Money rial={row.amount_rial} />
      </td>

      <td className="px-4 py-3">
        <Badge
          tone={
            row.status === "approved"
              ? "success"
              : row.status === "rejected"
                ? "danger"
                : "warning"
          }
        >
          {row.status_label}
        </Badge>

        {row.cheque_status_label !== null && (
          <Badge
            className="mt-1"
            tone={row.cheque_status === "cleared" ? "success" : "warning"}
          >
            {row.cheque_status_label}
          </Badge>
        )}

        {row.reject_reason !== null && (
          <span className="text-ink-muted mt-1 block text-xs">{row.reject_reason}</span>
        )}
      </td>

      <td className="text-ink-muted px-4 py-3 text-xs" data-numeric>
        {row.cheque_due_date === null ? "—" : formatJalaliShort(row.cheque_due_date)}
      </td>

      <td className="px-4 py-3 text-end">
        <Button size="sm" variant="secondary" onClick={onOpen}>
          بررسی
        </Button>
      </td>
    </tr>
  );
}
