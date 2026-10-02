"use client";

import { useState, type ReactNode } from "react";

import { VisibleGroups } from "@/components/admin/visible-groups";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import {
  useBulkEditProducts,
  useCategories,
  useProductFormOptions,
  type BulkChanges,
} from "@/lib/api/catalog";
import { errorMessage } from "@/lib/api/errors";
import { formatNumber } from "@/lib/format";

/**
 * ویرایش گروهی محصول‌های انتخاب‌شده.
 *
 * **هر فیلد پیش‌فرضش «تغییر نده» است.** این فرم با هر فرم دیگری تفاوت
 * بنیادی دارد: فرم معمولی حالت فعلی یک چیز را نشان می‌دهد، ولی اینجا
 * سی محصول با سی مقدار مختلف انتخاب شده‌اند و «حالت فعلی» وجود ندارد.
 * پس هیچ فیلدی مقدار اولیه ندارد و فقط چیزی فرستاده می‌شود که ادمین
 * صریحاً عوضش کرده باشد.
 *
 * قیمت اینجا نیست. تاریخچه و جشنواره و قیمت پله‌ای به آن وصل‌اند و
 * جایش صفحه «قیمت‌ها و سقف‌ها» است؛ عوض کردن گروهی قیمت از یک جدول،
 * آن زنجیره را دور می‌زند.
 *
 * @see docs/SPEC.md بخش ۴ — docs/DECISIONS.md تصمیم ۶۲
 */

/** «—» یعنی این ستون فرستاده نمی‌شود. */
const KEEP = "";

export function BulkEditForm({
  ids,
  onClose,
  onDone,
}: {
  ids: number[];
  onClose: () => void;
  onDone: () => void;
}) {
  const categories = useCategories();
  const options = useProductFormOptions();
  const bulk = useBulkEditProducts();

  const [status, setStatus] = useState(KEEP);
  const [categoryId, setCategoryId] = useState(KEEP);
  const [taxExempt, setTaxExempt] = useState(KEEP);
  const [behavior, setBehavior] = useState(KEEP);
  const [threshold, setThreshold] = useState(KEEP);
  const [strategy, setStrategy] = useState(KEEP);

  // گروه‌های مجاز با چک‌باکس روشن می‌شود، چون «فهرست خالی» خودش یک
  // انتخاب معنادار است (همه گروه‌ها) و با «تغییر نده» اشتباه می‌شد.
  const [changeGroups, setChangeGroups] = useState(false);
  const [groupIds, setGroupIds] = useState<number[]>([]);

  const changes: BulkChanges = {};

  if (status !== KEEP) changes.status = status as BulkChanges["status"];
  if (categoryId !== KEEP) changes.category_id = Number(categoryId);
  if (taxExempt !== KEEP) changes.is_tax_exempt = taxExempt === "yes";
  if (behavior !== KEEP)
    changes.out_of_stock_behavior = behavior as BulkChanges["out_of_stock_behavior"];
  if (threshold !== KEEP) changes.low_stock_threshold = Number(threshold);
  if (strategy !== KEEP) changes.allocation_strategy = strategy;
  if (changeGroups) changes.visible_group_ids = groupIds;

  const count = Object.keys(changes).length;
  const result = bulk.data;

  return (
    <Modal
      open
      title={`ویرایش گروهی ${formatNumber(ids.length)} محصول`}
      onClose={onClose}
      footer={
        <>
          <Button variant="ghost" onClick={onClose}>
            {result === undefined ? "بستن" : "تمام"}
          </Button>

          {result === undefined && (
            <Button
              loading={bulk.isPending}
              disabled={count === 0}
              onClick={() => {
                bulk.mutate(
                  { ids, changes },
                  {
                    onSuccess: (data) => {
                      // رد‌شده‌ها باید دیده شوند، پس پنجره بسته نمی‌شود.
                      if (data.skipped.length === 0) onDone();
                    },
                  },
                );
              }}
            >
              اعمال روی {formatNumber(ids.length)} محصول
            </Button>
          )}
        </>
      }
    >
      {result !== undefined ? (
        <Outcome result={result} />
      ) : (
        <div className="space-y-5">
          {bulk.isError && <Alert tone="error">{errorMessage(bulk.error)}</Alert>}

          <Alert tone="info">
            هر فیلدی که روی «تغییر نده» بماند، دست‌نخورده می‌ماند.
          </Alert>

          <div className="grid gap-4 sm:grid-cols-2">
            <Picker label="وضعیت" value={status} onChange={setStatus}>
              {(options.data?.statuses ?? []).map((one) => (
                <option key={one.value} value={one.value}>
                  {one.label}
                </option>
              ))}
            </Picker>

            <Picker label="دسته" value={categoryId} onChange={setCategoryId}>
              {(categories.data ?? []).map((category) => (
                <option key={category.id} value={category.id}>
                  {category.name}
                </option>
              ))}
            </Picker>

            <Picker label="مالیات" value={taxExempt} onChange={setTaxExempt}>
              <option value="no">مشمول مالیات</option>
              <option value="yes">معاف از مالیات</option>
            </Picker>

            <Picker label="رفتار در ناموجودی" value={behavior} onChange={setBehavior}>
              {(options.data?.out_of_stock_behaviors ?? []).map((one) => (
                <option key={one.value} value={one.value}>
                  {one.label}
                </option>
              ))}
            </Picker>

            <Picker label="روش کسر موجودی" value={strategy} onChange={setStrategy}>
              {(options.data?.allocation_strategies ?? []).map((one) => (
                <option key={one.value} value={one.value}>
                  {one.label}
                </option>
              ))}
            </Picker>

            <Field label="آستانه هشدار کمبود" hint="خالی یعنی تغییر نده.">
              {(props) => (
                <input
                  {...props}
                  type="number"
                  min={0}
                  dir="ltr"
                  className={inputClass}
                  value={threshold}
                  onChange={(event) => setThreshold(event.target.value)}
                />
              )}
            </Field>
          </div>

          <section className="border-line space-y-3 rounded-xl border p-3">
            <label className="flex cursor-pointer items-center gap-2 text-sm">
              <input
                type="checkbox"
                className="size-4 accent-current"
                checked={changeGroups}
                onChange={(event) => setChangeGroups(event.target.checked)}
              />
              گروه‌های مجاز برای دیدن را هم عوض کن
            </label>

            {changeGroups && (
              <>
                <VisibleGroups
                  groups={options.data?.customer_groups ?? []}
                  selected={groupIds}
                  onChange={setGroupIds}
                />

                <Alert tone="warning">
                  انتخاب تازه <strong>جای</strong> گروه‌های فعلی هر محصول را می‌گیرد، به
                  آن‌ها اضافه نمی‌شود.
                </Alert>
              </>
            )}
          </section>
        </div>
      )}
    </Modal>
  );
}

function Outcome({
  result,
}: {
  result: { changed: number[]; skipped: { name: string; reason: string }[] };
}) {
  return (
    <div className="space-y-4">
      <Alert tone="success">{formatNumber(result.changed.length)} محصول تغییر کرد.</Alert>

      {result.skipped.length > 0 && (
        <section className="space-y-2">
          <h3 className="text-sm font-medium">
            {formatNumber(result.skipped.length)} محصول تغییر نکرد
          </h3>

          <p className="text-ink-soft text-xs">
            تغییر این‌ها ناقصشان می‌کرد، پس دست‌نخورده ماندند.
          </p>

          <ul className="divide-line divide-y text-sm">
            {result.skipped.map((row) => (
              <li key={row.name} className="flex flex-wrap gap-x-2 py-2">
                <span className="font-medium">{row.name}</span>
                <span className="text-ink-muted">{row.reason}</span>
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}

function Picker({
  label,
  value,
  onChange,
  children,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  children: ReactNode;
}) {
  return (
    <Field label={label}>
      {(props) => (
        <select
          {...props}
          className={inputClass}
          value={value}
          onChange={(event) => onChange(event.target.value)}
        >
          <option value={KEEP}>— تغییر نده —</option>
          {children}
        </select>
      )}
    </Field>
  );
}
