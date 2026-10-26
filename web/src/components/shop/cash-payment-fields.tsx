"use client";

import { useEffect, useMemo } from "react";

import { PaymentInfoCard } from "@/components/shop/payment-info-card";
import { Field, inputClass } from "@/components/ui/field";
import { Money } from "@/components/ui/money";
import { cn } from "@/lib/cn";
import { toEnglishDigits } from "@/lib/format";

/** سقف حجم عکس مدرک؛ همان ۵ مگابایتِ درخواست‌های پرداخت. */
export const MAX_DOCUMENT_BYTES = 5 * 1024 * 1024;

/** روش‌های پرداخت نقدی — اعتبار انتخاب نیست، یک تیک جداست. */
export type RemainderMethod = "receipt" | "card_transfer";

export interface CashDraft {
  method: RemainderMethod;
  reference: string;
  cardLast4: string;
  file: File | null;
  useCredit: boolean;
}

export const emptyCashDraft: CashDraft = {
  method: "receipt",
  reference: "",
  cardLast4: "",
  file: null,
  useCredit: false,
};

/** روش‌هایی که سرور برای این سفارش مجاز دانسته؛ چک هیچ‌وقت جزوشان نیست. */
export function cashMethods(
  allowed: string[],
): { value: RemainderMethod; label: string }[] {
  return [
    { value: "receipt" as const, label: "فیش بانکی" },
    { value: "card_transfer" as const, label: "کارت‌به‌کارت" },
  ].filter((one) => allowed.includes(one.value));
}

/** روش انتخاب‌شده، یا اولین روش مجاز اگر انتخاب مجاز نیست. */
export function effectiveMethod(draft: CashDraft, allowed: string[]): RemainderMethod {
  const methods = cashMethods(allowed);
  return methods.some((one) => one.value === draft.method)
    ? draft.method
    : (methods[0]?.value ?? "receipt");
}

/** مبلغ نقدی که پس از اعتبار می‌ماند. */
export function cashRemaining(draft: CashDraft, due: number, availableCredit: number) {
  return due - (draft.useCredit ? Math.min(due, availableCredit) : 0);
}

/** همان چیزی که سرور الزامی می‌داند: فیش عکس می‌خواهد، کارت چهار رقم آخر. */
export function cashReady(
  draft: CashDraft,
  due: number,
  availableCredit: number,
  allowed: string[],
): boolean {
  if (cashRemaining(draft, due, availableCredit) === 0) return true;
  const method = effectiveMethod(draft, allowed);
  return method === "receipt" ? draft.file !== null : draft.cardLast4.length === 4;
}

/**
 * بخش پرداخت نقدی (فیش یا کارت‌به‌کارت، با تیک اعتبار) — صفحهٔ سفارش و
 * مرحلهٔ «چک و تسویه» هر دو از همین.
 */
export function CashPaymentFields({
  title,
  amountLabel,
  due,
  availableCredit,
  allowedMethods,
  draft,
  onChange,
  error,
  documentError,
  className,
}: {
  title: string;
  amountLabel: string;
  due: number;
  availableCredit: number;
  allowedMethods: string[];
  draft: CashDraft;
  onChange: (draft: CashDraft) => void;
  /** خطای سرور برای یک فیلد (`card_last4`، `reference`) */
  error: (field: string) => string | undefined;
  documentError: string | undefined;
  className?: string;
}) {
  const methods = cashMethods(allowedMethods);
  const method = effectiveMethod(draft, allowedMethods);
  const credit = draft.useCredit ? Math.min(due, availableCredit) : 0;
  const remaining = due - credit;
  const set = (patch: Partial<CashDraft>) => onChange({ ...draft, ...patch });

  return (
    <div className={cn("space-y-4", className)}>
      <h3 className="font-bold">{title}</h3>

      {availableCredit > 0 && (
        <label className="border-line flex items-center gap-2 rounded-xl border p-3 text-sm">
          <input
            type="checkbox"
            checked={draft.useCredit}
            onChange={(event) => set({ useCredit: event.target.checked })}
          />
          استفاده از اعتبار (<Money rial={availableCredit} />)
          {draft.useCredit && (
            <span className="text-brand ms-auto font-medium" data-numeric>
              <Money rial={credit} /> کسر می‌شود
            </span>
          )}
        </label>
      )}

      {remaining === 0 ? (
        <p className="text-sm">
          اعتبار هدیهٔ شما کل این بخش را می‌پوشاند؛ نیازی به روش دیگری نیست.
        </p>
      ) : (
        <>
          <p className="text-sm">
            {amountLabel}{" "}
            <span className="font-bold" data-numeric>
              <Money rial={remaining} />
            </span>
          </p>

          <div className="flex flex-wrap gap-2">
            {methods.map((one) => (
              <button
                key={one.value}
                type="button"
                aria-pressed={method === one.value}
                onClick={() => set({ method: one.value })}
                className={cn(
                  "rounded-xl border px-3 py-1.5 text-sm transition",
                  method === one.value
                    ? "bg-brand border-brand text-white"
                    : "border-line hover:bg-page-tint",
                )}
              >
                {one.label}
              </button>
            ))}
          </div>

          <PaymentInfoCard
            method={method}
            allowedMethods={allowedMethods}
            title="اطلاعات پرداخت این روش"
          />

          <div className="grid gap-4 sm:grid-cols-2">
            {method === "card_transfer" && (
              <Field label="چهار رقم آخر کارت" required error={error("card_last4")}>
                {(props) => (
                  <input
                    {...props}
                    className={inputClass}
                    dir="ltr"
                    inputMode="numeric"
                    maxLength={4}
                    value={draft.cardLast4}
                    onChange={(event) =>
                      set({ cardLast4: toEnglishDigits(event.target.value) })
                    }
                  />
                )}
              </Field>
            )}

            <Field label="شماره پیگیری" error={error("reference")}>
              {(props) => (
                <input
                  {...props}
                  className={inputClass}
                  dir="ltr"
                  value={draft.reference}
                  onChange={(event) => set({ reference: event.target.value })}
                />
              )}
            </Field>

            <DocumentField
              label={method === "receipt" ? "عکس فیش" : "عکس مدرک پرداخت (اختیاری)"}
              required={method === "receipt"}
              file={draft.file}
              onChange={(file) => set({ file })}
              error={documentError}
            />
          </div>
        </>
      )}
    </div>
  );
}

/** انتخاب عکس مدرک، با پیش‌نمایش. */
export function DocumentField({
  label,
  required,
  file,
  onChange,
  error,
}: {
  label: string;
  required: boolean;
  file: File | null;
  onChange: (file: File | null) => void;
  error: string | undefined;
}) {
  const previewUrl = useMemo(
    () => (file === null ? null : URL.createObjectURL(file)),
    [file],
  );
  useEffect(
    () => () => {
      if (previewUrl !== null) URL.revokeObjectURL(previewUrl);
    },
    [previewUrl],
  );

  return (
    <>
      <Field label={label} required={required} className="sm:col-span-2" error={error}>
        {(props) => (
          <input
            {...props}
            type="file"
            accept="image/jpeg,image/png,image/webp"
            className={inputClass}
            onChange={(event) => onChange(event.target.files?.[0] ?? null)}
          />
        )}
      </Field>

      {previewUrl !== null && (
        // eslint-disable-next-line @next/next/no-img-element
        <img
          src={previewUrl}
          alt="پیش‌نمایش مدرک"
          className="border-line max-h-48 rounded-xl border sm:col-span-2"
        />
      )}
    </>
  );
}
