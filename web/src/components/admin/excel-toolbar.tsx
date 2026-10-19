"use client";

import { useRef, useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { DownloadButton } from "@/components/ui/download-button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { excelExportPath, useImportExcel, type ExcelKind } from "@/lib/api/excel";
import { errorMessage } from "@/lib/api/errors";

/**
 * دکمه‌های «خروجی اکسل» و «ورود اکسل» — یک کامپوننت برای هر سه صفحه
 * (محصولات، قیمت‌ها، موجودی) تا رفتارشان یکی بماند.
 *
 * ورود اکسل **همه‌یا‌هیچ نیست**: هر ردیف جدا پردازش می‌شود و نتیجه،
 * شمار موفق و فهرست خطای هر ردیف را نشان می‌دهد.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export function ExcelToolbar({
  kind,
  canImport,
  needsReason,
}: {
  kind: ExcelKind;
  canImport: boolean;
  needsReason?: boolean;
}) {
  const [open, setOpen] = useState(false);

  return (
    <div className="flex flex-wrap gap-2">
      <DownloadButton variant="secondary" path={excelExportPath(kind)}>
        خروجی اکسل
      </DownloadButton>

      {canImport && (
        <Button variant="secondary" onClick={() => setOpen(true)}>
          ورود از اکسل
        </Button>
      )}

      {open && (
        <ImportModal
          kind={kind}
          needsReason={needsReason === true}
          onClose={() => setOpen(false)}
        />
      )}
    </div>
  );
}

function ImportModal({
  kind,
  needsReason,
  onClose,
}: {
  kind: ExcelKind;
  needsReason: boolean;
  onClose: () => void;
}) {
  const importExcel = useImportExcel(kind);
  const fileRef = useRef<HTMLInputElement>(null);
  const [reason, setReason] = useState("");

  return (
    <Modal
      open
      title="ورود از اکسل"
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>

          <Button
            loading={importExcel.isPending}
            onClick={() => {
              const file = fileRef.current?.files?.[0];
              if (file === undefined) return;
              importExcel.mutate({ file, reason: needsReason ? reason : undefined });
            }}
          >
            بارگذاری
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {importExcel.isError && (
          <Alert tone="error">{errorMessage(importExcel.error)}</Alert>
        )}

        <Field label="فایل اکسل" required>
          {(props) => (
            <input
              {...props}
              ref={fileRef}
              type="file"
              accept=".xlsx,.xls,.csv"
              className={inputClass}
            />
          )}
        </Field>

        {needsReason && (
          <Field
            label="دلیل پیش‌فرض اصلاح موجودی"
            required
            hint="هر ردیف می‌تواند دلیل خودش را هم داشته باشد."
          >
            {(props) => (
              <input
                {...props}
                className={inputClass}
                value={reason}
                onChange={(event) => setReason(event.target.value)}
              />
            )}
          </Field>
        )}

        {importExcel.isSuccess && (
          <div className="space-y-2 text-sm">
            <Alert tone={importExcel.data.failed === 0 ? "success" : "warning"}>
              {importExcel.data.created} ساخته شد، {importExcel.data.updated} به‌روزرسانی
              شد
              {importExcel.data.failed > 0 &&
                `، ${importExcel.data.failed} ردیف خطا داشت`}
              .
            </Alert>

            {importExcel.data.errors.length > 0 && (
              <ul className="divide-line border-line thin-scroll max-h-48 list-none divide-y overflow-y-auto rounded-xl border">
                {importExcel.data.errors.map((error, index) => (
                  <li key={`${error.row}-${index}`} className="text-ink-muted px-3 py-2">
                    ردیف {error.row}: {error.message}
                  </li>
                ))}
              </ul>
            )}
          </div>
        )}
      </div>
    </Modal>
  );
}
