import type { ReactNode } from "react";

import { Badge } from "@/components/ui/badge";
import { DownloadButton } from "@/components/ui/download-button";
import { JalaliDatePicker } from "@/components/ui/jalali-date-picker";
import { Money } from "@/components/ui/money";
import type { PartnerInvoiceRow, PartnerProfitDetail } from "@/lib/api/reports";
import { formatBasisPoints, formatJalaliShort, formatNumber } from "@/lib/format";

/**
 * صورت‌حساب یک شریک: فاکتورهایی که از جنسش فروخته، سود و کارمزد هر کدام،
 * موجودی باقی‌مانده، جمع‌های بازه و مانده طلب.
 *
 * یک نما برای دو جا: گزارش ادمین (`/admin/reports/partners/[owner]`) و پنل
 * خود شریک (`/partner`). هر دو از یک محاسبه می‌خوانند (`PartnerStatement`)،
 * پس هر دو یک عدد می‌بینند.
 */
export function PartnerStatementView({
  data,
  from,
  to,
  onFromChange,
  onToChange,
  exportPath,
  exportQuery,
  renderOrder,
  self = false,
}: {
  data: PartnerProfitDetail;
  from: string;
  to: string;
  onFromChange: (value: string) => void;
  onToChange: (value: string) => void;
  exportPath: string;
  exportQuery: Record<string, string>;
  /** سلول شمارهٔ فاکتور؛ پیش‌فرض متن ساده. ادمین با آن جزئیات سفارش را باز می‌کند. */
  renderOrder?: (row: PartnerInvoiceRow) => ReactNode;
  /** خود شریک می‌بیند: «شما» به‌جای «این شریک». */
  self?: boolean;
}) {
  const who = self ? "شما" : "این شریک";

  return (
    <>
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <div className="flex items-center gap-2">
            <h1 className="text-brand text-2xl font-bold">{data.owner.name}</h1>
            <Badge tone={data.owner.type === "core" ? "brand" : "neutral"}>
              {data.owner.type === "core" ? "اصلی" : "عادی"}
            </Badge>
          </div>
          <p className="text-ink-muted mt-1 text-sm">
            نرخ کارمزد: {formatBasisPoints(data.owner.commission_rate_bp)}
          </p>
        </div>

        <DownloadButton
          variant="secondary"
          size="sm"
          path={exportPath}
          query={exportQuery}
        >
          خروجی اکسل فاکتورها
        </DownloadButton>
      </header>

      <div className="plain-surface flex flex-wrap items-end gap-3 rounded-2xl p-4">
        <label className="text-sm">
          <span className="text-ink-muted mb-1 block text-xs">از تاریخ</span>
          <JalaliDatePicker value={from} onChange={onFromChange} />
        </label>
        <label className="text-sm">
          <span className="text-ink-muted mb-1 block text-xs">تا تاریخ</span>
          <JalaliDatePicker value={to} onChange={onToChange} />
        </label>
      </div>

      {/* مانده طلب — همیشه «الان» است، بی‌ربط به بازه بالا. */}
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Figure
          label="سود ساخته‌شده (کل تاریخچه)"
          value=<Money rial={data.balance.earned_rial} />
        />
        <Figure label="تسویه‌شده" value=<Money rial={data.balance.settled_rial} /> />
        <Figure
          label="مانده طلب (قابل تسویه)"
          value=<Money rial={data.balance.balance_rial} />
          emphasize
        />
        {/* سود سفارش‌هایی که پولشان کامل است ولی چکشان هنوز پاس نشده. */}
        <Figure
          label="در انتظار نقد شدن چک"
          value=<Money rial={data.balance.pending_rial} />
        />
      </div>

      {/* جمع بازه انتخاب‌شده بالا. */}
      <section className="space-y-2">
        <h2 className="text-sm font-bold">جمع همین بازه</h2>
        <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
          <Figure
            label="تعداد فاکتور"
            value={formatNumber(data.totals.invoice_count)}
            small
          />
          <Figure label="تعداد کالا" value={formatNumber(data.totals.qty)} small />
          <Figure label="سود" value=<Money rial={data.totals.profit_rial} /> small />
          <Figure
            label="کارمزد داده‌شده"
            value=<Money rial={data.totals.commission_paid_rial} />
            small
          />
          <Figure
            label="هزینه اعتبار"
            value=<Money rial={data.totals.credit_cost_rial} />
            small
          />
          <Figure
            label="سود نهایی"
            value=<Money rial={data.totals.final_profit_rial} />
            small
            emphasize
          />
        </div>
      </section>

      <section className="space-y-2">
        <h2 className="text-sm font-bold">فاکتورهایی که از جنس {who} فروخته‌اند</h2>
        <Table
          head={[
            "شماره فاکتور",
            "تاریخ",
            "کالا",
            "تعداد",
            "سود",
            "کارمزد داده‌شده",
            "سهم کارمزد",
            "هزینه اعتبار",
            "سود نهایی",
          ]}
          rows={data.invoices.map((row) => [
            renderOrder !== undefined ? (
              renderOrder(row)
            ) : (
              <span key="order">{row.order_number}</span>
            ),
            row.placed_at === null ? "—" : formatJalaliShort(row.placed_at),
            row.product_name,
            formatNumber(row.qty),
            <Money key="profit_rial" rial={row.profit_rial} />,
            <Money key="commission_paid_rial" rial={row.commission_paid_rial} />,
            <Money key="commission_share_rial" rial={row.commission_share_rial} />,
            <Money key="credit_cost_rial" rial={row.credit_cost_rial} />,
            <Money key="final_profit_rial" rial={row.final_profit_rial} />,
          ])}
          emptyMessage={`در این بازه فاکتوری از جنس ${who} فروخته نشده.`}
        />
      </section>

      <section className="space-y-2">
        <h2 className="text-sm font-bold">موجودی باقی‌مانده نزد {who}</h2>
        <p className="text-ink-muted text-xs">
          این بخش مستقل از بازه بالاست — موجودی همین الان را نشان می‌دهد.
        </p>
        <Table
          head={["کالا", "موجود", "رزروشده", "ارزش به قیمت خرید"]}
          rows={data.remaining_stock.map((row) => [
            row.product_name,
            formatNumber(row.on_hand),
            formatNumber(row.reserved),
            <Money key="value_rial" rial={row.value_rial} />,
          ])}
          emptyMessage="موجودی باقی‌مانده‌ای ندارد."
        />
      </section>
    </>
  );
}

export function Figure({
  label,
  value,
  small = false,
  emphasize = false,
}: {
  label: string;
  value: ReactNode;
  small?: boolean;
  emphasize?: boolean;
}) {
  return (
    <div className="plain-surface rounded-2xl p-4">
      <p className="text-ink-muted text-xs">{label}</p>
      <p
        className={
          (small ? "mt-1 text-base" : "mt-1 text-lg") +
          " font-bold " +
          (emphasize ? "text-brand" : "")
        }
        data-numeric
      >
        {value}
      </p>
    </div>
  );
}

export function Table({
  head,
  rows,
  emptyMessage,
}: {
  head: string[];
  rows: React.ReactNode[][];
  emptyMessage: string;
}) {
  return (
    <div className="plain-surface overflow-x-auto rounded-2xl">
      <table className="w-full text-sm">
        <thead className="bg-page-tint text-ink-muted text-xs">
          <tr>
            {head.map((label) => (
              <th key={label} className="px-4 py-3 text-start font-medium">
                {label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-line divide-y">
          {rows.map((row, index) => (
            <tr key={index}>
              {row.map((cell, cellIndex) => (
                <td key={cellIndex} className="px-4 py-3" data-numeric>
                  {cell}
                </td>
              ))}
            </tr>
          ))}

          {rows.length === 0 && (
            <tr>
              <td colSpan={head.length} className="text-ink-muted px-4 py-8 text-center">
                {emptyMessage}
              </td>
            </tr>
          )}
        </tbody>
      </table>
    </div>
  );
}
