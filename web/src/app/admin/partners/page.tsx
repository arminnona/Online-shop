"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import {
  useDeleteOwner,
  useOwners,
  useSaveOwner,
  type Owner,
  type OwnerType,
} from "@/lib/api/inventory";
import { useAuth } from "@/lib/auth";
import { formatBasisPoints } from "@/lib/format";

/**
 * شرکا (مالک‌های کالا).
 *
 * فرم **دو فیلد اجباری** دارد: نام و نوع. درصد بسته به نوع یکی است، و
 * آن یکی دیگر پرسیده نمی‌شود چون برای آن نوع معنا ندارد.
 *
 * تسویه و مانده طلب فاز ۲ است و اینجا نیست.
 *
 * @see docs/SPEC.md بخش ۹
 */
export default function PartnersPage() {
  const { can } = useAuth();
  const canEdit = can("partners.edit");

  const owners = useOwners();
  const remove = useDeleteOwner();

  const [editing, setEditing] = useState<Owner | null | undefined>(undefined);

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-brand text-2xl font-bold">شرکا</h1>
          <p className="text-ink-muted mt-1 text-sm">
            هر کالایی که وارد انبار می‌شود مالکی دارد. شریک اصلی درصد سهم دارد و شریک عادی
            کارمزد می‌دهد.
          </p>
        </div>

        {canEdit && <Button onClick={() => setEditing(null)}>شریک تازه</Button>}
      </header>

      {owners.isError && <Alert tone="error">{errorMessage(owners.error)}</Alert>}
      {remove.isError && <Alert tone="error">{errorMessage(remove.error)}</Alert>}

      {/*
        جمع درصد سهم شرکای اصلی باید ۱۰۰٪ باشد. ذخیره متوقف نمی‌شود —
        برای اضافه کردن شریک دوم باید یک لحظه از ۱۰۰ رد شود — ولی تا
        متعادل نشده، تقسیم سود درست نخواهد بود.
      */}
      {owners.data !== undefined && !owners.data.coreShareBalanced && (
        <Alert tone="warning" title="جمع درصد سهم شرکای اصلی ۱۰۰٪ نیست">
          الان {formatBasisPoints(owners.data.coreShareTotalBp)} است. تا متعادل نشود،
          تقسیم سود بین شرکای اصلی درست حساب نمی‌شود.
        </Alert>
      )}

      {owners.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">نام</th>
                <th className="px-4 py-3 text-start font-medium">نوع</th>
                <th className="px-4 py-3 text-start font-medium">درصد</th>
                <th className="px-4 py-3 text-start font-medium">وضعیت</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {(owners.data?.owners ?? []).map((owner) => (
                <tr key={owner.id}>
                  <td className="px-4 py-3 font-medium">{owner.name}</td>

                  <td className="px-4 py-3">
                    <Badge tone={owner.type === "core" ? "brand" : "neutral"}>
                      {owner.type_label}
                    </Badge>
                  </td>

                  <td className="px-4 py-3" data-numeric>
                    {owner.type === "core"
                      ? `سهم ${formatBasisPoints(owner.core_share_bp)}`
                      : `کارمزد ${formatBasisPoints(owner.commission_rate_bp)}`}
                  </td>

                  <td className="px-4 py-3">
                    {owner.is_active ? (
                      <span className="text-ink-muted text-xs">فعال</span>
                    ) : (
                      <Badge tone="danger">غیرفعال</Badge>
                    )}
                  </td>

                  <td className="px-4 py-3">
                    <span className="flex justify-end gap-1">
                      {canEdit && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setEditing(owner)}
                        >
                          ویرایش
                        </Button>
                      )}

                      {canEdit && owner.is_active && (
                        <Button
                          variant="ghost"
                          size="sm"
                          loading={remove.isPending}
                          onClick={() => remove.mutate(owner.id)}
                        >
                          غیرفعال
                        </Button>
                      )}
                    </span>
                  </td>
                </tr>
              ))}

              {(owners.data?.owners ?? []).length === 0 && (
                <tr>
                  <td colSpan={5} className="text-ink-muted px-4 py-8 text-center">
                    هنوز شریکی ثبت نشده است.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      {editing !== undefined && (
        <OwnerForm owner={editing} onClose={() => setEditing(undefined)} />
      )}
    </div>
  );
}

function OwnerForm({ owner, onClose }: { owner: Owner | null; onClose: () => void }) {
  const save = useSaveOwner();

  const [name, setName] = useState(owner?.name ?? "");
  const [type, setType] = useState<OwnerType>(owner?.type ?? "regular");

  // درصد در فرم به **درصد** است؛ تبدیل به صدم درصد سمت API انجام می‌شود.
  const [percent, setPercent] = useState(
    owner === null
      ? ""
      : String(
          (owner.type === "core" ? owner.core_share_bp : owner.commission_rate_bp) / 100,
        ),
  );

  const isCore = type === "core";

  return (
    <Modal
      open
      title={owner === null ? "شریک تازه" : `ویرایش «${owner.name}»`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>

          <Button
            loading={save.isPending}
            onClick={() =>
              save.mutate(
                {
                  id: owner?.id ?? null,
                  input: {
                    name,
                    type,
                    core_share_percent: isCore && percent !== "" ? Number(percent) : null,
                    commission_rate_percent:
                      !isCore && percent !== "" ? Number(percent) : null,
                  },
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
      <div className="space-y-4">
        {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}

        <Field label="نام شریک" required error={fieldError(save.error, "name")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={name}
              onChange={(event) => setName(event.target.value)}
            />
          )}
        </Field>

        <Field
          label="نوع"
          required
          error={fieldError(save.error, "type")}
          hint={
            isCore
              ? "شریک اصلی کارمزد نمی‌دهد، درصد سهم دارد، و هزینه اعتبار مشتری از سودش کم می‌شود."
              : "شریک عادی درصدی از سودش را کارمزد می‌دهد."
          }
        >
          {(props) => (
            <select
              {...props}
              className={inputClass}
              value={type}
              onChange={(event) => setType(event.target.value as OwnerType)}
            >
              <option value="regular">شریک عادی</option>
              <option value="core">شریک اصلی</option>
            </select>
          )}
        </Field>

        {/* فقط یکی از دو درصد پرسیده می‌شود — آن یکی برای این نوع معنا ندارد. */}
        <Field
          label={isCore ? "درصد سهم" : "درصد کارمزد"}
          hint={
            isCore
              ? "جمع درصد سهم همه شرکای اصلی باید ۱۰۰ شود."
              : "درصدی از سود این شریک که به‌عنوان کارمزد کسر می‌شود."
          }
          error={fieldError(
            save.error,
            isCore ? "core_share_percent" : "commission_rate_percent",
          )}
        >
          {(props) => (
            <div className="relative">
              <input
                {...props}
                className={inputClass + " pe-10"}
                inputMode="decimal"
                value={percent}
                onChange={(event) => setPercent(event.target.value)}
              />
              <span className="text-ink-muted absolute inset-y-0 end-3 flex items-center text-sm">
                ٪
              </span>
            </div>
          )}
        </Field>
      </div>
    </Modal>
  );
}
