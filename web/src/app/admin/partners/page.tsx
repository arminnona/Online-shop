"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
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
import {
  useOwnerBalances,
  useOwnerSettlements,
  useRecordSettlement,
} from "@/lib/api/ledger";
import { useAuth } from "@/lib/auth";
import { formatBasisPoints } from "@/lib/format";
import { parseNumberInput } from "@/lib/number-input";

import { Money } from "@/components/ui/money";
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
  const canSettle = can("settlements.manage");

  const owners = useOwners();
  const balances = useOwnerBalances();
  const remove = useDeleteOwner();
  const [removeTarget, setRemoveTarget] = useState<Owner | null>(null);

  const [editing, setEditing] = useState<Owner | null | undefined>(undefined);
  const [settlingOwner, setSettlingOwner] = useState<Owner | null>(null);

  const balanceOf = (ownerId: number) =>
    balances.data?.find((row) => row.owner_id === ownerId)?.balance_rial ?? null;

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
                <th className="px-4 py-3 text-start font-medium">مانده طلب</th>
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

                  <td className="px-4 py-3" data-numeric>
                    {balanceOf(owner.id) !== null ? (
                      <Money rial={balanceOf(owner.id) ?? 0} />
                    ) : (
                      "—"
                    )}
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
                      {canSettle && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setSettlingOwner(owner)}
                        >
                          تسویه
                        </Button>
                      )}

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
                          loading={remove.isPending && remove.variables === owner.id}
                          onClick={() => setRemoveTarget(owner)}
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
                  <td colSpan={6} className="text-ink-muted px-4 py-8 text-center">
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

      {settlingOwner !== null && (
        <SettlementModal owner={settlingOwner} onClose={() => setSettlingOwner(null)} />
      )}

      <ConfirmDialog
        open={removeTarget !== null}
        title="غیرفعال کردن شریک"
        description={`«${removeTarget?.name ?? ""}» غیرفعال شود؟`}
        confirmLabel="غیرفعال شود"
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

/**
 * تاریخچه تسویه یک شریک و ثبت تسویه تازه.
 *
 * مبلغ همیشه مثبت است و از مانده طلب شریک بیشتر نمی‌شود — مانده طلب
 * همیشه از جمع سود کسب‌شده منهای جمع همین تسویه‌ها حساب می‌شود.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
function SettlementModal({ owner, onClose }: { owner: Owner; onClose: () => void }) {
  const detail = useOwnerSettlements(owner.id);
  const record = useRecordSettlement();

  const [amount, setAmount] = useState("");
  const [method, setMethod] = useState("");
  const [reference, setReference] = useState("");
  const [reason, setReason] = useState("");
  const [tried, setTried] = useState(false);

  const amountValue = parseNumberInput(amount);
  const amountError =
    tried && (amountValue === null || amountValue <= 0)
      ? "مبلغ را به عدد و بیشتر از صفر وارد کنید."
      : undefined;

  return (
    <Modal
      open
      title={`تسویه با «${owner.name}»`}
      onClose={onClose}
      footer={
        <Button variant="secondary" onClick={onClose}>
          بستن
        </Button>
      }
    >
      <div className="space-y-6">
        {detail.isLoading ? (
          <LoadingBlock />
        ) : (
          detail.data !== undefined && (
            <div className="grid grid-cols-2 gap-3 text-center text-sm sm:grid-cols-4">
              <div className="plain-surface rounded-xl p-3">
                <div className="text-ink-muted text-xs">سود کسب‌شده</div>
                <div className="mt-1 font-bold">
                  <Money rial={detail.data.balance.earned_rial} />
                </div>
              </div>
              <div className="plain-surface rounded-xl p-3">
                <div className="text-ink-muted text-xs">تسویه‌شده</div>
                <div className="mt-1 font-bold">
                  <Money rial={detail.data.balance.settled_rial} />
                </div>
              </div>
              <div className="plain-surface rounded-xl p-3">
                <div className="text-ink-muted text-xs">مانده طلب (قابل تسویه)</div>
                <div className="mt-1 font-bold">
                  <Money rial={detail.data.balance.balance_rial} />
                </div>
              </div>
              <div className="plain-surface rounded-xl p-3">
                <div className="text-ink-muted text-xs">در انتظار نقد شدن چک</div>
                <div className="mt-1 font-bold">
                  <Money rial={detail.data.balance.pending_rial} />
                </div>
              </div>
            </div>
          )
        )}

        <div className="space-y-3 border-t pt-4">
          {record.isError && <Alert tone="error">{errorMessage(record.error)}</Alert>}

          <div className="grid grid-cols-2 gap-3">
            <Field
              label="مبلغ (تومان)"
              required
              hint="حداکثر برابر مانده طلب شریک."
              error={amountError}
            >
              {(props) => (
                <input
                  {...props}
                  className={inputClass}
                  inputMode="decimal"
                  value={amount}
                  onChange={(event) => setAmount(event.target.value)}
                />
              )}
            </Field>

            <Field label="روش">
              {(props) => (
                <input
                  {...props}
                  className={inputClass}
                  value={method}
                  onChange={(event) => setMethod(event.target.value)}
                />
              )}
            </Field>
          </div>

          <Field label="شماره پیگیری">
            {(props) => (
              <input
                {...props}
                className={inputClass}
                value={reference}
                onChange={(event) => setReference(event.target.value)}
              />
            )}
          </Field>

          <Field label="دلیل / توضیح">
            {(props) => (
              <input
                {...props}
                className={inputClass}
                value={reason}
                onChange={(event) => setReason(event.target.value)}
              />
            )}
          </Field>

          <Button
            loading={record.isPending}
            onClick={() => {
              setTried(true);
              if (amountValue === null || amountValue <= 0) return;

              record.mutate(
                {
                  ownerId: owner.id,
                  amount_rial: Math.round(amountValue * 10),
                  method: method || undefined,
                  reference: reference || undefined,
                  reason: reason || undefined,
                },
                {
                  onSuccess: () => {
                    setAmount("");
                    setMethod("");
                    setReference("");
                    setReason("");
                    setTried(false);
                  },
                },
              );
            }}
          >
            ثبت تسویه
          </Button>
        </div>

        {detail.data !== undefined && detail.data.settlements.length > 0 && (
          <div className="divide-line border-line max-h-56 divide-y overflow-y-auto rounded-xl border text-sm">
            {detail.data.settlements.map((settlement) => (
              <div
                key={settlement.id}
                className="flex items-center justify-between px-3 py-2"
              >
                <span className="text-ink-muted text-xs">
                  {settlement.reason ?? settlement.method ?? "—"}
                </span>
                <span
                  className={settlement.amount_rial < 0 ? "text-red-600" : ""}
                  data-numeric
                >
                  <Money rial={settlement.amount_rial} />
                </span>
              </div>
            ))}
          </div>
        )}
      </div>
    </Modal>
  );
}

function OwnerForm({ owner, onClose }: { owner: Owner | null; onClose: () => void }) {
  const save = useSaveOwner();

  const [name, setName] = useState(owner?.name ?? "");
  const [type, setType] = useState<OwnerType>(owner?.type ?? "regular");
  const [mobile, setMobile] = useState(owner?.account_mobile ?? "");
  const [password, setPassword] = useState("");

  // درصد در فرم به **درصد** است؛ تبدیل به صدم درصد سمت API انجام می‌شود.
  const [percent, setPercent] = useState(
    owner === null
      ? ""
      : String(
          (owner.type === "core" ? owner.core_share_bp : owner.commission_rate_bp) / 100,
        ),
  );

  const isCore = type === "core";
  const [tried, setTried] = useState(false);

  // خالی یعنی «بدون درصد»؛ پر ولی نامعتبر یعنی خطا، نه صفر.
  const percentValue = percent.trim() === "" ? null : parseNumberInput(percent);
  const percentInvalid =
    percent.trim() !== "" &&
    (percentValue === null || percentValue < 0 || percentValue > 100);
  const percentError =
    tried && percentInvalid ? "درصد را عددی بین ۰ تا ۱۰۰ وارد کنید." : undefined;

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
            onClick={() => {
              setTried(true);
              if (percentInvalid) return;

              save.mutate(
                {
                  id: owner?.id ?? null,
                  input: {
                    name,
                    type,
                    core_share_percent: isCore ? percentValue : null,
                    commission_rate_percent: !isCore ? percentValue : null,
                    account_mobile: mobile.trim(),
                    account_password: password,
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
          error={
            percentError ??
            fieldError(
              save.error,
              isCore ? "core_share_percent" : "commission_rate_percent",
            )
          }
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

        <Field
          label="موبایل ورود به پنل شریک"
          hint="شریک با همین شماره و کد پیامکی (یا رمز زیر) وارد پنل خودش می‌شود و فقط موجودی، فروش و تسویه‌های خودش را می‌بیند. خالی یعنی پنل ندارد."
          error={fieldError(save.error, "account_mobile")}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              inputMode="tel"
              placeholder="09121234567"
              value={mobile}
              onChange={(event) => setMobile(event.target.value)}
            />
          )}
        </Field>

        <Field
          label="رمز ورود به پنل شریک"
          hint={
            owner?.account_has_password
              ? "این شریک رمز دارد. برای تغییرش رمز تازه بنویسید؛ خالی بماند، همان رمز قبلی می‌ماند."
              : "اختیاری، حداقل ۸ کاراکتر. شریک در صفحهٔ ورود، تب «رمز» با موبایل و این رمز وارد می‌شود."
          }
          error={fieldError(save.error, "account_password")}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              type="password"
              autoComplete="new-password"
              placeholder={owner?.account_has_password ? "••••••••" : ""}
              value={password}
              onChange={(event) => setPassword(event.target.value)}
            />
          )}
        </Field>
      </div>
    </Modal>
  );
}
