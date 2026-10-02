"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import {
  useCreditCustomerSearch,
  useCreditGrants,
  useGrantCredit,
  type CreditCustomerOption,
} from "@/lib/api/credit";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useAuth } from "@/lib/auth";
import {
  formatJalaliShort,
  formatToman,
  toEnglishDigits,
  toPersianDigits,
} from "@/lib/format";

/**
 * اعتبار دستی.
 *
 * **مشتری‌ها و گروه‌ها هنوز پنل مستقل ندارند** — این صفحه فقط همان یک
 * کار را می‌کند: اعتبار دستی دادن. برای همین مشتری با جستجو انتخاب
 * می‌شود و نه از یک فهرست، و هیچ اطلاعات دیگری از مشتری اینجا نیست.
 *
 * **هزینه همین‌جا، همان لحظه نشان داده می‌شود:** این اعتبار پشت هیچ
 * فروشی نیست، پس هزینه‌اش بین شرکای اصلی فعال تقسیم و به حساب «اعتبار
 * جذب‌نشده» هرکدام اضافه می‌شود (ACCOUNTING بخش ۶). ادمین باید همین‌جا
 * ببیند این تصمیم با پول چه کسی تمام می‌شود.
 *
 * @see docs/SPEC.md بخش ۱۵ — docs/ACCOUNTING.md بخش ۶
 */
export default function CreditPage() {
  const { can } = useAuth();
  const [page, setPage] = useState(1);

  const grants = useCreditGrants(page);

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-brand text-2xl font-bold">اعتبار دستی</h1>
        <p className="text-ink-muted mt-1 text-sm">
          اعتباری که پشت هیچ خریدی نیست — برای جبران یا جایزه. بلافاصله قابل خرج می‌شود.
        </p>
      </header>

      {can("credit.grant") && <GrantForm />}

      <section className="space-y-3">
        <h2 className="font-bold">اعتبارهای دستی ثبت‌شده</h2>

        {grants.isError && <Alert tone="error">{errorMessage(grants.error)}</Alert>}

        {grants.isLoading ? (
          <LoadingBlock />
        ) : (
          <div className="plain-surface overflow-x-auto rounded-2xl">
            <table className="w-full text-sm">
              <thead className="bg-page-tint text-ink-muted text-xs">
                <tr>
                  <th className="px-4 py-3 text-start font-medium">مشتری</th>
                  <th className="px-4 py-3 text-start font-medium">مبلغ</th>
                  <th className="px-4 py-3 text-start font-medium">دلیل</th>
                  <th className="px-4 py-3 text-start font-medium">انقضا</th>
                  <th className="px-4 py-3 text-start font-medium">تاریخ</th>
                </tr>
              </thead>

              <tbody className="divide-line divide-y">
                {(grants.data?.rows ?? []).map((row) => (
                  <tr key={row.id}>
                    <td className="px-4 py-3">{row.customer_name}</td>
                    <td className="px-4 py-3 font-medium" data-numeric>
                      {formatToman(row.amount_rial)}
                    </td>
                    <td className="text-ink-muted max-w-xs truncate px-4 py-3">
                      {row.reason}
                    </td>
                    <td className="text-ink-muted px-4 py-3 text-xs">
                      {row.expires_at === null ? "—" : formatJalaliShort(row.expires_at)}
                    </td>
                    <td className="text-ink-muted px-4 py-3 text-xs">
                      {formatJalaliShort(row.created_at)}
                    </td>
                  </tr>
                ))}

                {(grants.data?.rows ?? []).length === 0 && (
                  <tr>
                    <td colSpan={5} className="text-ink-muted px-4 py-8 text-center">
                      هنوز اعتبار دستی‌ای ثبت نشده است.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        )}

        <Pagination
          page={Number(grants.data?.meta.page ?? 1)}
          lastPage={Number(grants.data?.meta.last_page ?? 1)}
          total={Number(grants.data?.meta.total ?? 0)}
          onChange={setPage}
        />
      </section>
    </div>
  );
}

/* ─── فرم اعتبار دستی ────────────────────────────────────────────────── */

function GrantForm() {
  const grant = useGrantCredit();

  const [customer, setCustomer] = useState<CreditCustomerOption | null>(null);
  const [amount, setAmount] = useState("");
  const [reason, setReason] = useState("");
  const [expiresAt, setExpiresAt] = useState("");

  const reset = () => {
    setCustomer(null);
    setAmount("");
    setReason("");
    setExpiresAt("");
  };

  const submit = () => {
    if (customer === null) return;

    grant.mutate(
      {
        customerId: customer.id,
        amountRial: Number(toEnglishDigits(amount)) || 0,
        reason,
        expiresAt: expiresAt === "" ? undefined : expiresAt,
      },
      { onSuccess: reset },
    );
  };

  return (
    <section className="plain-surface space-y-4 rounded-2xl p-4">
      <h2 className="font-medium">اعتبار تازه</h2>

      {grant.isError && <Alert tone="error">{errorMessage(grant.error)}</Alert>}

      {grant.isSuccess && (
        <Alert tone="success">
          {formatToman(grant.data.entry.amount_rial)} اعتبار ثبت شد.
          {grant.data.charges.length > 0 && (
            <>
              {" "}
              هزینه‌اش بین {toPersianDigits(grant.data.charges.length)} شریک اصلی تقسیم
              شد:{" "}
              {grant.data.charges
                .map((charge) => formatToman(charge.amount_rial, { withUnit: false }))
                .join("، ")}{" "}
              تومان.
            </>
          )}
        </Alert>
      )}

      <div className="grid gap-4 sm:grid-cols-2">
        <CustomerPicker value={customer} onPick={setCustomer} />

        <Field
          label="مبلغ (ریال)"
          required
          error={fieldError(grant.error, "amount_rial")}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              inputMode="numeric"
              value={amount}
              onChange={(event) => setAmount(toEnglishDigits(event.target.value))}
            />
          )}
        </Field>

        <Field
          label="دلیل"
          required
          className="sm:col-span-2"
          error={fieldError(grant.error, "reason")}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={reason}
              onChange={(event) => setReason(event.target.value)}
            />
          )}
        </Field>

        <Field
          label="تاریخ انقضا"
          hint="اختیاری — خالی یعنی بدون انقضا."
          error={fieldError(grant.error, "expires_at")}
        >
          {(props) => (
            <input
              {...props}
              type="date"
              className={inputClass}
              dir="ltr"
              value={expiresAt}
              onChange={(event) => setExpiresAt(event.target.value)}
            />
          )}
        </Field>
      </div>

      <Button
        loading={grant.isPending}
        disabled={customer === null || reason.trim() === "" || amount === ""}
        onClick={submit}
      >
        ثبت اعتبار
      </Button>
    </section>
  );
}

/**
 * انتخاب مشتری با جستجو.
 *
 * همان الگوی `ProductPicker`: یک `<select>` با هزاران مشتری بی‌فایده
 * است، و فروشنده موبایل یا نام را می‌داند، نه جای مشتری در فهرست.
 */
function CustomerPicker({
  value,
  onPick,
}: {
  value: CreditCustomerOption | null;
  onPick: (customer: CreditCustomerOption) => void;
}) {
  const [search, setSearch] = useState("");
  const [open, setOpen] = useState(false);

  const results = useCreditCustomerSearch(search);

  if (value !== null && !open) {
    return (
      <Field label="مشتری" required>
        {() => (
          <button
            type="button"
            className={inputClass + " text-start"}
            onClick={() => {
              setOpen(true);
              setSearch("");
            }}
          >
            {value.name} — {toPersianDigits(value.mobile)} ({value.group_name})
          </button>
        )}
      </Field>
    );
  }

  return (
    <Field label="مشتری" required>
      {(props) => (
        <div className="relative">
          <input
            {...props}
            className={inputClass}
            placeholder="نام یا موبایل مشتری…"
            value={search}
            autoFocus={open}
            onChange={(event) => setSearch(event.target.value)}
          />

          {search.trim().length >= 2 && (
            <ul className="plain-surface absolute z-20 mt-1 max-h-60 w-full overflow-auto rounded-xl py-1 shadow-lg">
              {results.isLoading && (
                <li className="text-ink-muted px-3 py-2 text-sm">در حال جستجو…</li>
              )}

              {!results.isLoading && (results.data ?? []).length === 0 && (
                <li className="text-ink-muted px-3 py-2 text-sm">مشتری‌ای پیدا نشد.</li>
              )}

              {(results.data ?? []).map((row) => (
                <li key={row.id}>
                  <button
                    type="button"
                    className="hover:bg-page-tint flex w-full items-center justify-between gap-2 px-3 py-2 text-start text-sm"
                    onClick={() => {
                      onPick(row);
                      setOpen(false);
                      setSearch("");
                    }}
                  >
                    <span>
                      {row.name} — <span dir="ltr">{toPersianDigits(row.mobile)}</span>
                    </span>
                    <Badge tone="neutral">{formatToman(row.available_rial)}</Badge>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </Field>
  );
}
