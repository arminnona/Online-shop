"use client";

import { useParams } from "next/navigation";
import { useState } from "react";

import { OrderDetailPanel } from "@/components/admin/order-detail";
import { IconArrowRight } from "@/components/shop/icons";
import { BackLink } from "@/components/ui/back-link";
import { Alert } from "@/components/ui/alert";
import { Modal } from "@/components/ui/modal";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { useAuth } from "@/lib/auth";
import { reportExportRequest, usePartnerProfitDetail } from "@/lib/api/reports";

import { PartnerStatementView } from "@/components/partner/partner-statement";
/**
 * جزئیات یک شریک: کدام فاکتورها از جنسش فروخته، سود و کارمزد هر کدام،
 * موجودی باقی‌مانده، و جمع‌های بازه — ریزتر از ردیف تجمیعی گزارش «سود
 * و کارمزد شرکا» (خواسته کاربر، ۱۴۰۵/۰۷/۱۳).
 */
export default function PartnerProfitDetailPage() {
  const params = useParams<{ owner: string }>();
  const ownerId = Number(params.owner);

  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const range = { from: from || undefined, to: to || undefined };

  const [openOrderId, setOpenOrderId] = useState<number | null>(null);

  const detail = usePartnerProfitDetail(ownerId, range);
  const { can } = useAuth();
  const canOpenOrder = can("orders.view");
  const exportRequest = reportExportRequest(`partner-profit/${ownerId}`, range);

  return (
    <div className="space-y-6">
      <BackLink
        fallback="/admin/reports"
        className="text-brand inline-flex items-center gap-1 text-sm hover:underline"
      >
        <IconArrowRight className="size-4" />
        بازگشت
      </BackLink>

      {detail.isError && <Alert tone="error">{errorMessage(detail.error)}</Alert>}

      {detail.isLoading ? (
        <LoadingBlock />
      ) : detail.data === undefined ? null : (
        <PartnerStatementView
          data={detail.data}
          from={from}
          to={to}
          onFromChange={setFrom}
          onToChange={setTo}
          exportPath={exportRequest.path}
          exportQuery={exportRequest.query}
          renderOrder={
            // جزئیات سفارش به دسترسی «دیدن سفارش‌ها» نیاز دارد؛ بدونش شماره فقط متن است.
            canOpenOrder
              ? (row) => (
                  <button
                    key="order"
                    type="button"
                    onClick={() => setOpenOrderId(row.order_id)}
                    className="text-brand hover:underline"
                  >
                    {row.order_number}
                  </button>
                )
              : undefined
          }
        />
      )}

      {openOrderId !== null && (
        <Modal
          open
          size="xl"
          title="سفارش"
          description="ردیف‌ها، دفتر مالکیت، پرداخت‌ها و خط زمانی."
          onClose={() => setOpenOrderId(null)}
        >
          <OrderDetailPanel orderId={openOrderId} />
        </Modal>
      )}
    </div>
  );
}
