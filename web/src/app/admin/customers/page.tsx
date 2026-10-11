"use client";

import { useState } from "react";

import { CustomersView } from "./customers-view";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { Modal } from "@/components/ui/modal";
import { LoadingBlock } from "@/components/ui/spinner";
import { useApplyGroupCreditDefault } from "@/lib/api/credit";
import { errorMessage, fieldError } from "@/lib/api/errors";
import {
  useCustomerGroups,
  useDeleteCustomerGroup,
  useSaveCustomerGroup,
  type CustomerGroup,
} from "@/lib/api/customers";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { parseNumberInput } from "@/lib/number-input";
import {
  formatBasisPoints,
} from "@/lib/format";

type View = "customers" | "groups";

/**
 * مشتری‌ها و گروه‌ها — SPEC بخش ۲ و ۱۸.
 *
 * گروه‌های نمونه (عمومی، عمده سطح ۱ و ۲) فقط داده اولیه‌اند؛ از تب
 * «گروه‌ها» هر تعداد گروه تازه که لازم باشد تعریف می‌شود — قیمت پله‌ای
 * و سقف خرید روی هر گروهی که اینجا ساخته شود کار می‌کنند.
 */
export default function CustomersPage() {
  const { can } = useAuth();
  const [view, setView] = useState<View>("customers");

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-brand text-2xl font-bold">مشتری‌ها و گروه‌ها</h1>
        <p className="text-ink-muted mt-1 text-sm">
          گروه تعیین‌کننده قیمت، سقف خرید و قوانین چک است؛ هر مشتری دقیقاً در یک گروه است.
        </p>
      </header>

      <nav className="plain-surface flex gap-1 rounded-2xl p-1">
        <button
          type="button"
          className={cn(
            "flex-1 rounded-xl px-3 py-2 text-sm transition",
            view === "customers" ? "bg-brand text-white" : "hover:bg-page-tint",
          )}
          onClick={() => setView("customers")}
        >
          مشتری‌ها
        </button>
        <button
          type="button"
          className={cn(
            "flex-1 rounded-xl px-3 py-2 text-sm transition",
            view === "groups" ? "bg-brand text-white" : "hover:bg-page-tint",
          )}
          onClick={() => setView("groups")}
        >
          گروه‌ها
        </button>
      </nav>

      {view === "customers" ? (
        <CustomersView />
      ) : (
        <GroupsView canEdit={can("customer_groups.edit")} />
      )}
    </div>
  );
}

/* ─── گروه‌ها ─────────────────────────────────────────────────────────── */

function GroupsView({ canEdit }: { canEdit: boolean }) {
  const groups = useCustomerGroups();
  const remove = useDeleteCustomerGroup();
  const applyDefault = useApplyGroupCreditDefault();
  const [editing, setEditing] = useState<CustomerGroup | null | undefined>(undefined);
  const [applied, setApplied] = useState<{ groupId: number; count: number } | null>(null);
  const [deleting, setDeleting] = useState<CustomerGroup | null>(null);
  const [applying, setApplying] = useState<CustomerGroup | null>(null);

  return (
    <div className="space-y-4">
      <div className="flex justify-end">
        {canEdit && <Button onClick={() => setEditing(null)}>گروه تازه</Button>}
      </div>

      {groups.isError && <Alert tone="error">{errorMessage(groups.error)}</Alert>}
      {applied !== null && (
        <Alert tone="success">
          درصد اعتبار پیش‌فرض روی {applied.count} مشتری این گروه اعمال شد.
        </Alert>
      )}

      {groups.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">نام</th>
                <th className="px-4 py-3 text-start font-medium">مشتری‌ها</th>
                <th className="px-4 py-3 text-start font-medium">مهلت پرداخت</th>
                <th className="px-4 py-3 text-start font-medium">چک</th>
                <th className="px-4 py-3 text-start font-medium">اعتبار پیش‌فرض</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {(groups.data ?? []).map((group) => (
                <tr key={group.id}>
                  <td className="px-4 py-3 font-medium">
                    {group.name}
                    {group.is_default && (
                      <Badge tone="brand" className="ms-2">
                        پیش‌فرض
                      </Badge>
                    )}
                  </td>
                  <td className="px-4 py-3" data-numeric>
                    {group.customers_count}
                  </td>
                  <td className="px-4 py-3" data-numeric>
                    {group.payment_deadline_hours} ساعت
                  </td>
                  <td className="px-4 py-3">
                    {group.allow_cheque ? (
                      <Badge
                        tone={group.ship_before_cheque_clears ? "warning" : "neutral"}
                      >
                        {group.ship_before_cheque_clears
                          ? "با ارسال پیش از پاس شدن"
                          : "مجاز"}
                      </Badge>
                    ) : (
                      <span className="text-ink-muted text-xs">غیرمجاز</span>
                    )}
                  </td>
                  <td className="px-4 py-3" data-numeric>
                    {formatBasisPoints(group.default_credit_rate_bp)}
                    {group.default_credit_expiry_days !== null && (
                      <span className="text-ink-muted ms-1 text-xs">
                        (انقضا {group.default_credit_expiry_days} روز)
                      </span>
                    )}
                  </td>
                  <td className="px-4 py-3">
                    <span className="flex justify-end gap-1">
                      {canEdit && group.customers_count > 0 && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => {
                            applyDefault.reset();
                            setApplied(null);
                            setApplying(group);
                          }}
                        >
                          اعمال روی اعضا
                        </Button>
                      )}
                      {canEdit && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setEditing(group)}
                        >
                          ویرایش
                        </Button>
                      )}
                      {canEdit && !group.is_default && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => {
                            remove.reset();
                            setDeleting(group);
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
        <GroupForm group={editing} onClose={() => setEditing(undefined)} />
      )}

      <ConfirmDialog
        open={deleting !== null}
        title={`حذف گروه «${deleting?.name ?? ""}»`}
        description="این کار برگشت‌پذیر نیست."
        confirmLabel="حذف گروه"
        loading={remove.isPending}
        error={remove.error ?? undefined}
        onClose={() => setDeleting(null)}
        onConfirm={() => {
          if (deleting === null) return;
          remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) });
        }}
      />

      <ConfirmDialog
        open={applying !== null}
        title={`اعمال اعتبار پیش‌فرض «${applying?.name ?? ""}»`}
        description="درصد اعتبار پیش‌فرض گروه روی همه اعضای فعلی می‌نشیند و درصد قبلی هر مشتری عوض می‌شود."
        confirmLabel="اعمال روی اعضا"
        danger={false}
        loading={applyDefault.isPending}
        error={applyDefault.error ?? undefined}
        onClose={() => setApplying(null)}
        onConfirm={() => {
          if (applying === null) return;
          const target = applying;
          applyDefault.mutate(target.id, {
            onSuccess: (count) => {
              setApplied({ groupId: target.id, count });
              setApplying(null);
            },
          });
        }}
      />
    </div>
  );
}

function GroupForm({
  group,
  onClose,
}: {
  group: CustomerGroup | null;
  onClose: () => void;
}) {
  const save = useSaveCustomerGroup();

  const [name, setName] = useState(group?.name ?? "");
  const [isDefault, setIsDefault] = useState(group?.is_default ?? false);
  const [allowCheque, setAllowCheque] = useState(group?.allow_cheque ?? false);
  const [shipBeforeClear, setShipBeforeClear] = useState(
    group?.ship_before_cheque_clears ?? false,
  );
  const [deadline, setDeadline] = useState(String(group?.payment_deadline_hours ?? 72));
  const [creditPercent, setCreditPercent] = useState(
    String((group?.default_credit_rate_bp ?? 0) / 100),
  );
  const [noExpiry, setNoExpiry] = useState(
    group === null ? true : group.default_credit_expiry_days === null,
  );
  const [expiryDays, setExpiryDays] = useState(
    String(group?.default_credit_expiry_days ?? 90),
  );
  const [tried, setTried] = useState(false);

  const deadlineValue = parseNumberInput(deadline);
  const creditValue = parseNumberInput(creditPercent);
  const expiryValue = parseNumberInput(expiryDays);
  const deadlineError =
    tried && (deadlineValue === null || deadlineValue < 1)
      ? "مهلت پرداخت را به ساعت و بزرگ‌تر از صفر وارد کنید."
      : undefined;
  const creditError =
    tried && (creditValue === null || creditValue < 0 || creditValue > 100)
      ? "درصد را عددی بین ۰ تا ۱۰۰ وارد کنید."
      : undefined;
  const expiryError =
    tried && !noExpiry && (expiryValue === null || expiryValue < 1)
      ? "روز انقضا را عددی بزرگ‌تر از صفر وارد کنید."
      : undefined;

  return (
    <Modal
      open
      title={group === null ? "گروه تازه" : `ویرایش «${group.name}»`}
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
                deadlineValue === null ||
                deadlineValue < 1 ||
                creditValue === null ||
                creditValue < 0 ||
                creditValue > 100 ||
                (!noExpiry && (expiryValue === null || expiryValue < 1))
              ) {
                return;
              }

              save.mutate(
                {
                  id: group?.id ?? null,
                  input: {
                    name,
                    is_default: isDefault,
                    allow_cheque: allowCheque,
                    ship_before_cheque_clears: shipBeforeClear,
                    payment_deadline_hours: String(deadlineValue),
                    default_credit_rate_percent: creditValue,
                    default_credit_expiry_days: noExpiry ? null : expiryValue,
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

        <Field label="نام گروه" required error={fieldError(save.error, "name")}>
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
          label="مهلت پرداخت (ساعت)"
          hint="بعد از این مدت، سفارش پرداخت‌نشده برچسب «معوق» می‌گیرد."
          error={deadlineError}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              inputMode="numeric"
              value={deadline}
              onChange={(event) => setDeadline(event.target.value)}
            />
          )}
        </Field>

        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={allowCheque}
            onChange={(event) => setAllowCheque(event.target.checked)}
          />
          پرداخت با چک مجاز است
        </label>

        {allowCheque && (
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={shipBeforeClear}
              onChange={(event) => setShipBeforeClear(event.target.checked)}
            />
            با تأیید دستی، پیش از پاس شدن چک هم می‌شود ارسال کرد
          </label>
        )}

        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={isDefault}
            onChange={(event) => setIsDefault(event.target.checked)}
          />
          گروه پیش‌فرض (مهمان و مشتری تازه)
        </label>

        <div className="border-line space-y-3 border-t pt-4">
          <p className="text-ink-muted text-xs">
            برای مشتری تازه‌ای که به این گروه اضافه شود؛ برای اعضای فعلی از دکمه «اعمال
            روی اعضا» در فهرست گروه‌ها استفاده کنید.
          </p>

          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="درصد اعتبار پیش‌فرض" error={creditError}>
              {(props) => (
                <input
                  {...props}
                  className={inputClass}
                  inputMode="decimal"
                  value={creditPercent}
                  onChange={(event) => setCreditPercent(event.target.value)}
                />
              )}
            </Field>

            <Field label="انقضای اعتبار (روز)" error={expiryError}>
              {(props) => (
                <input
                  {...props}
                  className={inputClass}
                  inputMode="numeric"
                  disabled={noExpiry}
                  value={expiryDays}
                  onChange={(event) => setExpiryDays(event.target.value)}
                />
              )}
            </Field>
          </div>

          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={noExpiry}
              onChange={(event) => setNoExpiry(event.target.checked)}
            />
            بدون انقضا
          </label>
        </div>
      </div>
    </Modal>
  );
}
