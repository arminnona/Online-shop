"use client";

import { useState, type ReactNode } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { MoneyInput } from "@/components/ui/money-input";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import {
  POINTS_TYPE_LABELS,
  useAdjustPoints,
  useCustomerPoints,
  useLoyaltyLevels,
  useSetCustomerLoyalty,
  type CustomerLoyaltySummary,
} from "@/lib/api/loyalty";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatJalaliDateTime, formatNumber } from "@/lib/format";
import { parseNumberInput } from "@/lib/number-input";

import { Money } from "@/components/ui/money";
function Info({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="plain-surface rounded-xl p-3 text-center">
      <p className="text-ink-muted text-xs">{label}</p>
      <p className="mt-1 font-medium" data-numeric>
        {value}
      </p>
    </div>
  );
}

/**
 * سطح و امتیاز مشتری: خلاصه، تنظیم دستی سطح و سقف چک، تغییر دستی امتیاز و
 * دفتر امتیاز.
 *
 * @see docs/LOYALTY_PLAN.md
 */
export function LoyaltyTab({ customerId }: { customerId: number }) {
  const { can } = useAuth();
  const [page, setPage] = useState(1);
  const points = useCustomerPoints(customerId, page);

  if (points.isError) return <Alert tone="error">{errorMessage(points.error)}</Alert>;
  if (points.data === undefined) return <LoadingBlock />;

  const { summary, entries, lastPage, total } = points.data;

  return (
    <div className="space-y-5">
      <Summary summary={summary} />

      {can("loyalty.manage") && <ManageForm customerId={customerId} summary={summary} />}

      {can("loyalty.adjust") && <AdjustForm customerId={customerId} />}

      <section className="space-y-3">
        <h3 className="text-sm font-bold">تاریخچه امتیاز</h3>

        {entries.length === 0 ? (
          <p className="text-ink-muted text-sm">هنوز امتیازی ثبت نشده است.</p>
        ) : (
          <div className="plain-surface overflow-x-auto rounded-xl">
            <table className="w-full text-sm">
              <thead className="bg-page-tint text-ink-muted text-xs">
                <tr>
                  {["تاریخ", "نوع", "امتیاز", "توضیح", "ثبت‌کننده"].map((label) => (
                    <th key={label} className="px-3 py-2 text-center font-medium">
                      {label}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-line divide-y text-center">
                {entries.map((entry) => (
                  <tr key={entry.id}>
                    <td className="text-ink-muted px-3 py-2 text-xs" data-numeric>
                      {formatJalaliDateTime(entry.created_at)}
                    </td>
                    <td className="px-3 py-2">
                      <Badge
                        tone={
                          entry.type === "penalty"
                            ? "danger"
                            : entry.type === "manual"
                              ? "warning"
                              : "neutral"
                        }
                      >
                        {POINTS_TYPE_LABELS[entry.type] ?? entry.type_label}
                      </Badge>
                    </td>
                    <td
                      className={cn(
                        "px-3 py-2 font-medium",
                        entry.points < 0 && "text-red-600",
                      )}
                      data-numeric
                      dir="ltr"
                    >
                      {entry.points > 0 ? "+" : ""}
                      {formatNumber(entry.points)}
                    </td>
                    <td className="px-3 py-2 text-xs">
                      {entry.reason ?? "—"}
                      {entry.order_id !== null && (
                        <span className="text-ink-muted ms-1" data-numeric>
                          (سفارش {formatNumber(entry.order_id)})
                        </span>
                      )}
                    </td>
                    <td className="text-ink-muted px-3 py-2 text-xs">
                      {entry.user_name ?? "سیستم"}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        <Pagination page={page} lastPage={lastPage} total={total} onChange={setPage} />
      </section>
    </div>
  );
}

function Summary({ summary }: { summary: CustomerLoyaltySummary }) {
  return (
    <div className="space-y-3">
      <div className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <Info label="مانده امتیاز" value={formatNumber(summary.balance)} />
        <Info label="سطح" value={summary.level?.name ?? "—"} />
        <Info
          label="سقف چک مؤثر"
          value={
            summary.effective_cheque_limit_rial === 0 ? (
              "بدون چک"
            ) : (
              <Money rial={summary.effective_cheque_limit_rial} />
            )
          }
        />
        <Info
          label="override سقف چک"
          value={
            summary.cheque_limit_override_rial === null ? (
              "ندارد"
            ) : summary.cheque_limit_override_rial === 0 ? (
              "ممنوع"
            ) : (
              <Money rial={summary.cheque_limit_override_rial} />
            )
          }
        />
      </div>

      {summary.level_locked && (
        <Alert tone="warning">
          سطح این مشتری قفل دستی است و با امتیاز تغییر نمی‌کند.
        </Alert>
      )}
    </div>
  );
}

/* ─── سطح دستی، قفل و override سقف (loyalty.manage) ─────────────────────── */

function ManageForm({
  customerId,
  summary,
}: {
  customerId: number;
  summary: CustomerLoyaltySummary;
}) {
  const levels = useLoyaltyLevels();
  const save = useSetCustomerLoyalty();

  const [levelId, setLevelId] = useState<number | null>(summary.level?.id ?? null);
  const [locked, setLocked] = useState(summary.level_locked);
  const [hasOverride, setHasOverride] = useState(
    summary.cheque_limit_override_rial !== null,
  );
  const [overrideRial, setOverrideRial] = useState<number | null>(
    summary.cheque_limit_override_rial ?? 0,
  );
  const [saved, setSaved] = useState(false);

  return (
    <section className="plain-surface space-y-4 rounded-xl p-4">
      <h3 className="text-sm font-bold">سطح و سقف چک (دستی)</h3>

      {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}
      {saved && <Alert tone="success">تغییرات ذخیره شد.</Alert>}

      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="سطح" error={fieldError(save.error, "level_id")}>
          {(props) => (
            <select
              {...props}
              className={inputClass}
              value={levelId ?? ""}
              onChange={(event) => {
                const next = Number(event.target.value);
                setLevelId(next);
                // سطحِ دستیِ تازه بدون قفل با اولین امتیاز دوباره عوض می‌شد.
                if (next !== summary.level?.id) setLocked(true);
              }}
            >
              {(levels.data ?? []).map((level) => (
                <option key={level.id} value={level.id}>
                  {level.name}
                </option>
              ))}
            </select>
          )}
        </Field>

        <Field label="قفل سطح">
          {() => (
            <label className="flex h-10 items-center gap-2 text-sm">
              <input
                type="checkbox"
                checked={locked}
                onChange={(event) => setLocked(event.target.checked)}
              />
              سطح با امتیاز عوض نشود
            </label>
          )}
        </Field>

        <div className="space-y-2 sm:col-span-2">
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={hasOverride}
              onChange={(event) => setHasOverride(event.target.checked)}
            />
            سقف چک اختصاصی برای این مشتری (به‌جای سقف سطح)
          </label>

          {hasOverride && (
            <Field
              label="سقف چک اختصاصی"
              hint="صفر یعنی این مشتری چک نمی‌تواند بدهد."
              error={fieldError(save.error, "cheque_limit_override_rial")}
            >
              {(props) => (
                <MoneyInput
                  {...props}
                  valueRial={overrideRial}
                  onChangeRial={setOverrideRial}
                />
              )}
            </Field>
          )}
        </div>
      </div>

      <div className="flex justify-end">
        <Button
          loading={save.isPending}
          disabled={levelId === null || (hasOverride && overrideRial === null)}
          onClick={() => {
            if (levelId === null) return;
            setSaved(false);
            save.mutate(
              {
                customerId,
                input: {
                  level_id: levelId,
                  level_locked: locked,
                  cheque_limit_override_rial: hasOverride ? overrideRial : null,
                },
              },
              { onSuccess: () => setSaved(true) },
            );
          }}
        >
          ذخیره
        </Button>
      </div>
    </section>
  );
}

/* ─── تغییر دستی امتیاز (loyalty.adjust) ───────────────────────────────── */

function AdjustForm({ customerId }: { customerId: number }) {
  const adjust = useAdjustPoints();
  const [points, setPoints] = useState("");
  const [reason, setReason] = useState("");
  const [done, setDone] = useState(false);
  const [tried, setTried] = useState(false);

  const value = parseNumberInput(points);
  const pointsInvalid = value === null || !Number.isInteger(value) || value === 0;
  const reasonInvalid = reason.trim() === "";

  return (
    <section className="plain-surface space-y-4 rounded-xl p-4">
      <div>
        <h3 className="text-sm font-bold">تغییر دستی امتیاز</h3>
        <p className="text-ink-muted mt-1 text-xs leading-5">
          یک ردیف تازه با دلیل و نام شما ثبت می‌شود (مانده ویرایش نمی‌شود). عدد منفی یعنی
          کسر امتیاز.
        </p>
      </div>

      {adjust.isError && <Alert tone="error">{errorMessage(adjust.error)}</Alert>}
      {done && <Alert tone="success">امتیاز ثبت شد.</Alert>}

      <div className="grid gap-3 sm:grid-cols-3">
        <Field
          label="مقدار امتیاز"
          error={
            tried && pointsInvalid
              ? "عددی صحیح و غیر صفر وارد کنید (منفی یعنی کسر)."
              : fieldError(adjust.error, "points")
          }
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              inputMode="numeric"
              placeholder="مثلاً 50 یا -50"
              value={points}
              onChange={(event) => {
                setPoints(event.target.value);
                setDone(false);
              }}
            />
          )}
        </Field>

        <Field
          label="دلیل"
          required
          className="sm:col-span-2"
          error={
            tried && reasonInvalid
              ? "دلیل را بنویسید."
              : fieldError(adjust.error, "reason")
          }
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              maxLength={500}
              value={reason}
              onChange={(event) => {
                setReason(event.target.value);
                setDone(false);
              }}
            />
          )}
        </Field>
      </div>

      <div className="flex justify-end">
        <Button
          loading={adjust.isPending}
          onClick={() => {
            setTried(true);
            if (pointsInvalid || reasonInvalid || value === null) return;

            adjust.mutate(
              { customerId, points: value, reason: reason.trim() },
              {
                onSuccess: () => {
                  setDone(true);
                  setTried(false);
                  setPoints("");
                  setReason("");
                },
              },
            );
          }}
        >
          ثبت تغییر امتیاز
        </Button>
      </div>
    </section>
  );
}
