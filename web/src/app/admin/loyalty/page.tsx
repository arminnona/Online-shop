"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { MoneyInput } from "@/components/ui/money-input";
import { RequirePermission } from "@/components/ui/require-permission";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import {
  useDeleteLoyaltyLevel,
  useLoyaltyLevels,
  useSaveLoyaltyLevel,
  type LoyaltyLevel,
} from "@/lib/api/loyalty";
import { useAuth } from "@/lib/auth";
import { formatNumber } from "@/lib/format";
import { parseNumberInput } from "@/lib/number-input";

import { Money } from "@/components/ui/money";
/**
 * سطح‌های مشتری.
 *
 * سطح از امتیاز مشتری مشتق می‌شود و سقف چک روی سطح است. سطح تازه یا
 * ویرایش‌شده مشتری‌های فعلی را جابه‌جا نمی‌کند؛ سطح هر مشتری با ردیف
 * بعدی امتیازش دوباره حساب می‌شود.
 *
 * @see docs/LOYALTY_PLAN.md
 */
export default function LoyaltyLevelsPage() {
  return (
    <RequirePermission permission="loyalty.view">
      <LevelsView />
    </RequirePermission>
  );
}

function LevelsView() {
  const { can } = useAuth();
  const canManage = can("loyalty.manage");

  const levels = useLoyaltyLevels();
  const remove = useDeleteLoyaltyLevel();
  const [editing, setEditing] = useState<LoyaltyLevel | null | undefined>(undefined);
  const [deleting, setDeleting] = useState<LoyaltyLevel | null>(null);

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-brand text-2xl font-bold">سطح‌های مشتری</h1>
          <p className="text-ink-muted mt-1 text-sm">
            مشتری با امتیاز بیشتر به سطح بالاتر می‌رود و هر سطح یک سقف چک دارد. سطح تازه
            یا ویرایش‌شده مشتری‌های فعلی را فوراً جابه‌جا نمی‌کند؛ سطح هر مشتری با ثبت
            امتیاز بعدی‌اش دوباره حساب می‌شود.
          </p>
        </div>

        {canManage && <Button onClick={() => setEditing(null)}>سطح تازه</Button>}
      </header>

      {levels.isError && <Alert tone="error">{errorMessage(levels.error)}</Alert>}

      {levels.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">نام</th>
                <th className="px-4 py-3 text-start font-medium">حداقل امتیاز</th>
                <th className="px-4 py-3 text-start font-medium">سقف چک</th>
                <th className="px-4 py-3 text-start font-medium">مشتری‌ها</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {(levels.data ?? []).map((level) => (
                <tr key={level.id}>
                  <td className="px-4 py-3 font-medium">
                    {level.name}
                    {level.is_base && (
                      <Badge tone="brand" className="ms-2">
                        پایه
                      </Badge>
                    )}
                  </td>
                  <td className="px-4 py-3" data-numeric>
                    {formatNumber(level.min_points)}
                  </td>
                  <td className="px-4 py-3" data-numeric>
                    {level.cheque_limit_rial === 0 ? (
                      <span className="text-ink-muted text-xs">بدون چک</span>
                    ) : (
                      <Money rial={level.cheque_limit_rial} />
                    )}
                  </td>
                  <td className="px-4 py-3" data-numeric>
                    {formatNumber(level.customers_count ?? 0)}
                  </td>
                  <td className="px-4 py-3">
                    <span className="flex justify-end gap-1">
                      {canManage && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setEditing(level)}
                        >
                          ویرایش
                        </Button>
                      )}
                      {canManage && !level.is_base && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => {
                            remove.reset();
                            setDeleting(level);
                          }}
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
        <LevelForm level={editing} onClose={() => setEditing(undefined)} />
      )}

      <ConfirmDialog
        open={deleting !== null}
        title={`حذف سطح «${deleting?.name ?? ""}»`}
        description="سطحی که مشتری دارد حذف نمی‌شود. این کار برگشت‌پذیر نیست."
        confirmLabel="حذف سطح"
        loading={remove.isPending}
        error={remove.error ?? undefined}
        onClose={() => setDeleting(null)}
        onConfirm={() => {
          if (deleting === null) return;
          remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) });
        }}
      />
    </div>
  );
}

function LevelForm({
  level,
  onClose,
}: {
  level: LoyaltyLevel | null;
  onClose: () => void;
}) {
  const save = useSaveLoyaltyLevel();
  const isBase = level?.is_base === true;

  const [name, setName] = useState(level?.name ?? "");
  const [minPoints, setMinPoints] = useState(String(level?.min_points ?? ""));
  const [limitRial, setLimitRial] = useState<number | null>(
    level?.cheque_limit_rial ?? 0,
  );
  const [tried, setTried] = useState(false);

  const minValue = isBase ? 0 : parseNumberInput(minPoints);
  const minError =
    tried &&
    (minValue === null || minValue < 0 || (!isBase && level === null && minValue < 1))
      ? "حداقل امتیاز را عددی صحیح (برای سطح تازه بیشتر از صفر) وارد کنید."
      : fieldError(save.error, "min_points");
  const nameError = tried && name.trim() === "" ? "نام سطح را وارد کنید." : undefined;

  return (
    <Modal
      open
      title={level === null ? "سطح تازه" : `ویرایش «${level.name}»`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>
          <Button
            loading={save.isPending}
            onClick={() => {
              setTried(true);
              if (
                name.trim() === "" ||
                minValue === null ||
                minValue < 0 ||
                (level === null && minValue < 1)
              ) {
                return;
              }

              save.mutate(
                {
                  id: level?.id ?? null,
                  input: {
                    name: name.trim(),
                    min_points: minValue,
                    cheque_limit_rial: limitRial ?? 0,
                    sort: level?.sort ?? 0,
                  },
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
      <div className="space-y-4">
        {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}

        <Field
          label="نام سطح"
          required
          error={nameError ?? fieldError(save.error, "name")}
        >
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
          label="حداقل امتیاز"
          required
          hint={
            isBase
              ? "حداقل امتیاز سطح پایه همیشه صفر است."
              : "مشتری با رسیدن به این امتیاز وارد این سطح می‌شود."
          }
          error={minError}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              inputMode="numeric"
              disabled={isBase}
              value={isBase ? "0" : minPoints}
              onChange={(event) => setMinPoints(event.target.value)}
            />
          )}
        </Field>

        <Field
          label="سقف چک"
          hint="حداکثر مبلغ چک پاس‌نشده‌ای که مشتری این سطح هم‌زمان می‌تواند داشته باشد. صفر یعنی بدون چک."
          error={fieldError(save.error, "cheque_limit_rial")}
        >
          {(props) => (
            <MoneyInput {...props} valueRial={limitRial} onChangeRial={setLimitRial} />
          )}
        </Field>
      </div>
    </Modal>
  );
}
