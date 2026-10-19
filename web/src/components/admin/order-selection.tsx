"use client";

import { useState } from "react";

import { IconClose } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { errorMessage } from "@/lib/api/errors";
import {
  ORDER_EXPORT_LABELS,
  cleanFilters,
  openOrderPdf,
  useBulkStage,
  type BulkStageResult,
  type OrderExportKind,
  type OrderFilterValues,
  type OrderRow,
  type OrderSelectionBody,
  type OrderStage,
} from "@/lib/api/orders";
import { useAuth } from "@/lib/auth";
import { toPersianDigits } from "@/lib/format";

/**
 * انتخاب گروهی سفارش‌ها — مشترک بین جدول و کانبان.
 *
 * دو حالت دارد:
 *
 *  • **تیک‌زده‌ها** — خود سفارش‌ها (نه فقط شناسه) نگه داشته می‌شوند تا
 *    نوار عملیات از `next_stages` آن‌ها بفهمد کدام مرحله‌ها پیشنهاد شود،
 *    حتی وقتی کاربر صفحه یا فیلتر را عوض کرده است.
 *  • **همهٔ نتیجهٔ فیلتر** (مثل Gmail) — سرور خودش فیلتر را اجرا می‌کند و
 *    صفحه‌های دیگر هم می‌آیند. در این حالت تیک زدن یا برداشتن یک
 *    سفارش، انتخاب را به «تیک‌زده‌ها»ی همان سفارش‌های دیدنی برمی‌گرداند؛
 *    وگرنه نوار «همه» می‌گفت ولی سفارشی که کاربر برداشته بود هم می‌رفت.
 */
export interface OrderSelection {
  rows: Map<number, OrderRow>;
  all: { filters: Partial<OrderFilterValues>; count: number } | null;
  count: number;
  isSelected: (id: number) => boolean;
  toggle: (row: OrderRow, visible: OrderRow[]) => void;
  setMany: (rows: OrderRow[], on: boolean) => void;
  selectAllMatching: (
    filters: Partial<OrderFilterValues>,
    count: number,
    visible: OrderRow[],
  ) => void;
  clear: () => void;
  body: () => OrderSelectionBody;
}

export function useOrderSelection(): OrderSelection {
  const [rows, setRows] = useState<Map<number, OrderRow>>(new Map());
  const [all, setAll] = useState<OrderSelection["all"]>(null);

  const count = all !== null ? all.count : rows.size;

  return {
    rows,
    all,
    count,

    isSelected: (id) => all !== null || rows.has(id),

    toggle: (row, visible) => {
      const next = new Map(rows);

      // خروج از حالت «همه»: فقط همین سفارش‌های دیدنی می‌مانند.
      if (all !== null) {
        next.clear();
        visible.forEach((one) => next.set(one.id, one));
      }

      if (next.has(row.id)) next.delete(row.id);
      else next.set(row.id, row);

      setAll(null);
      setRows(next);
    },

    setMany: (list, on) => {
      const next = new Map(all !== null ? [] : rows);
      list.forEach((row) => (on ? next.set(row.id, row) : next.delete(row.id)));

      setAll(null);
      setRows(next);
    },

    selectAllMatching: (filters, total, visible) => {
      setRows(new Map(visible.map((row) => [row.id, row])));
      setAll({ filters, count: total });
    },

    clear: () => {
      setRows(new Map());
      setAll(null);
    },

    body: () =>
      all !== null ? { filters: cleanFilters(all.filters) } : { ids: [...rows.keys()] },
  };
}

/**
 * نوار عملیات گروهی: تغییر مرحله و سه خروجی PDF.
 *
 * وقتی چیزی انتخاب نشده نمایش داده نمی‌شود. مرحله‌های پیشنهادی از
 * اجتماع `next_stages` سفارش‌های انتخاب‌شده و دسترسی کاربر می‌آید؛ هر
 * سفارشی که آن گذار برایش مجاز نباشد، سمت سرور رد و در گزارش پایانی
 * با دلیلش نشان داده می‌شود.
 */
export function OrderBulkBar({ selection }: { selection: OrderSelection }) {
  const { can } = useAuth();
  const bulk = useBulkStage();

  const [stage, setStage] = useState<OrderStage | "">("");
  const [note, setNote] = useState("");
  const [exporting, setExporting] = useState<OrderExportKind | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<BulkStageResult | null>(null);

  if (selection.count === 0 && result === null) return null;

  const options = new Map<string, string>();
  selection.rows.forEach((row) =>
    row.next_stages.forEach((next) => {
      if (can(next.permission)) options.set(next.value, next.label);
    }),
  );

  const noteRequired = stage === "cancelled";

  async function exportPdf(kind: OrderExportKind) {
    setError(null);
    setExporting(kind);

    try {
      await openOrderPdf(kind, selection.body());
    } catch (failure) {
      setError(errorMessage(failure));
    } finally {
      setExporting(null);
    }
  }

  function applyStage() {
    if (stage === "") return;

    setError(null);

    bulk.mutate(
      {
        selection: selection.body(),
        stage,
        note: note.trim() === "" ? undefined : note.trim(),
      },
      {
        onSuccess: (data) => {
          setResult(data);
          setStage("");
          setNote("");
          selection.clear();
        },
        onError: (failure) => setError(errorMessage(failure)),
      },
    );
  }

  return (
    <>
      {selection.count > 0 && (
        <div className="sticky top-2 z-30">
          <div className="admin-card space-y-2 p-3 shadow-xl">
            {error !== null && <Alert tone="error">{error}</Alert>}

            <div className="flex flex-wrap items-center gap-2">
              <span className="text-sm font-medium" data-numeric>
                {toPersianDigits(selection.count)} سفارش انتخاب شد
                {selection.all !== null && " (همهٔ نتیجهٔ فیلتر)"}
              </span>

              <span className="flex-1" />

              {options.size > 0 && (
                <>
                  <select
                    className={inputClass + " h-9 w-auto min-w-36"}
                    aria-label="مرحلهٔ مقصد"
                    value={stage}
                    onChange={(event) => setStage(event.target.value as OrderStage | "")}
                  >
                    <option value="">تغییر مرحله به…</option>
                    {[...options].map(([value, label]) => (
                      <option key={value} value={value}>
                        {label}
                      </option>
                    ))}
                  </select>

                  {stage !== "" && (
                    <>
                      <input
                        className={inputClass + " h-9 w-44"}
                        placeholder={
                          noteRequired ? "دلیل لغو (الزامی)" : "یادداشت (اختیاری)"
                        }
                        aria-label="یادداشت"
                        value={note}
                        onChange={(event) => setNote(event.target.value)}
                      />

                      <Button
                        size="sm"
                        variant={noteRequired ? "danger" : "primary"}
                        loading={bulk.isPending}
                        disabled={noteRequired && note.trim() === ""}
                        onClick={applyStage}
                      >
                        اعمال
                      </Button>
                    </>
                  )}
                </>
              )}

              <span className="bg-line hidden h-6 w-px sm:block" aria-hidden />

              {(Object.keys(ORDER_EXPORT_LABELS) as OrderExportKind[]).map((kind) => (
                <Button
                  key={kind}
                  size="sm"
                  variant="secondary"
                  loading={exporting === kind}
                  disabled={exporting !== null}
                  onClick={() => void exportPdf(kind)}
                >
                  {ORDER_EXPORT_LABELS[kind]}
                </Button>
              ))}

              <Button
                size="sm"
                variant="ghost"
                aria-label="برداشتن انتخاب"
                onClick={selection.clear}
              >
                <IconClose className="size-4" />
              </Button>
            </div>
          </div>
        </div>
      )}

      {result !== null && (
        <Modal open title="نتیجهٔ تغییر مرحله" onClose={() => setResult(null)} size="md">
          <div className="space-y-3">
            <Alert tone={result.moved > 0 ? "success" : "error"}>
              {toPersianDigits(result.moved)} سفارش منتقل شد
              {result.failed.length > 0 &&
                `، ${toPersianDigits(result.failed.length)} سفارش نشد.`}
            </Alert>

            {result.failed.length > 0 && (
              <ul className="divide-line max-h-64 divide-y overflow-y-auto text-sm">
                {result.failed.map((item) => (
                  <li key={item.number} className="py-2">
                    <span className="font-medium" dir="ltr" data-numeric>
                      {item.number}
                    </span>
                    <span className="text-ink-muted block text-xs">{item.message}</span>
                  </li>
                ))}
              </ul>
            )}

            <div className="flex justify-end">
              <Button onClick={() => setResult(null)}>بستن</Button>
            </div>
          </div>
        </Modal>
      )}
    </>
  );
}
