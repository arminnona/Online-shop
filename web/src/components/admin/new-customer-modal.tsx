"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { useCreateCustomer, useCustomerGroups } from "@/lib/api/customers";
import { ApiError, errorMessage, fieldError } from "@/lib/api/errors";
import { toEnglishDigits } from "@/lib/format";

/**
 * ساخت مشتری تازه (مثلاً برای سفارش تلفنیِ کسی که هنوز حساب ندارد).
 *
 * فقط نام و موبایل لازم است؛ حساب بی‌رمز ساخته می‌شود و مشتری بعداً با کد پیامکی
 * وارد می‌شود. اگر موبایل قبلاً ثبت شده باشد، خطای مبهم نمی‌دهیم: همان مشتری را
 * پیشنهاد می‌کنیم باز شود.
 */
export function NewCustomerModal({
  onClose,
  onDone,
}: {
  onClose: () => void;
  /** شناسهٔ مشتریِ ساخته‌شده (یا مشتریِ موجود، اگر کاربر آن را انتخاب کرد). */
  onDone: (customerId: number) => void;
}) {
  const create = useCreateCustomer();
  const groups = useCustomerGroups();

  const [name, setName] = useState("");
  const [mobile, setMobile] = useState("");
  const [groupId, setGroupId] = useState("");
  const [nationalId, setNationalId] = useState("");
  const [note, setNote] = useState("");

  const existingId =
    create.error instanceof ApiError &&
    typeof create.error.meta.existing_customer_id === "number"
      ? create.error.meta.existing_customer_id
      : null;

  const submit = () =>
    create.mutate(
      {
        name: name.trim(),
        mobile: toEnglishDigits(mobile).trim(),
        group_id: groupId === "" ? undefined : Number(groupId),
        national_id: toEnglishDigits(nationalId).replace(/\D/g, "") || undefined,
        note: note.trim() || undefined,
      },
      { onSuccess: (customer) => onDone(customer.id) },
    );

  return (
    <Modal
      open
      title="مشتری جدید"
      description="مشتری با کد پیامکی وارد می‌شود؛ رمز لازم نیست."
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            انصراف
          </Button>
          <Button
            loading={create.isPending}
            disabled={name.trim().length < 2 || mobile.trim().length < 10}
            onClick={submit}
          >
            ساخت مشتری
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {create.isError && (
          <Alert tone="error">
            {errorMessage(create.error)}
            {existingId !== null && (
              <button
                type="button"
                className="text-brand ms-2 font-bold underline"
                onClick={() => onDone(existingId)}
              >
                باز کردن همان مشتری
              </button>
            )}
          </Alert>
        )}

        <Field
          label="نام و نام خانوادگی"
          required
          error={fieldError(create.error, "name")}
        >
          {(props) => (
            <input
              {...props}
              autoFocus
              value={name}
              onChange={(event) => setName(event.target.value)}
              maxLength={100}
              className={inputClass}
            />
          )}
        </Field>

        <Field label="شمارهٔ موبایل" required error={fieldError(create.error, "mobile")}>
          {(props) => (
            <input
              {...props}
              value={mobile}
              onChange={(event) => setMobile(event.target.value)}
              inputMode="tel"
              dir="ltr"
              placeholder="09123456789"
              className={inputClass}
            />
          )}
        </Field>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="گروه مشتری" hint="خالی یعنی گروه عمومی">
            {(props) => (
              <select
                {...props}
                value={groupId}
                onChange={(event) => setGroupId(event.target.value)}
                className={inputClass}
              >
                <option value="">گروه پیش‌فرض</option>
                {(groups.data ?? []).map((group) => (
                  <option key={group.id} value={group.id}>
                    {group.name}
                  </option>
                ))}
              </select>
            )}
          </Field>

          <Field label="کد ملی (اختیاری)" hint="روی فاکتور می‌آید">
            {(props) => (
              <input
                {...props}
                value={nationalId}
                onChange={(event) => setNationalId(event.target.value)}
                inputMode="numeric"
                dir="ltr"
                maxLength={10}
                className={inputClass}
              />
            )}
          </Field>
        </div>

        <Field label="یادداشت (اختیاری)">
          {(props) => (
            <textarea
              {...props}
              value={note}
              onChange={(event) => setNote(event.target.value)}
              rows={2}
              maxLength={1000}
              className={inputClass}
            />
          )}
        </Field>
      </div>
    </Modal>
  );
}
