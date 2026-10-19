"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { errorMessage, fieldError } from "@/lib/api/errors";
import {
  useAttributeTypes,
  useSaveAttribute,
  type AttributeDefinition,
  type AttributeTypeName,
} from "@/lib/api/catalog";

/**
 * ساخت و ویرایش یک مشخصه دسته.
 *
 * کلید مشخصه بعد از ساخته شدن قابل تغییر نیست: مقدارهای ثبت‌شده روی
 * محصول‌ها با همان کلید ذخیره شده‌اند. پس در حالت ویرایش، فیلد کلید
 * فقط نمایشی است.
 *
 * @see docs/SPEC.md بخش ۳
 */
export type AttributeTemplate = {
  name: string;
  key: string;
  type: AttributeTypeName;
  unit_label?: string;
  options?: string[];
  is_filterable?: boolean;
};

export function AttributeForm({
  categoryId,
  attribute,
  template,
  onClose,
}: {
  categoryId: number;
  attribute: AttributeDefinition | null;
  /** پیش‌فرض‌های فرم برای مشخصه تازه (قالب‌های پیشنهادی). */
  template?: AttributeTemplate | null;
  onClose: () => void;
}) {
  const types = useAttributeTypes();
  const save = useSaveAttribute(categoryId, attribute?.id ?? null);

  const [name, setName] = useState(attribute?.name ?? template?.name ?? "");
  const [key, setKey] = useState(attribute?.key ?? template?.key ?? "");
  const [type, setType] = useState<AttributeTypeName>(
    attribute?.type ?? template?.type ?? "text",
  );
  const [unitLabel, setUnitLabel] = useState(
    attribute?.unit_label ?? template?.unit_label ?? "",
  );
  const [isRequired, setIsRequired] = useState(attribute?.is_required ?? false);
  const [isFilterable, setIsFilterable] = useState(
    attribute?.is_filterable ?? template?.is_filterable ?? false,
  );
  const [optionsText, setOptionsText] = useState(
    (attribute?.options ?? template?.options ?? []).join("\n"),
  );

  // تا فهرست نوع‌ها نرسیده، از خود نوع حدس می‌زنیم تا فرم خالی نماند.
  const needsOptions =
    types.data?.find((row) => row.value === type)?.needs_options ??
    (type === "select" || type === "multiselect");

  const options = optionsText
    .split("\n")
    .map((line) => line.trim())
    .filter((line) => line !== "");

  const optionsMissing = needsOptions && options.length === 0;

  return (
    <Modal
      open
      title={attribute === null ? "مشخصه تازه" : `ویرایش «${attribute.name}»`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>
          <Button
            loading={save.isPending}
            disabled={name.trim() === "" || optionsMissing}
            onClick={() => {
              save.mutate(
                {
                  name: name.trim(),
                  // کلید فقط در ساخت فرستاده می‌شود؛ سرور هم تغییرش را
                  // نمی‌پذیرد.
                  key: attribute === null && key.trim() !== "" ? key.trim() : undefined,
                  type,
                  options: needsOptions ? options : null,
                  unit_label: unitLabel.trim() === "" ? null : unitLabel.trim(),
                  is_required: isRequired,
                  is_filterable: isFilterable,
                },
                { onSuccess: onClose },
              );
            }}
          >
            ذخیره
          </Button>
        </>
      }
    >
      {save.isError && (
        <Alert tone="error" className="mb-4">
          {errorMessage(save.error)}
        </Alert>
      )}

      <div className="space-y-4">
        <Field label="نام مشخصه" required error={fieldError(save.error, "name")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={name}
              onChange={(event) => setName(event.target.value)}
              autoFocus
            />
          )}
        </Field>

        <Field
          label="کلید"
          hint={
            attribute === null
              ? "خالی بگذارید تا از روی نام ساخته شود."
              : "کلید پس از ساخت عوض نمی‌شود؛ مقدارهای ثبت‌شده روی محصول‌ها با همین کلید ذخیره شده‌اند."
          }
          error={fieldError(save.error, "key")}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              value={key}
              disabled={attribute !== null}
              onChange={(event) => setKey(event.target.value)}
            />
          )}
        </Field>

        <Field label="نوع" required error={fieldError(save.error, "type")}>
          {(props) => (
            <select
              {...props}
              className={inputClass}
              value={type}
              onChange={(event) => setType(event.target.value as AttributeTypeName)}
            >
              {(types.data ?? []).map((row) => (
                <option key={row.value} value={row.value}>
                  {row.label}
                </option>
              ))}
            </select>
          )}
        </Field>

        {needsOptions && (
          <Field
            label="گزینه‌ها"
            required
            hint="هر گزینه در یک خط."
            error={
              optionsMissing
                ? "برای این نوع مشخصه حداقل یک گزینه لازم است."
                : fieldError(save.error, "options")
            }
          >
            {(props) => (
              <textarea
                {...props}
                rows={5}
                className={inputClass}
                value={optionsText}
                onChange={(event) => setOptionsText(event.target.value)}
              />
            )}
          </Field>
        )}

        {type === "number" && (
          <Field
            label="واحد نمایشی"
            hint="مثلاً میلی‌متر. کنار عدد نشان داده می‌شود."
            error={fieldError(save.error, "unit_label")}
          >
            {(props) => (
              <input
                {...props}
                className={inputClass}
                value={unitLabel}
                onChange={(event) => setUnitLabel(event.target.value)}
              />
            )}
          </Field>
        )}

        <div className="flex flex-wrap gap-4 text-sm">
          <label className="flex items-center gap-2">
            <input
              type="checkbox"
              className="border-line size-4 rounded"
              checked={isRequired}
              onChange={(event) => setIsRequired(event.target.checked)}
            />
            اجباری
          </label>

          <label className="flex items-center gap-2">
            <input
              type="checkbox"
              className="border-line size-4 rounded"
              checked={isFilterable}
              onChange={(event) => setIsFilterable(event.target.checked)}
            />
            قابل فیلتر در فروشگاه
          </label>
        </div>
      </div>
    </Modal>
  );
}
