"use client";

import { useState, type ReactNode } from "react";

import { NewCustomerModal } from "@/components/admin/new-customer-modal";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { DownloadButton } from "@/components/ui/download-button";
import { inputClass } from "@/components/ui/field";
import { JalaliDatePicker } from "@/components/ui/jalali-date-picker";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  customerQuery,
  useCustomerGroups,
  useCustomers,
  type CustomerFilters,
  type CustomerRow,
  type CustomerSort,
} from "@/lib/api/customers";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import {
  formatBasisPoints,
  formatJalaliShort,
  formatNumber,
  toPersianDigits,
} from "@/lib/format";
import { useDebouncedValue } from "@/lib/use-debounced-value";

import { CustomerDetailModal } from "./customer-modal";

import { Money } from "@/components/ui/money";
const th = "px-3 py-3 text-center font-medium whitespace-nowrap";
const td = "px-3 py-3 text-center";

/** نام خالی (ثبت‌نام با پیامک) با متن کم‌رنگ نشان داده می‌شود. */
export function CustomerName({ name }: { name: string | null }) {
  return name !== null && name.trim() !== "" ? (
    <span className="font-medium">{name}</span>
  ) : (
    <span className="text-ink-muted text-xs">بدون نام</span>
  );
}

function Stat({
  label,
  value,
  tone,
}: {
  label: string;
  value: ReactNode;
  tone?: string;
}) {
  return (
    <div className="plain-surface rounded-2xl p-4 text-center">
      <p className="text-ink-muted text-xs">{label}</p>
      <p className={cn("mt-1 text-lg font-bold", tone)} data-numeric>
        {value}
      </p>
    </div>
  );
}

export function CustomersView() {
  const { can } = useAuth();
  const canEdit = can("customers.edit");

  const [search, setSearch] = useState("");
  const [groupId, setGroupId] = useState("");
  const [isActive, setIsActive] = useState("");
  const [hasOrders, setHasOrders] = useState("");
  const [minTotal, setMinTotal] = useState("");
  const [maxTotal, setMaxTotal] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [hasDebt, setHasDebt] = useState(false);
  const [sort, setSort] = useState<CustomerSort>("created_at");
  const [dir, setDir] = useState<"asc" | "desc">("desc");
  const [perPage, setPerPage] = useState(20);
  const [page, setPage] = useState(1);
  // `?open=<id>`: جستجوی سراسری و لینک‌های دیگر مستقیم همین مشتری را باز می‌کنند.
  // صفحه فقط بعد از ورود رندر می‌شود، پس خواندن آدرس هنگام رندر اول اختلافی با سرور نمی‌سازد.
  const [openId, setOpenId] = useState<number | null>(() => {
    if (typeof window === "undefined") return null;
    const raw = Number(new URLSearchParams(window.location.search).get("open"));

    return Number.isInteger(raw) && raw > 0 ? raw : null;
  });
  const [creating, setCreating] = useState(false);

  const debouncedSearch = useDebouncedValue(search);
  const debouncedMin = useDebouncedValue(minTotal);
  const debouncedMax = useDebouncedValue(maxTotal);

  const filters: CustomerFilters = {
    search: debouncedSearch || undefined,
    groupId: groupId === "" ? undefined : Number(groupId),
    isActive: isActive === "" ? undefined : isActive,
    hasOrders: hasOrders === "" ? undefined : (hasOrders as "yes" | "no"),
    minTotal: debouncedMin.replace(/[^0-9]/g, "") || undefined,
    maxTotal: debouncedMax.replace(/[^0-9]/g, "") || undefined,
    registeredFrom: from || undefined,
    registeredTo: to || undefined,
    hasDebt,
    sort,
    dir,
    page,
    perPage,
  };

  const customers = useCustomers(filters);
  const groups = useCustomerGroups();
  const summary = customers.data?.summary ?? null;

  const reset = () => {
    setSearch("");
    setGroupId("");
    setIsActive("");
    setHasOrders("");
    setMinTotal("");
    setMaxTotal("");
    setFrom("");
    setTo("");
    setHasDebt(false);
    setPage(1);
  };

  const touch =
    <T,>(setter: (value: T) => void) =>
    (value: T) => {
      setter(value);
      setPage(1);
    };

  const toggleSort = (key: CustomerSort) => {
    if (sort === key) {
      setDir(dir === "asc" ? "desc" : "asc");
    } else {
      setSort(key);
      setDir("desc");
    }
    setPage(1);
  };

  const sortable = (key: CustomerSort, label: string) => (
    <th
      className={th}
      aria-sort={sort === key ? (dir === "asc" ? "ascending" : "descending") : "none"}
    >
      <button
        type="button"
        className="hover:text-brand inline-flex items-center gap-1"
        onClick={() => toggleSort(key)}
      >
        {label}
        <span aria-hidden className={sort === key ? "text-brand" : "opacity-30"}>
          {sort === key ? (dir === "asc" ? "▲" : "▼") : "↕"}
        </span>
      </button>
    </th>
  );

  const rows = customers.data?.rows ?? [];

  return (
    <div className="space-y-4">
      {canEdit && (
        <div className="flex justify-end">
          <Button size="sm" onClick={() => setCreating(true)}>
            + مشتری جدید
          </Button>
        </div>
      )}

      <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
        <Stat
          label="تعداد مشتری‌ها"
          value={summary ? formatNumber(summary.total) : "—"}
        />
        <Stat label="فعال" value={summary ? formatNumber(summary.active) : "—"} />
        <Stat
          label="جدید ۳۰ روز اخیر"
          value={summary ? formatNumber(summary.new_30d) : "—"}
        />
        <Stat
          label="مجموع خرید همه"
          value={summary ? <Money rial={summary.total_purchase_rial} /> : "—"}
        />
        <Stat
          label="بدهکاران"
          value={summary ? formatNumber(summary.debtors) : "—"}
          tone={summary !== null && summary.debtors > 0 ? "text-red-600" : undefined}
        />
      </div>

      <div className="plain-surface space-y-3 rounded-2xl p-4">
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <input
            className={inputClass}
            placeholder="جستجوی نام یا موبایل…"
            value={search}
            onChange={(event) => touch(setSearch)(event.target.value)}
          />
          <select
            className={inputClass}
            value={groupId}
            onChange={(event) => touch(setGroupId)(event.target.value)}
            aria-label="گروه"
          >
            <option value="">همه گروه‌ها</option>
            {(groups.data ?? []).map((group) => (
              <option key={group.id} value={group.id}>
                {group.name}
              </option>
            ))}
          </select>
          <select
            className={inputClass}
            value={isActive}
            onChange={(event) => touch(setIsActive)(event.target.value)}
            aria-label="وضعیت"
          >
            <option value="">همه وضعیت‌ها</option>
            <option value="1">فعال</option>
            <option value="0">غیرفعال</option>
          </select>
          <select
            className={inputClass}
            value={hasOrders}
            onChange={(event) => touch(setHasOrders)(event.target.value)}
            aria-label="سفارش"
          >
            <option value="">با و بدون سفارش</option>
            <option value="yes">دارای سفارش</option>
            <option value="no">بدون سفارش</option>
          </select>
        </div>

        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <input
            className={inputClass}
            inputMode="numeric"
            placeholder="حداقل مجموع خرید (تومان)"
            value={minTotal}
            onChange={(event) => touch(setMinTotal)(event.target.value)}
          />
          <input
            className={inputClass}
            inputMode="numeric"
            placeholder="حداکثر مجموع خرید (تومان)"
            value={maxTotal}
            onChange={(event) => touch(setMaxTotal)(event.target.value)}
          />
          <JalaliDatePicker
            value={from}
            onChange={touch(setFrom)}
            placeholder="عضویت از تاریخ"
          />
          <JalaliDatePicker
            value={to}
            onChange={touch(setTo)}
            placeholder="عضویت تا تاریخ"
          />
        </div>

        <div className="flex flex-wrap items-center justify-between gap-3">
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={hasDebt}
              onChange={(event) => touch(setHasDebt)(event.target.checked)}
            />
            فقط بدهکاران
          </label>

          <div className="flex flex-wrap items-center gap-2">
            <select
              className={inputClass + " w-auto"}
              value={perPage}
              onChange={(event) => {
                setPerPage(Number(event.target.value));
                setPage(1);
              }}
              aria-label="تعداد در صفحه"
            >
              {[20, 50, 100].map((n) => (
                <option key={n} value={n}>
                  {toPersianDigits(n)} ردیف
                </option>
              ))}
            </select>
            <Button variant="ghost" size="sm" onClick={reset}>
              بازنشانی فیلترها
            </Button>
            <DownloadButton
              variant="secondary"
              size="sm"
              path="/admin/customers/export"
              query={customerQuery({ ...filters, page: undefined })}
              fallbackName="customers.xlsx"
            >
              خروجی اکسل
            </DownloadButton>
          </div>
        </div>
      </div>

      {customers.isError && <Alert tone="error">{errorMessage(customers.error)}</Alert>}

      {customers.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                {sortable("name", "نام")}
                <th className={th}>موبایل</th>
                <th className={th}>گروه</th>
                <th className={th}>درصد اعتبار</th>
                {sortable("orders_count", "تعداد سفارش")}
                {sortable("total_purchase", "مجموع خرید")}
                {sortable("last_order", "آخرین سفارش")}
                {sortable("created_at", "تاریخ عضویت")}
                <th className={th}>وضعیت</th>
                <th className={th} />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {rows.map((customer: CustomerRow) => (
                <tr key={customer.id}>
                  <td className={td}>
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => setOpenId(customer.id)}
                    >
                      <CustomerName name={customer.name} />
                    </Button>
                  </td>
                  <td className={td} data-numeric>
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => setOpenId(customer.id)}
                    >
                      <span dir="ltr">{toPersianDigits(customer.mobile)}</span>
                    </Button>
                  </td>
                  <td className={td}>{customer.group_name}</td>
                  <td className={td} data-numeric>
                    {formatBasisPoints(customer.credit_rate_bp)}
                  </td>
                  <td className={td} data-numeric>
                    {formatNumber(customer.orders_count)}
                  </td>
                  <td className={td} data-numeric>
                    <Money rial={customer.total_purchase_rial} />
                    {customer.outstanding_rial > 0 && (
                      <span className="block text-xs text-red-600">
                        بدهی: <Money rial={customer.outstanding_rial} />
                      </span>
                    )}
                  </td>
                  <td className={td} data-numeric>
                    {customer.last_order_at !== null
                      ? formatJalaliShort(customer.last_order_at)
                      : "—"}
                  </td>
                  <td className={td} data-numeric>
                    {formatJalaliShort(customer.created_at)}
                  </td>
                  <td className={td}>
                    {customer.is_active ? (
                      <Badge tone="success">فعال</Badge>
                    ) : (
                      <Badge tone="danger">غیرفعال</Badge>
                    )}
                  </td>
                  <td className={td}>
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => setOpenId(customer.id)}
                    >
                      {canEdit ? "ویرایش" : "دیدن"}
                    </Button>
                  </td>
                </tr>
              ))}

              {rows.length === 0 && (
                <tr>
                  <td colSpan={10} className="text-ink-muted px-4 py-8 text-center">
                    مشتری‌ای پیدا نشد.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      <Pagination
        page={Number(customers.data?.meta.page ?? 1)}
        lastPage={Number(customers.data?.meta.last_page ?? 1)}
        total={Number(customers.data?.meta.total ?? 0)}
        onChange={setPage}
      />

      {creating && (
        <NewCustomerModal
          onClose={() => setCreating(false)}
          onDone={(id) => {
            setCreating(false);
            setOpenId(id);
          }}
        />
      )}

      {openId !== null && (
        <CustomerDetailModal
          customerId={openId}
          canEdit={canEdit}
          groups={groups.data ?? []}
          onClose={() => setOpenId(null)}
        />
      )}
    </div>
  );
}
