"use client";

import { useState } from "react";

import { NewCustomerModal } from "@/components/admin/new-customer-modal";
import { IconSearch } from "@/components/shop/icons";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/lib/auth";
import { inputClass } from "@/components/ui/field";
import { Spinner } from "@/components/ui/spinner";
import { useDeskCustomerSearch } from "@/lib/api/order-desk";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";
import { useDebouncedValue } from "@/lib/use-debounced-value";

/**
 * انتخاب مشتری با نام یا موبایل.
 *
 * بعد از انتخاب، صفحه روی همان مشتری کار می‌کند؛ اگر سبدی از او مانده باشد
 * خودش بالا می‌آید.
 */
export function CustomerPicker({ onPick }: { onPick: (customerId: number) => void }) {
  const { can } = useAuth();
  const [creating, setCreating] = useState(false);
  const [term, setTerm] = useState("");
  const debounced = useDebouncedValue(toEnglishDigits(term));
  const hits = useDeskCustomerSearch(debounced);

  return (
    <div className="plain-surface space-y-3 rounded-2xl p-4 sm:p-5">
      <div>
        <h2 className="text-base font-semibold">مشتری را انتخاب کنید</h2>
        <p className="text-ink-muted mt-1 text-sm">
          نام یا شمارهٔ موبایل را بنویسید. اگر مشتری سبد نیمه‌کاره یا سفارش ناتمام داشته
          باشد، همان‌جا ادامه می‌دهید.
        </p>
      </div>

      <div className="relative">
        <IconSearch className="text-ink-muted pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2" />
        <input
          autoFocus
          value={term}
          onChange={(event) => setTerm(event.target.value)}
          placeholder="مثلاً ۰۹۱۲… یا نام مشتری"
          className={`${inputClass} ps-9`}
          aria-label="جستجوی مشتری"
        />
      </div>

      {can("customers.edit") && (
        <div>
          <Button variant="secondary" size="sm" onClick={() => setCreating(true)}>
            + مشتری جدید
          </Button>
        </div>
      )}

      {creating && (
        <NewCustomerModal
          onClose={() => setCreating(false)}
          onDone={(id) => {
            setCreating(false);
            onPick(id);
          }}
        />
      )}

      {hits.isFetching && <Spinner className="text-ink-muted text-sm" />}

      {debounced.trim().length >= 2 &&
        !hits.isFetching &&
        (hits.data?.length ?? 0) === 0 && (
          <p className="text-ink-muted text-sm">مشتری‌ای پیدا نشد.</p>
        )}

      <ul className="divide-line divide-y">
        {(hits.data ?? []).map((customer) => (
          <li key={customer.id}>
            <button
              type="button"
              onClick={() => onPick(customer.id)}
              className="hover:bg-page-tint flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-start"
            >
              <span className="font-medium">{customer.name}</span>
              <span className="text-ink-muted text-sm">
                <span dir="ltr">{toPersianDigits(customer.mobile)}</span>
                {" · "}
                {customer.group_name}
              </span>
            </button>
          </li>
        ))}
      </ul>
    </div>
  );
}
