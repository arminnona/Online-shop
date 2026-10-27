/**
 * گزارش‌ها — SPEC بخش ۱۹. همه با بازه تاریخ شمسی فیلتر می‌شوند و
 * خروجی اکسل دارند (دانلود با `?export=1`).
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/ReportController.php
 */

import { useQuery } from "@tanstack/react-query";

import { api } from "@/lib/api/client";

export interface DateRange {
  from?: string;
  to?: string;
}

/** مسیر و پارامترهای خروجی اکسل، برای `DownloadButton`. */
export function reportExportRequest(
  path: string,
  range: DateRange,
  extra?: Record<string, string>,
): { path: string; query: Record<string, string> } {
  const query: Record<string, string> = { export: "1", ...extra };
  if (range.from) query.from = range.from;
  if (range.to) query.to = range.to;

  return { path: `/admin/reports/${path}`, query };
}

export type SalesGroupBy = "day" | "month" | "product" | "category" | "group";

export interface SalesRow {
  label: string;
  order_count: number;
  qty: number;
  gross_rial: number;
  vat_rial: number;
}

export function useSalesReport(range: DateRange, groupBy: SalesGroupBy, enabled = true) {
  return useQuery({
    enabled,
    queryKey: ["reports", "sales", range, groupBy],
    queryFn: async () =>
      (
        await api.get<{ group_label: string; rows: SalesRow[] }>("/admin/reports/sales", {
          query: { from: range.from, to: range.to, group_by: groupBy },
        })
      ).data,
  });
}

export interface PartnerProfitRow {
  owner_id: number;
  owner_name: string;
  owner_type: "core" | "regular";
  qty: number;
  profit_rial: number;
  commission_paid_rial: number;
  commission_share_rial: number;
  credit_cost_rial: number;
  final_profit_rial: number;
}

export function usePartnerProfitReport(range: DateRange, enabled = true) {
  return useQuery({
    enabled,
    queryKey: ["reports", "partner-profit", range],
    queryFn: async () =>
      (
        await api.get<PartnerProfitRow[]>("/admin/reports/partner-profit", {
          query: { from: range.from, to: range.to },
        })
      ).data,
  });
}

export interface PartnerInvoiceRow {
  order_id: number;
  order_number: string;
  placed_at: string | null;
  product_name: string;
  qty: number;
  profit_rial: number;
  commission_paid_rial: number;
  commission_share_rial: number;
  credit_cost_rial: number;
  final_profit_rial: number;
}

export interface PartnerRemainingStockRow {
  product_id: number;
  product_name: string;
  on_hand: number;
  reserved: number;
  value_rial: number;
}

export interface PartnerProfitDetail {
  owner: {
    id: number;
    name: string;
    type: "core" | "regular";
    commission_rate_bp: number;
  };
  balance: {
    earned_rial: number;
    settled_rial: number;
    balance_rial: number;
    pending_rial: number;
  };
  totals: {
    invoice_count: number;
    qty: number;
    profit_rial: number;
    commission_paid_rial: number;
    commission_share_rial: number;
    credit_cost_rial: number;
    final_profit_rial: number;
  };
  remaining_stock: PartnerRemainingStockRow[];
  invoices: PartnerInvoiceRow[];
}

export function usePartnerProfitDetail(ownerId: number, range: DateRange) {
  return useQuery({
    queryKey: ["reports", "partner-profit", "detail", ownerId, range],
    queryFn: async () =>
      (
        await api.get<PartnerProfitDetail>(`/admin/reports/partner-profit/${ownerId}`, {
          query: { from: range.from, to: range.to },
        })
      ).data,
  });
}

export interface VatRow {
  day: string;
  net_rial: number;
  vat_rial: number;
}

export function useVatReport(range: DateRange) {
  return useQuery({
    queryKey: ["reports", "vat", range],
    queryFn: async () =>
      (
        await api.get<VatRow[]>("/admin/reports/vat", {
          query: { from: range.from, to: range.to },
        })
      ).data,
  });
}

export interface ChequeReportRow {
  order_number: string;
  bank: string;
  number: string;
  due_date: string;
  status: string;
  amount_rial: number;
}

export function useChequeReport(range: DateRange, enabled = true) {
  return useQuery({
    enabled,
    queryKey: ["reports", "cheques", range],
    queryFn: async () =>
      (
        await api.get<ChequeReportRow[]>("/admin/reports/cheques", {
          query: { from: range.from, to: range.to },
        })
      ).data,
  });
}

export interface OutstandingRow {
  number: string;
  customer_name: string;
  total_rial: number;
  paid_rial: number;
  outstanding_rial: number;
}

export function useOutstandingReport(enabled = true) {
  return useQuery({
    enabled,
    queryKey: ["reports", "outstanding"],
    queryFn: async () =>
      (await api.get<OutstandingRow[]>("/admin/reports/outstanding")).data,
  });
}

export interface CreditReport {
  issued_rial: number;
  spent_rial: number;
  balance_rial: number;
  refunded_rial: number;
}

export function useCreditReport(range: DateRange, enabled = true) {
  return useQuery({
    enabled,
    queryKey: ["reports", "credit", range],
    queryFn: async () =>
      (
        await api.get<CreditReport>("/admin/reports/credit", {
          query: { from: range.from, to: range.to },
        })
      ).data,
  });
}

export interface InventoryValueRow {
  owner_id: number;
  owner_name: string;
  on_hand: number;
  reserved: number;
  value_rial: number;
}

/** ارزش موجودی به قیمت خرید، به تفکیک مالک — همین لحظه، بی بازهٔ تاریخ. */
export function useInventoryValueReport() {
  return useQuery({
    queryKey: ["reports", "inventory"],
    queryFn: async () =>
      (await api.get<InventoryValueRow[]>("/admin/reports/inventory")).data,
  });
}
