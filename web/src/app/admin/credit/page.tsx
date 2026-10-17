"use client";

import { useState, useSyncExternalStore, type ReactNode } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Field, inputClass } from "@/components/ui/field";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import {
  useCreditCustomerSearch,
  useCreditHolders,
  useCreditLedger,
  type CreditCustomerOption,
} from "@/lib/api/credit";
import { errorMessage } from "@/lib/api/errors";
import { cn } from "@/lib/cn";
import {
  formatBasisPoints,
  formatJalaliShort,
  toPersianDigits,
} from "@/lib/format";
import { useDebouncedValue } from "@/lib/use-debounced-value";

import { Money } from "@/components/ui/money";
/**
 * اعتبار مشتری‌ها.
 *
 * اعتبار دستی حذف شده — تنها منبع اعتبار خرید است که از ابتدا به یک
 * ردیف سفارش و یک مالک مشخص وصل است؛ وقتی منقضی و بی‌مصرف بماند، سودش
 * به حساب همان مالک می‌نشیند (`CreditExpiry`). این صفحه فقط **نمایش**
 * می‌دهد: همه مشتری‌هایی که الان مانده دارند، زودترین انقضا اول؛ یا
 * جستجوی یک مشتری مشخص برای دیدن دفتر کاملش.
 *
 * درصد اعتبار و انقضای پیش‌فرض هر گروه، و اعمال گروهی‌اش روی اعضا، در
 * «مشتری‌ها و گروه‌ها» ← تب «گروه‌ها» است.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
export default function CreditPage() {
  const [customer, setCustomer] = useState<CreditCustomerOption | null>(null);

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-brand text-2xl font-bold">اعتبار مشتری‌ها</h1>
        <p className="text-ink-muted mt-1 text-sm">
          مشتری‌هایی که الان مانده قابل‌خرج دارند، به ترتیب نزدیک‌ترین انقضا.
        </p>
      </header>

      <div className="flex flex-wrap items-end gap-3">
        <CustomerPicker value={customer} onPick={setCustomer} />

        {customer !== null && (
          <button
            type="button"
            className="text-brand text-sm hover:underline"
            onClick={() => setCustomer(null)}
          >
            بازگشت به فهرست
          </button>
        )}
      </div>

      {customer !== null ? (
        <CustomerLedger customerId={customer.id} />
      ) : (
        <CreditHoldersList onPick={setCustomer} />
      )}
    </div>
  );
}

function CreditHoldersList({
  onPick,
}: {
  onPick: (customer: CreditCustomerOption) => void;
}) {
  const [page, setPage] = useState(1);
  const holders = useCreditHolders(page);

  return (
    <div className="space-y-3">
      {holders.isError && <Alert tone="error">{errorMessage(holders.error)}</Alert>}

      {holders.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">مشتری</th>
                <th className="px-4 py-3 text-start font-medium">گروه</th>
                <th className="px-4 py-3 text-start font-medium">مانده قابل خرج</th>
                <th className="px-4 py-3 text-start font-medium">تا انقضا</th>
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {(holders.data?.rows ?? []).map((row) => (
                <tr key={row.customer_id}>
                  <td className="px-4 py-3">
                    <button
                      type="button"
                      className="text-brand hover:underline"
                      onClick={() =>
                        onPick({
                          id: row.customer_id,
                          name: row.name,
                          mobile: row.mobile,
                          group_name: row.group_name,
                          available_rial: row.available_rial,
                        })
                      }
                    >
                      {row.name} — <span dir="ltr">{toPersianDigits(row.mobile)}</span>
                    </button>
                  </td>
                  <td className="px-4 py-3">{row.group_name}</td>
                  <td className="px-4 py-3 font-medium" data-numeric>
                    <Money rial={row.available_rial} />
                  </td>
                  <td className="px-4 py-3">
                    <ExpiryBadge expiresAt={row.nearest_expiry_at} />
                  </td>
                </tr>
              ))}

              {(holders.data?.rows ?? []).length === 0 && (
                <tr>
                  <td colSpan={4} className="text-ink-muted px-4 py-8 text-center">
                    هیچ مشتری‌ای الان اعتبار قابل‌خرج ندارد.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      <Pagination
        page={Number(holders.data?.meta.page ?? 1)}
        lastPage={Number(holders.data?.meta.last_page ?? 1)}
        total={Number(holders.data?.meta.total ?? 0)}
        onChange={setPage}
      />
    </div>
  );
}

/**
 * اشتراک در گذر روز — بیرون از کامپوننت، همان الگوی `Countdown`، تا
 * `useSyncExternalStore` هر رندر دوباره مشترک نشود.
 */
function subscribeToDays(onChange: () => void): () => void {
  const timer = window.setInterval(onChange, 3_600_000);
  return () => window.clearInterval(timer);
}

/** روزهای مانده تا انقضا — نزدیک (۷ روز یا کمتر) قرمز، بدون انقضا خنثی. */
function ExpiryBadge({ expiresAt }: { expiresAt: string | null }) {
  /*
   | `Date.now()` مستقیم در رندر، ساعت سرور و مرورگر را به تناقض
   | می‌انداخت؛ همان دلیلی که `Countdown` از `useSyncExternalStore`
   | استفاده می‌کند — تصویر سمت سرور عمداً null است.
   */
  // تصویر باید بین دو بار خواندن **یکسان** بماند وگرنه React رندر را تکرار
  // می‌کند؛ پس عدد ساعت می‌دهیم و نه Date.now() خام (مثل `Countdown`).
  const hour = useSyncExternalStore(
    subscribeToDays,
    () => Math.floor(Date.now() / 3_600_000),
    () => null,
  );
  const now = hour === null ? null : hour * 3_600_000;

  if (expiresAt === null) {
    return <span className="text-ink-muted text-xs">بدون انقضا</span>;
  }

  if (now === null) {
    return null;
  }

  const days = Math.ceil((new Date(expiresAt).getTime() - now) / 86_400_000);

  if (days < 0) {
    return <Badge tone="danger">منقضی</Badge>;
  }

  return (
    <Badge tone={days <= 7 ? "danger" : days <= 30 ? "warning" : "neutral"}>
      {days === 0 ? "امروز" : `${toPersianDigits(days)} روز دیگر`}
    </Badge>
  );
}

function CustomerLedger({ customerId }: { customerId: number }) {
  const ledger = useCreditLedger(customerId);

  if (ledger.isLoading) return <LoadingBlock />;
  if (ledger.isError) return <Alert tone="error">{errorMessage(ledger.error)}</Alert>;
  if (ledger.data === undefined) return null;

  const { customer, balance, entries } = ledger.data;

  return (
    <div className="space-y-4">
      <div className="grid gap-3 sm:grid-cols-4">
        <Figure label="نام" value={customer.name} />
        <Figure label="گروه" value={customer.group_name} />
        <Figure label="درصد اعتبار" value={formatBasisPoints(customer.credit_rate_bp)} />
        <Figure
          label="مانده قابل خرج"
          value=<Money rial={balance.available_rial} />
          emphasize
        />
      </div>

      {balance.pending_rial > 0 && (
        <p className="text-ink-muted text-xs">
          <Money rial={balance.pending_rial} /> دیگر هم «در انتظار» است — تا سفارش مربوطه
          بسته نشود قابل خرج نیست.
        </p>
      )}

      <div className="plain-surface overflow-x-auto rounded-2xl">
        <table className="w-full text-sm">
          <thead className="bg-page-tint text-ink-muted text-xs">
            <tr>
              <th className="px-4 py-3 text-start font-medium">منبع</th>
              <th className="px-4 py-3 text-start font-medium">مبلغ</th>
              <th className="px-4 py-3 text-start font-medium">وضعیت</th>
              <th className="px-4 py-3 text-start font-medium">فاکتور</th>
              <th className="px-4 py-3 text-start font-medium">انقضا</th>
              <th className="px-4 py-3 text-start font-medium">تاریخ</th>
            </tr>
          </thead>

          <tbody className="divide-line divide-y">
            {entries.map((entry) => (
              <tr key={entry.id}>
                <td className="px-4 py-3">{entry.source_label}</td>
                <td
                  className={cn(
                    "px-4 py-3 font-medium",
                    entry.amount_rial < 0 && "text-red-600",
                  )}
                  data-numeric
                >
                  <Money rial={entry.amount_rial} />
                </td>
                <td className="px-4 py-3">
                  <Badge
                    tone={
                      entry.status === "available"
                        ? "brand"
                        : entry.status === "expired" || entry.status === "reversed"
                          ? "danger"
                          : "neutral"
                    }
                  >
                    {entry.status_label}
                  </Badge>
                </td>
                <td className="text-ink-muted px-4 py-3 text-xs" dir="ltr">
                  {entry.order_number ?? "—"}
                </td>
                <td className="text-ink-muted px-4 py-3 text-xs">
                  {entry.expires_at === null ? "—" : formatJalaliShort(entry.expires_at)}
                </td>
                <td className="text-ink-muted px-4 py-3 text-xs">
                  {formatJalaliShort(entry.created_at)}
                </td>
              </tr>
            ))}

            {entries.length === 0 && (
              <tr>
                <td colSpan={6} className="text-ink-muted px-4 py-8 text-center">
                  هنوز اعتباری کسب نکرده.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}

function Figure({
  label,
  value,
  emphasize = false,
}: {
  label: string;
  value: ReactNode;
  emphasize?: boolean;
}) {
  return (
    <div className="plain-surface rounded-2xl p-4">
      <p className="text-ink-muted text-xs">{label}</p>
      <p className={cn("mt-1 text-lg font-bold", emphasize && "text-brand")} data-numeric>
        {value}
      </p>
    </div>
  );
}

/**
 * انتخاب مشتری با جستجو — همان الگوی `ProductPicker`: فروشنده موبایل
 * یا نام را می‌داند، نه جای مشتری در یک فهرست هزاران‌تایی.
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

  const results = useCreditCustomerSearch(useDebouncedValue(search));

  if (value !== null && !open) {
    return (
      <Field label="مشتری" className="max-w-sm">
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
    <Field label="مشتری" className="max-w-sm">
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
                    <Badge tone="neutral">
                      <Money rial={row.available_rial} />
                    </Badge>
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
