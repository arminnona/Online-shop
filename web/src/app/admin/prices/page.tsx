"use client";

import { useState } from "react";

import { ExcelToolbar } from "@/components/admin/excel-toolbar";
import { PricingForm } from "@/components/admin/pricing-form";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  usePricingList,
  type PriceableType,
  type PricingFilters,
} from "@/lib/api/pricing";
import { useAuth } from "@/lib/auth";
import { formatNumber } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * فهرست قیمت‌ها و سقف‌ها.
 *
 * ستون «قیمت فروشگاه» قیمتی است که **مهمان** برای تعداد ۱ می‌بیند، با
 * برچسب منبعش. این عدد را نشان می‌دهیم و نه فقط قیمت پایه، چون سؤال
 * همیشگی ادمین همین است: «مشتری چند می‌بیند؟»
 *
 * @see docs/SPEC.md بخش ۶ و ۷ و ۸
 */
export default function PricesPage() {
  const { can } = useAuth();

  const [type, setType] = useState<PriceableType>("products");
  const [filters, setFilters] = useState<PricingFilters>({});
  const [searchText, setSearchText] = useState("");
  const [editing, setEditing] = useState<number | null>(null);

  const list = usePricingList({ ...filters, type });

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-brand text-2xl font-bold">قیمت‌ها و سقف‌ها</h1>
          <p className="text-ink-muted mt-1 text-sm">
            قیمت پایه، پله‌های گروهی، جشنواره و سقف خرید — همه در یک فرم برای هر کالا.
          </p>
        </div>

        <ExcelToolbar kind="prices" canImport={can("prices.edit")} />
      </header>

      {/* ─── نوع کالا ─── */}
      <div
        className="plain-surface inline-flex rounded-2xl p-1"
        role="tablist"
        aria-label="نوع کالا"
      >
        {(
          [
            ["products", "محصول‌ها"],
            ["packages", "پکیج‌ها"],
          ] as const
        ).map(([value, label]) => (
          <button
            key={value}
            type="button"
            role="tab"
            aria-selected={type === value}
            className={
              "rounded-xl px-4 py-1.5 text-sm font-medium transition " +
              (type === value
                ? "bg-brand-600 text-white"
                : "text-ink-muted hover:bg-page-tint")
            }
            onClick={() => {
              setType(value);
              setFilters((old) => ({ ...old, page: 1 }));
            }}
          >
            {label}
          </button>
        ))}
      </div>

      <form
        className="plain-surface grid gap-3 rounded-2xl p-4 sm:grid-cols-[minmax(0,1fr)_auto]"
        onSubmit={(event) => {
          event.preventDefault();
          setFilters((old) => ({
            ...old,
            search: searchText.trim() || undefined,
            page: 1,
          }));
        }}
      >
        <input
          className={inputClass}
          placeholder="جستجو در نام یا کد کالا"
          value={searchText}
          onChange={(event) => setSearchText(event.target.value)}
          aria-label="جستجو"
        />

        <Button type="submit" variant="secondary">
          جستجو
        </Button>
      </form>

      {list.isError && <Alert tone="error">{errorMessage(list.error)}</Alert>}

      {list.isLoading ? (
        <LoadingBlock />
      ) : (list.data?.rows ?? []).length === 0 ? (
        <Alert tone="info">کالایی با این شرط پیدا نشد.</Alert>
      ) : (
        <>
          <div className="plain-surface overflow-x-auto rounded-2xl">
            <table className="w-full text-sm">
              <thead className="bg-page-tint text-ink-muted text-xs">
                <tr>
                  <th className="px-4 py-3 text-start font-medium">نام</th>
                  <th className="px-4 py-3 text-start font-medium">کد</th>
                  <th className="px-4 py-3 text-start font-medium">قیمت پایه</th>
                  <th className="px-4 py-3 text-start font-medium">قیمت فروشگاه</th>
                  <th className="px-4 py-3 text-start font-medium">سقف اعتبار</th>
                  <th className="px-4 py-3 text-start font-medium">پله</th>
                  <th className="px-4 py-3 text-start font-medium">سقف</th>
                  <th className="px-4 py-3 text-start font-medium">جشنواره</th>
                  <th className="px-4 py-3" />
                </tr>
              </thead>

              <tbody className="divide-line divide-y">
                {(list.data?.rows ?? []).map((row) => (
                  <tr key={`${row.type}-${row.id}`} className="hover:bg-page-tint/50">
                    <td className="px-4 py-3 font-medium">{row.name}</td>

                    <td className="px-4 py-3" dir="ltr" data-numeric>
                      {row.sku}
                    </td>

                    <td className="px-4 py-3" data-numeric>
                      <Money rial={row.base_price_rial} />
                    </td>

                    <td className="px-4 py-3" data-numeric>
                      <span className="font-medium">
                        <Money rial={row.public_price_rial} />
                      </span>

                      {/* خط‌خوردگی فقط وقتی قیمت نهایی کمتر از پایه باشد. */}
                      {row.compare_at_rial !== null && (
                        <span className="text-ink-muted ms-2 text-xs line-through">
                          <Money rial={row.compare_at_rial} />
                        </span>
                      )}
                    </td>

                    <td className="px-4 py-3" data-numeric>
                      {row.credit_cap_per_unit_rial === null ? (
                        <span className="text-ink-muted">—</span>
                      ) : (
                        <Money rial={row.credit_cap_per_unit_rial} />
                      )}
                    </td>

                    <td className="px-4 py-3" data-numeric>
                      {row.tier_count === 0 ? (
                        <span className="text-ink-muted">—</span>
                      ) : (
                        formatNumber(row.tier_count)
                      )}
                    </td>

                    <td className="px-4 py-3" data-numeric>
                      {row.limit_count === 0 ? (
                        <span className="text-ink-muted">—</span>
                      ) : (
                        formatNumber(row.limit_count)
                      )}
                    </td>

                    <td className="px-4 py-3">
                      {row.has_festival ? (
                        <Badge tone="warning">دارد</Badge>
                      ) : (
                        <span className="text-ink-muted">—</span>
                      )}
                    </td>

                    <td className="px-4 py-3">
                      <span className="flex justify-end">
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setEditing(row.id)}
                        >
                          {can("prices.edit") ? "ویرایش" : "دیدن"}
                        </Button>
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <Pagination
            page={list.data?.meta.page ?? 1}
            lastPage={list.data?.meta.last_page ?? 1}
            total={list.data?.meta.total ?? 0}
            onChange={(page) => setFilters((old) => ({ ...old, page }))}
          />
        </>
      )}

      {editing !== null && (
        <PricingForm type={type} itemId={editing} onClose={() => setEditing(null)} />
      )}
    </div>
  );
}
