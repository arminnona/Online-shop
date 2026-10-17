"use client";

import { useState } from "react";

import { ProductPicker } from "@/components/admin/product-picker";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { MoneyInput } from "@/components/ui/money-input";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useCreateReceipt, useReceiptOptions } from "@/lib/api/inventory";
import { toEnglishDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * رسید ورود — **یک صفحه، چهار ورودی در هر ردیف**.
 *
 * کالا، تعداد، مالک، قیمت خرید. تاریخ پرسیده نمی‌شود («همین حالا») و
 * سری ساخت و تاریخ انقضا پشت دکمه «بیشتر» هر ردیف‌اند، چون برای بیشتر
 * کالاها خالی می‌مانند ولی اگر همیشه دیده شوند، در هر ردیف دو تصمیم
 * اضافه می‌سازند.
 *
 * ردیف‌ها با دکمه + اضافه می‌شوند و ردیف قبلی **مالکش را به ردیف تازه
 * می‌دهد**: یک رسید معمولاً از یک شریک است و تکرار همان انتخاب در ده
 * ردیف، کار بی‌دلیل است.
 *
 * @see docs/SPEC.md بخش ۹ — docs/DECISIONS.md تصمیم ۶۲
 */

interface Line {
  productId: number | null;
  productName: string | null;
  ownerId: number | null;
  qty: string;
  unitCostRial: number | null;
  batchNo: string;
  expiresAt: string;
  /** بخش «بیشتر» این ردیف باز است. */
  expanded: boolean;
}

function emptyLine(ownerId: number | null = null): Line {
  return {
    productId: null,
    productName: null,
    ownerId,
    qty: "",
    unitCostRial: null,
    batchNo: "",
    expiresAt: "",
    expanded: false,
  };
}

export function ReceiptForm({ onDone }: { onDone: () => void }) {
  const options = useReceiptOptions();
  const create = useCreateReceipt();

  const [lines, setLines] = useState<Line[]>([emptyLine()]);
  const [note, setNote] = useState("");

  const owners = options.data?.owners ?? [];

  // تنها یک شریک یعنی انتخابی وجود ندارد: خودش پیش‌فرض است.
  const soleOwnerId = owners.length === 1 ? owners[0].id : null;

  const update = (index: number, patch: Partial<Line>) =>
    setLines((rows) => rows.map((row, i) => (i === index ? { ...row, ...patch } : row)));

  const totalRial = lines.reduce((sum, line) => {
    const qty = Number(toEnglishDigits(line.qty).replace(/[^0-9]/g, ""));

    return sum + (Number.isFinite(qty) ? qty : 0) * (line.unitCostRial ?? 0);
  }, 0);

  const submit = () => {
    create.mutate(
      {
        note: note.trim() === "" ? null : note.trim(),
        lines: lines.map((line) => ({
          // اعتبارسنجی واقعی سمت API است؛ اینجا فقط شکل داده را می‌سازیم
          // و خطای هر ردیف از پاسخ خوانده می‌شود.
          product_id: line.productId ?? 0,
          owner_id: line.ownerId ?? soleOwnerId ?? 0,
          qty: line.qty,
          unit_cost_rial: line.unitCostRial ?? 0,
          batch_no: line.batchNo.trim() === "" ? null : line.batchNo.trim(),
          expires_at: line.expiresAt === "" ? null : line.expiresAt,
        })),
      },
      { onSuccess: () => onDone() },
    );
  };

  return (
    <div className="space-y-5">
      {create.isError && <Alert tone="error">{errorMessage(create.error)}</Alert>}

      {owners.length === 0 && !options.isLoading && (
        <Alert tone="warning" title="اول یک شریک بسازید">
          هر کالایی که وارد انبار می‌شود مالکی دارد. بدون شریک، رسید ثبت نمی‌شود.
        </Alert>
      )}

      <ul className="space-y-3">
        {lines.map((line, index) => (
          <li key={index} className="plain-surface space-y-3 rounded-2xl p-4">
            <div className="grid gap-3 lg:grid-cols-[minmax(0,2fr)_7rem_minmax(0,1fr)_minmax(0,1.2fr)_auto]">
              <Field
                label="کالا"
                required
                error={fieldError(create.error, `lines.${index}.product_id`)}
              >
                {() => (
                  <ProductPicker
                    productId={line.productId}
                    productName={line.productName}
                    error={fieldError(create.error, `lines.${index}.product_id`)}
                    onPick={(product) =>
                      update(index, { productId: product.id, productName: product.name })
                    }
                  />
                )}
              </Field>

              <Field
                label="تعداد"
                required
                error={fieldError(create.error, `lines.${index}.qty`)}
              >
                {(props) => (
                  <input
                    {...props}
                    className={inputClass}
                    inputMode="numeric"
                    value={line.qty}
                    onChange={(event) => update(index, { qty: event.target.value })}
                  />
                )}
              </Field>

              {/* تک‌شریکی انتخاب ندارد؛ ستون مالک حذف می‌شود. */}
              {soleOwnerId === null ? (
                <Field
                  label="مالک"
                  required
                  error={fieldError(create.error, `lines.${index}.owner_id`)}
                >
                  {(props) => (
                    <select
                      {...props}
                      className={inputClass}
                      value={line.ownerId ?? ""}
                      onChange={(event) =>
                        update(index, {
                          ownerId:
                            event.target.value === "" ? null : Number(event.target.value),
                        })
                      }
                    >
                      <option value="">انتخاب کنید</option>
                      {owners.map((owner) => (
                        <option key={owner.id} value={owner.id}>
                          {owner.name}
                        </option>
                      ))}
                    </select>
                  )}
                </Field>
              ) : (
                <div className="flex items-end">
                  <p className="text-ink-muted pb-2 text-xs">مالک: {owners[0].name}</p>
                </div>
              )}

              <Field
                label="قیمت خرید هر واحد"
                required
                error={fieldError(create.error, `lines.${index}.unit_cost_rial`)}
              >
                {(props) => (
                  <MoneyInput
                    {...props}
                    valueRial={line.unitCostRial}
                    onChangeRial={(rial) => update(index, { unitCostRial: rial })}
                  />
                )}
              </Field>

              <div className="flex items-end gap-1">
                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => update(index, { expanded: !line.expanded })}
                >
                  {line.expanded ? "کمتر" : "بیشتر"}
                </Button>

                {lines.length > 1 && (
                  <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => setLines((rows) => rows.filter((_, i) => i !== index))}
                  >
                    حذف
                  </Button>
                )}
              </div>
            </div>

            {line.expanded && (
              <div className="grid gap-3 sm:grid-cols-2">
                <Field label="سری ساخت" hint="اختیاری">
                  {(props) => (
                    <input
                      {...props}
                      className={inputClass}
                      value={line.batchNo}
                      onChange={(event) => update(index, { batchNo: event.target.value })}
                    />
                  )}
                </Field>

                <Field label="تاریخ انقضا" hint="اختیاری">
                  {(props) => (
                    <input
                      {...props}
                      type="date"
                      className={inputClass}
                      value={line.expiresAt}
                      onChange={(event) =>
                        update(index, { expiresAt: event.target.value })
                      }
                    />
                  )}
                </Field>
              </div>
            )}
          </li>
        ))}
      </ul>

      <Button
        variant="secondary"
        onClick={() =>
          setLines((rows) => [
            ...rows,
            // مالک ردیف قبلی تکرار می‌شود: یک رسید معمولاً از یک شریک است.
            emptyLine(rows.at(-1)?.ownerId ?? null),
          ])
        }
      >
        + ردیف تازه
      </Button>

      <Field label="یادداشت رسید" hint="اختیاری — مثلاً شماره فاکتور فروشنده">
        {(props) => (
          <input
            {...props}
            className={inputClass}
            value={note}
            onChange={(event) => setNote(event.target.value)}
          />
        )}
      </Field>

      <div className="border-line flex flex-wrap items-center gap-3 border-t pt-4">
        <p className="min-w-0 flex-1 text-sm">
          ارزش رسید:{" "}
          <strong data-numeric>
            <Money rial={totalRial} />
          </strong>
        </p>

        <Button variant="secondary" onClick={onDone}>
          انصراف
        </Button>

        <Button
          loading={create.isPending}
          disabled={owners.length === 0}
          onClick={submit}
        >
          ثبت رسید
        </Button>
      </div>
    </div>
  );
}
