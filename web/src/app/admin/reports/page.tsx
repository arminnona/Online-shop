"use client";

import Link from "next/link";
import { useState, type ReactNode } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { DownloadButton } from "@/components/ui/download-button";
import { inputClass } from "@/components/ui/field";
import { JalaliDatePicker } from "@/components/ui/jalali-date-picker";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  reportExportRequest,
  useChequeReport,
  useCreditReport,
  useInventoryValueReport,
  useOutstandingReport,
  usePartnerProfitReport,
  useSalesReport,
  useVatReport,
  type DateRange,
  type SalesGroupBy,
} from "@/lib/api/reports";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatJalaliShort, formatNumber } from "@/lib/format";

import { Money } from "@/components/ui/money";
type ReportTab =
  "sales" | "partner-profit" | "vat" | "cheques" | "outstanding" | "credit" | "inventory";

/** دسترسی هر تب؛ فهرست یعنی **همه** لازم‌اند (همان middleware مسیر API). */
const TABS: { id: ReportTab; label: string; permission: string | string[] }[] = [
  { id: "sales", label: "فروش", permission: "reports.sales" },
  { id: "partner-profit", label: "سود و کارمزد شرکا", permission: "reports.finance" },
  { id: "vat", label: "ارزش افزوده", permission: "reports.finance" },
  { id: "cheques", label: "چک‌ها", permission: "reports.finance" },
  { id: "outstanding", label: "بدهی سفارش‌ها", permission: "reports.finance" },
  { id: "credit", label: "اعتبار", permission: "reports.finance" },
  {
    id: "inventory",
    label: "ارزش موجودی",
    permission: ["reports.inventory", "inventory.view_costs"],
  },
];

/** گزارش‌هایی که وضعیت «همین لحظه»اند و بازهٔ تاریخ ندارند. */
const SNAPSHOT_TABS: ReportTab[] = ["outstanding", "inventory"];

/**
 * گزارش‌ها — SPEC بخش ۱۹.
 *
 * بازه با تقویم شمسی انتخاب می‌شود، نه فیلد متنی: یک تاریخ نصفه‌کاره
 * که همین حین تایپ به سرور فرستاده شود، همان چیزی بود که خطا می‌داد
 * (خواسته کاربر، ۱۴۰۵/۰۷/۱۳). خالی‌گذاشتن هر دو یعنی «کل تاریخچه».
 */
export default function ReportsPage() {
  const { can } = useAuth();
  const tabs = TABS.filter((item) =>
    Array.isArray(item.permission)
      ? item.permission.every((one) => can(one))
      : can(item.permission),
  );
  const [chosen, setTab] = useState<ReportTab | null>(null);
  // تب انتخاب‌شده اگر دیگر مجاز نیست (یا هنوز چیزی انتخاب نشده)، اولین تب مجاز.
  const tab = tabs.find((item) => item.id === chosen)?.id ?? tabs[0]?.id ?? null;
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");

  const range: DateRange = { from: from || undefined, to: to || undefined };
  // تاریخ شمسی با صفر پر شده است، پس مقایسه رشته‌ای ترتیب را درست می‌دهد.
  const invalidRange = from !== "" && to !== "" && from > to;

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-brand text-2xl font-bold">گزارش‌ها</h1>
        <p className="text-ink-muted mt-1 text-sm">
          همه با بازه تاریخ شمسی فیلتر می‌شوند و خروجی اکسل دارند.
        </p>
      </header>

      <nav className="plain-surface flex flex-wrap gap-1 rounded-2xl p-1">
        {tabs.map((item) => (
          <button
            key={item.id}
            type="button"
            className={cn(
              "rounded-xl px-3 py-2 text-sm transition",
              tab === item.id ? "bg-brand text-white" : "hover:bg-page-tint",
            )}
            onClick={() => setTab(item.id)}
          >
            {item.label}
          </button>
        ))}
      </nav>

      {tab === null && <Alert tone="warning">به هیچ‌یک از گزارش‌ها دسترسی ندارید.</Alert>}

      {tab !== null && !SNAPSHOT_TABS.includes(tab) && (
        <div className="plain-surface flex flex-wrap items-end gap-3 rounded-2xl p-4">
          <label className="text-sm">
            <span className="text-ink-muted mb-1 block text-xs">از تاریخ</span>
            <JalaliDatePicker value={from} onChange={setFrom} />
          </label>
          <label className="text-sm">
            <span className="text-ink-muted mb-1 block text-xs">تا تاریخ</span>
            <JalaliDatePicker value={to} onChange={setTo} />
          </label>
        </div>
      )}

      {invalidRange && (
        <Alert tone="error">«از تاریخ» نمی‌تواند بعد از «تا تاریخ» باشد.</Alert>
      )}

      {invalidRange ? null : tab === "sales" && <SalesReport range={range} />}
      {!invalidRange && tab === "partner-profit" && <PartnerProfitReport range={range} />}
      {!invalidRange && tab === "vat" && <VatReport range={range} />}
      {!invalidRange && tab === "cheques" && <ChequeReport range={range} />}
      {tab === "outstanding" && <OutstandingReport />}
      {!invalidRange && tab === "credit" && <CreditReportView range={range} />}
      {tab === "inventory" && <InventoryValueReport />}
    </div>
  );
}

function ExportButton({
  path,
  range,
  extra,
}: {
  path: string;
  range: DateRange;
  extra?: Record<string, string>;
}) {
  const request = reportExportRequest(path, range, extra);

  return (
    <DownloadButton
      variant="secondary"
      size="sm"
      path={request.path}
      query={request.query}
    >
      خروجی اکسل
    </DownloadButton>
  );
}

function SalesReport({ range }: { range: DateRange }) {
  const [groupBy, setGroupBy] = useState<SalesGroupBy>("day");
  const report = useSalesReport(range, groupBy);

  return (
    <section className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <select
          className={inputClass + " w-auto"}
          value={groupBy}
          onChange={(event) => setGroupBy(event.target.value as SalesGroupBy)}
        >
          <option value="day">به تفکیک روز</option>
          <option value="month">به تفکیک ماه</option>
          <option value="product">به تفکیک کالا</option>
          <option value="category">به تفکیک دسته</option>
          <option value="group">به تفکیک گروه مشتری</option>
        </select>

        <ExportButton path="sales" range={range} extra={{ group_by: groupBy }} />
      </div>

      {report.isError && <Alert tone="error">{errorMessage(report.error)}</Alert>}

      {report.isLoading ? (
        <LoadingBlock />
      ) : (
        <Table
          head={[
            report.data?.group_label ?? "روز",
            "تعداد سفارش",
            "تعداد کالا",
            "مبلغ ناخالص",
            "مالیات",
          ]}
          rows={(report.data?.rows ?? []).map((row) => [
            row.label,
            formatNumber(row.order_count),
            formatNumber(row.qty),
            <Money key="gross_rial" rial={row.gross_rial} />,
            <Money key="vat_rial" rial={row.vat_rial} />,
          ])}
        />
      )}
    </section>
  );
}

function PartnerProfitReport({ range }: { range: DateRange }) {
  const report = usePartnerProfitReport(range);

  return (
    <section className="space-y-3">
      <div className="flex justify-end">
        <ExportButton path="partner-profit" range={range} />
      </div>

      {report.isError && <Alert tone="error">{errorMessage(report.error)}</Alert>}

      {report.isLoading ? (
        <LoadingBlock />
      ) : (
        <Table
          head={[
            "شریک",
            "نوع",
            "تعداد",
            "سود",
            "کارمزد داده",
            "سهم کارمزد",
            "هزینه اعتبار",
            "سود نهایی",
          ]}
          rows={(report.data ?? []).map((row) => [
            <Link
              key="name"
              href={`/admin/reports/partners/${row.owner_id}`}
              className="text-brand hover:underline"
            >
              {row.owner_name}
            </Link>,
            <Badge key="type" tone={row.owner_type === "core" ? "brand" : "neutral"}>
              {row.owner_type === "core" ? "اصلی" : "عادی"}
            </Badge>,
            formatNumber(row.qty),
            <Money key="profit_rial" rial={row.profit_rial} />,
            <Money key="commission_paid_rial" rial={row.commission_paid_rial} />,
            <Money key="commission_share_rial" rial={row.commission_share_rial} />,
            <Money key="credit_cost_rial" rial={row.credit_cost_rial} />,
            <Money key="final_profit_rial" rial={row.final_profit_rial} />,
          ])}
        />
      )}
    </section>
  );
}

function VatReport({ range }: { range: DateRange }) {
  const report = useVatReport(range);

  return (
    <section className="space-y-3">
      <div className="flex justify-end">
        <ExportButton path="vat" range={range} />
      </div>

      {report.isError && <Alert tone="error">{errorMessage(report.error)}</Alert>}

      {report.isLoading ? (
        <LoadingBlock />
      ) : (
        <Table
          head={["روز", "جمع بدون مالیات", "مالیات"]}
          rows={(report.data ?? []).map((row) => [
            row.day,
            <Money key="net_rial" rial={row.net_rial} />,
            <Money key="vat_rial" rial={row.vat_rial} />,
          ])}
        />
      )}
    </section>
  );
}

function ChequeReport({ range }: { range: DateRange }) {
  const report = useChequeReport(range);

  return (
    <section className="space-y-3">
      <div className="flex justify-end">
        <ExportButton path="cheques" range={range} />
      </div>

      {report.isError && <Alert tone="error">{errorMessage(report.error)}</Alert>}

      {report.isLoading ? (
        <LoadingBlock />
      ) : (
        <Table
          head={["شماره سفارش", "بانک", "شماره چک", "سررسید", "وضعیت", "مبلغ"]}
          rows={(report.data ?? []).map((row) => [
            row.order_number,
            row.bank,
            row.number,
            formatJalaliShort(row.due_date),
            row.status,
            <Money key="amount_rial" rial={row.amount_rial} />,
          ])}
        />
      )}
    </section>
  );
}

function OutstandingReport() {
  const report = useOutstandingReport();

  return (
    <section className="space-y-3">
      <div className="flex justify-end">
        <ExportButton path="outstanding" range={{}} />
      </div>

      {report.isError && <Alert tone="error">{errorMessage(report.error)}</Alert>}

      {report.isLoading ? (
        <LoadingBlock />
      ) : (
        <Table
          head={["شماره سفارش", "مشتری", "مبلغ کل", "پرداخت‌شده", "مانده"]}
          rows={(report.data ?? []).map((row) => [
            row.number,
            row.customer_name,
            <Money key="total_rial" rial={row.total_rial} />,
            <Money key="paid_rial" rial={row.paid_rial} />,
            <Money key="outstanding_rial" rial={row.outstanding_rial} />,
          ])}
        />
      )}
    </section>
  );
}

function InventoryValueReport() {
  const report = useInventoryValueReport();
  const rows = report.data ?? [];
  const total = rows.reduce((sum, row) => sum + row.value_rial, 0);

  return (
    <section className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-ink-muted text-sm">موجودی همین لحظه، به قیمت خرید هر دسته.</p>
        <ExportButton path="inventory" range={{}} />
      </div>

      {report.isError && <Alert tone="error">{errorMessage(report.error)}</Alert>}

      {report.isLoading ? (
        <LoadingBlock />
      ) : (
        <>
          <Table
            head={["مالک", "موجودی", "رزرو", "ارزش به قیمت خرید"]}
            rows={rows.map((row) => [
              row.owner_name,
              formatNumber(row.on_hand),
              formatNumber(row.reserved),
              <Money key="value_rial" rial={row.value_rial} />,
            ])}
          />
          {rows.length > 0 && (
            <Figure label="جمع ارزش انبار" value={<Money rial={total} />} />
          )}
        </>
      )}
    </section>
  );
}

function CreditReportView({ range }: { range: DateRange }) {
  const report = useCreditReport(range);

  if (report.isLoading) return <LoadingBlock />;
  if (report.isError) return <Alert tone="error">{errorMessage(report.error)}</Alert>;
  if (report.data === undefined) return null;

  return (
    <section className="space-y-3">
      <div className="flex justify-end">
        <ExportButton path="credit" range={range} />
      </div>

      <div className="grid gap-3 sm:grid-cols-4">
        <Figure label="صادرشده" value=<Money rial={report.data.issued_rial} /> />
        <Figure label="مصرف‌شده" value=<Money rial={report.data.spent_rial} /> />
        <Figure label="مانده کل" value=<Money rial={report.data.balance_rial} /> />
        <Figure
          label="برگشتی به مالکان (انقضا)"
          value=<Money rial={report.data.refunded_rial} />
        />
      </div>
    </section>
  );
}

function Figure({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="plain-surface rounded-2xl p-4">
      <p className="text-ink-muted text-xs">{label}</p>
      <p className="mt-1 text-lg font-bold" data-numeric>
        {value}
      </p>
    </div>
  );
}

function Table({ head, rows }: { head: string[]; rows: React.ReactNode[][] }) {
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
                داده‌ای در این بازه نیست.
              </td>
            </tr>
          )}
        </tbody>
      </table>
    </div>
  );
}
