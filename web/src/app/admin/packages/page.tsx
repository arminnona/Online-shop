"use client";

import { useState } from "react";

import { Thumb } from "@/components/admin/thumb";
import { PackageForm } from "@/components/admin/package-form";
import { Alert } from "@/components/ui/alert";
import { Badge, statusTone } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { inputClass } from "@/components/ui/field";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  useArchivePackage,
  usePackages,
  type ItemStatus,
  type PackageFilters,
} from "@/lib/api/catalog";
import { useAuth } from "@/lib/auth";
import { formatNumber } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * فهرست پکیج‌ها.
 *
 * ستون ظرفیت از موجودی آزاد اجزا حساب می‌شود و در دیتابیس ذخیره نیست،
 * پس هر بار که صفحه باز شود عدد تازه است.
 *
 * @see docs/SPEC.md بخش ۵ — docs/ACCOUNTING.md بخش ۲
 */
export default function PackagesPage() {
  const { can } = useAuth();
  const canEdit = can("catalog.edit");

  const [filters, setFilters] = useState<PackageFilters>({});
  const [searchText, setSearchText] = useState("");
  const [editingId, setEditingId] = useState<number | null | undefined>(undefined);

  const packages = usePackages(filters);
  const archive = useArchivePackage();
  const [archiveTarget, setArchiveTarget] = useState<{ id: number; name: string } | null>(
    null,
  );

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-brand text-2xl font-bold">پکیج‌ها</h1>
          <p className="text-ink-muted mt-1 text-sm">
            ظرفیت هر پکیج لحظه‌ای از موجودی آزاد اجزا حساب می‌شود.
          </p>
        </div>

        {canEdit && <Button onClick={() => setEditingId(null)}>پکیج تازه</Button>}
      </header>

      <form
        className="plain-surface grid gap-3 rounded-2xl p-4 sm:grid-cols-[minmax(0,1fr)_10rem_auto]"
        onSubmit={(event) => {
          event.preventDefault();
          setFilters((old) => ({ ...old, q: searchText.trim() || undefined, page: 1 }));
        }}
      >
        <input
          className={inputClass}
          placeholder="جستجو در نام پکیج"
          value={searchText}
          onChange={(event) => setSearchText(event.target.value)}
          aria-label="جستجو"
        />

        <select
          className={inputClass}
          value={filters.status ?? ""}
          onChange={(event) =>
            setFilters((old) => ({
              ...old,
              status:
                event.target.value === ""
                  ? undefined
                  : (event.target.value as ItemStatus),
              page: 1,
            }))
          }
          aria-label="وضعیت"
        >
          <option value="">به‌جز بایگانی</option>
          <option value="draft">پیش‌نویس</option>
          <option value="active">فعال</option>
          <option value="hidden">مخفی</option>
          <option value="archived">بایگانی</option>
        </select>

        <Button type="submit" variant="secondary">
          جستجو
        </Button>
      </form>

      {packages.isError && <Alert tone="error">{errorMessage(packages.error)}</Alert>}
      {archive.isError && <Alert tone="error">{errorMessage(archive.error)}</Alert>}

      {packages.isLoading ? (
        <LoadingBlock />
      ) : (packages.data?.rows ?? []).length === 0 ? (
        <Alert tone="info">پکیجی با این شرط پیدا نشد.</Alert>
      ) : (
        <>
          <div className="plain-surface overflow-x-auto rounded-2xl">
            <table className="w-full text-sm">
              <thead className="bg-page-tint text-ink-muted text-xs">
                <tr>
                  <th className="px-4 py-3 text-start font-medium">
                    <span className="sr-only">تصویر</span>
                  </th>
                  <th className="px-4 py-3 text-start font-medium">نام</th>
                  <th className="px-4 py-3 text-start font-medium">کد</th>
                  <th className="px-4 py-3 text-start font-medium">اجزا</th>
                  <th className="px-4 py-3 text-start font-medium">قیمت</th>
                  <th className="px-4 py-3 text-start font-medium">ظرفیت</th>
                  <th className="px-4 py-3 text-start font-medium">سهم اجزا</th>
                  <th className="px-4 py-3 text-start font-medium">وضعیت</th>
                  <th className="px-4 py-3" />
                </tr>
              </thead>

              <tbody className="divide-line divide-y">
                {(packages.data?.rows ?? []).map((row) => (
                  <tr key={row.id} className="hover:bg-page-tint/50">
                    <td className="py-3 ps-4">
                      <Thumb image={row.primary_image} name={row.name} />
                    </td>
                    <td className="px-4 py-3 font-medium">{row.name}</td>
                    <td className="px-4 py-3" dir="ltr" data-numeric>
                      {row.sku}
                    </td>
                    <td className="text-ink-muted px-4 py-3">
                      {(row.items ?? []).length === 0
                        ? "—"
                        : (row.items ?? [])
                            .map(
                              (item) =>
                                `${item.product_name ?? "؟"} × ${formatNumber(item.qty)}`,
                            )
                            .join(" + ")}
                    </td>
                    <td className="px-4 py-3" data-numeric>
                      <Money rial={row.base_price_rial} />
                    </td>
                    <td className="px-4 py-3" data-numeric>
                      {/* ظرفیت صفر یعنی ناموجود، که باید به چشم بیاید. */}
                      {(row.capacity ?? 0) === 0 ? (
                        <Badge tone="danger">ناموجود</Badge>
                      ) : (
                        <Badge tone="success">{formatNumber(row.capacity ?? 0)}</Badge>
                      )}
                    </td>
                    <td className="text-ink-muted px-4 py-3">{row.share_mode_label}</td>
                    <td className="px-4 py-3">
                      <Badge tone={statusTone(row.status)}>{row.status_label}</Badge>
                    </td>
                    <td className="px-4 py-3">
                      <span className="flex justify-end gap-1">
                        {canEdit && (
                          <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => setEditingId(row.id)}
                          >
                            ویرایش
                          </Button>
                        )}
                        {can("catalog.delete") && row.status !== "archived" && (
                          <Button
                            variant="ghost"
                            size="sm"
                            loading={archive.isPending && archive.variables === row.id}
                            onClick={() =>
                              setArchiveTarget({ id: row.id, name: row.name })
                            }
                          >
                            بایگانی
                          </Button>
                        )}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <Pagination
            page={packages.data?.meta.page ?? 1}
            lastPage={packages.data?.meta.last_page ?? 1}
            total={packages.data?.meta.total ?? 0}
            onChange={(page) => setFilters((old) => ({ ...old, page }))}
          />
        </>
      )}

      <ConfirmDialog
        open={archiveTarget !== null}
        title="بایگانی پکیج"
        description={`«${archiveTarget?.name ?? ""}» بایگانی شود؟ از فروشگاه برداشته می‌شود.`}
        confirmLabel="بایگانی"
        loading={archive.isPending}
        error={archive.error ?? undefined}
        onClose={() => setArchiveTarget(null)}
        onConfirm={() => {
          if (archiveTarget === null) return;
          archive.mutate(archiveTarget.id, { onSuccess: () => setArchiveTarget(null) });
        }}
      />

      {editingId !== undefined && (
        <PackageForm packageId={editingId} onClose={() => setEditingId(undefined)} />
      )}
    </div>
  );
}
