"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { useActivityLog, type ActivityRow } from "@/lib/api/activity";
import { formatJalaliDateTime } from "@/lib/format";

/**
 * لاگ تغییرات — SPEC بخش ۱۷.
 *
 * مقدار قبل و بعد با `LogsActivity` روی خود مدل‌ها ثبت می‌شود؛ این
 * صفحه فقط می‌خواند.
 */
export default function ActivityLogPage() {
  const [logName, setLogName] = useState("");
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState<ActivityRow | null>(null);

  const log = useActivityLog({ logName: logName || undefined, page });

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-brand text-2xl font-bold">لاگ تغییرات</h1>
          <p className="text-ink-muted mt-1 text-sm">
            هر تغییر قیمت، موجودی، مالکیت، مرحله سفارش، پرداخت، اعتبار، نقش و تنظیمات، با
            کاربر و زمانش.
          </p>
        </div>

        <select
          aria-label="فیلتر موضوع لاگ"
          className={inputClass + " w-auto"}
          value={logName}
          onChange={(event) => {
            setLogName(event.target.value);
            setPage(1);
          }}
        >
          <option value="">همه</option>
          {(log.data?.logNames ?? []).map((name) => (
            <option key={name} value={name}>
              {name}
            </option>
          ))}
        </select>
      </header>

      {log.isError && <Alert tone="error">{errorMessage(log.error)}</Alert>}

      {log.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">زمان</th>
                <th className="px-4 py-3 text-start font-medium">موضوع</th>
                <th className="px-4 py-3 text-start font-medium">رویداد</th>
                <th className="px-4 py-3 text-start font-medium">کاربر</th>
                <th className="px-4 py-3 text-start font-medium">IP</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {(log.data?.rows ?? []).map((row) => (
                <tr key={row.id}>
                  <td className="text-ink-muted px-4 py-3 text-xs" data-numeric>
                    {row.created_at !== null ? formatJalaliDateTime(row.created_at) : "—"}
                  </td>
                  <td className="px-4 py-3">
                    {row.log_name} {row.subject_type !== null && `#${row.subject_id}`}
                  </td>
                  <td className="px-4 py-3">
                    <Badge>{row.event ?? "—"}</Badge>
                  </td>
                  <td className="px-4 py-3">{row.causer_name ?? "سیستم"}</td>
                  <td className="text-ink-muted px-4 py-3 text-xs" dir="ltr">
                    {row.request_ip ?? "—"}
                  </td>
                  <td className="px-4 py-3 text-end">
                    {(row.before !== null || row.after !== null) && (
                      <button
                        type="button"
                        className="text-brand text-xs underline"
                        onClick={() => setOpen(row)}
                      >
                        جزئیات
                      </button>
                    )}
                  </td>
                </tr>
              ))}

              {(log.data?.rows ?? []).length === 0 && (
                <tr>
                  <td colSpan={6} className="text-ink-muted px-4 py-8 text-center">
                    هنوز تغییری ثبت نشده است.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      <Pagination
        page={Number(log.data?.meta.page ?? 1)}
        lastPage={Number(log.data?.meta.last_page ?? 1)}
        total={Number(log.data?.meta.total ?? 0)}
        onChange={setPage}
      />

      {open !== null && (
        <Modal
          open
          title={`${open.log_name ?? ""} #${open.subject_id ?? ""}`}
          onClose={() => setOpen(null)}
        >
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <p className="text-ink-muted mb-1 text-xs">قبل</p>
              <pre
                className="bg-page-tint max-h-64 overflow-auto rounded-xl p-3 text-xs"
                dir="ltr"
              >
                {open.before == null ? "—" : JSON.stringify(open.before, null, 2)}
              </pre>
            </div>
            <div>
              <p className="text-ink-muted mb-1 text-xs">بعد</p>
              <pre
                className="bg-page-tint max-h-64 overflow-auto rounded-xl p-3 text-xs"
                dir="ltr"
              >
                {open.after == null ? "—" : JSON.stringify(open.after, null, 2)}
              </pre>
            </div>
          </div>
        </Modal>
      )}
    </div>
  );
}
