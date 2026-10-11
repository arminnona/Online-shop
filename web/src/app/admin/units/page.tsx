"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useDeleteUnit, useSaveUnit, useUnits, type Unit } from "@/lib/api/catalog";
import { useAuth } from "@/lib/auth";
import { formatNumber } from "@/lib/format";
import { parseNumberInput } from "@/lib/number-input";

/**
 * واحدهای فروش.
 *
 * ضریب تبدیل اینجا نیست: «جعبه» برای هر محصول تعداد متفاوتی است و در
 * فرم همان محصول تعیین می‌شود.
 *
 * @see docs/SPEC.md بخش ۴
 */
export default function UnitsPage() {
  const { can } = useAuth();
  const canEdit = can("catalog.edit");

  const units = useUnits();
  const remove = useDeleteUnit();
  const [removeTarget, setRemoveTarget] = useState<Unit | null>(null);

  const [editing, setEditing] = useState<Unit | null | undefined>(undefined);

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-brand text-2xl font-bold">واحدهای فروش</h1>
          <p className="text-ink-muted mt-1 text-sm">
            ضریب تبدیل هر واحد در فرم محصول تعیین می‌شود، چون برای هر محصول متفاوت است.
          </p>
        </div>

        {canEdit && <Button onClick={() => setEditing(null)}>واحد تازه</Button>}
      </header>

      {units.isError && <Alert tone="error">{errorMessage(units.error)}</Alert>}

      {units.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-hidden rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">نام</th>
                <th className="px-4 py-3 text-start font-medium">نماد</th>
                <th className="px-4 py-3 text-start font-medium">ترتیب</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {(units.data ?? []).map((row) => (
                <tr key={row.id}>
                  <td className="px-4 py-3 font-medium">{row.name}</td>
                  <td className="text-ink-muted px-4 py-3">{row.symbol ?? "—"}</td>
                  <td className="px-4 py-3" data-numeric>
                    {formatNumber(row.sort)}
                  </td>
                  <td className="px-4 py-3">
                    <span className="flex justify-end gap-1">
                      {canEdit && (
                        <Button variant="ghost" size="sm" onClick={() => setEditing(row)}>
                          ویرایش
                        </Button>
                      )}
                      {can("catalog.delete") && (
                        <Button
                          variant="ghost"
                          size="sm"
                          loading={remove.isPending && remove.variables === row.id}
                          onClick={() => setRemoveTarget(row)}
                        >
                          حذف
                        </Button>
                      )}
                    </span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {editing !== undefined && (
        <UnitForm unit={editing} onClose={() => setEditing(undefined)} />
      )}

      <ConfirmDialog
        open={removeTarget !== null}
        title="حذف واحد"
        description={`واحد «${removeTarget?.name ?? ""}» حذف شود؟`}
        confirmLabel="حذف"
        loading={remove.isPending}
        error={remove.error ?? undefined}
        onClose={() => setRemoveTarget(null)}
        onConfirm={() => {
          if (removeTarget === null) return;
          remove.mutate(removeTarget.id, { onSuccess: () => setRemoveTarget(null) });
        }}
      />
    </div>
  );
}

function UnitForm({ unit, onClose }: { unit: Unit | null; onClose: () => void }) {
  const save = useSaveUnit(unit?.id ?? null);

  const [name, setName] = useState(unit?.name ?? "");
  const [symbol, setSymbol] = useState(unit?.symbol ?? "");
  const [sort, setSort] = useState(String(unit?.sort ?? 0));
  const sortValue = sort.trim() === "" ? 0 : parseNumberInput(sort);
  const sortInvalid = sortValue === null || sortValue < 0;

  return (
    <Modal
      open
      title={unit === null ? "واحد تازه" : `ویرایش «${unit.name}»`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>
          <Button
            loading={save.isPending}
            disabled={name.trim() === "" || sortInvalid}
            onClick={() =>
              save.mutate(
                {
                  name: name.trim(),
                  symbol: symbol.trim() === "" ? null : symbol.trim(),
                  sort: sortValue ?? 0,
                },
                { onSuccess: onClose },
              )
            }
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
        <Field label="نام واحد" required error={fieldError(save.error, "name")}>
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
          label="نماد کوتاه"
          hint="در جدول و فاکتور استفاده می‌شود."
          error={fieldError(save.error, "symbol")}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={symbol}
              onChange={(event) => setSymbol(event.target.value)}
            />
          )}
        </Field>

        <Field
          label="ترتیب نمایش"
          error={
            sortInvalid
              ? "ترتیب باید عددی صفر یا بیشتر باشد."
              : fieldError(save.error, "sort")
          }
        >
          {(props) => (
            <input
              {...props}
              type="number"
              min={0}
              dir="ltr"
              className={inputClass}
              value={sort}
              onChange={(event) => setSort(event.target.value)}
            />
          )}
        </Field>
      </div>
    </Modal>
  );
}
