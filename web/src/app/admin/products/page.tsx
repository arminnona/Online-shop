"use client";

import { useState } from "react";

import { BulkEditForm } from "@/components/admin/bulk-edit-form";
import { ExcelToolbar } from "@/components/admin/excel-toolbar";
import { Thumb } from "@/components/admin/thumb";
import { ProductForm } from "@/components/admin/product-form";
import { Pagination } from "@/components/ui/pagination";
import { Alert } from "@/components/ui/alert";
import { Badge, statusTone } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  useArchiveProduct,
  useCategories,
  useChangeProductStatus,
  useProducts,
  type ItemStatus,
  type Product,
  type ProductFilters,
} from "@/lib/api/catalog";
import { useAuth } from "@/lib/auth";

import { Money } from "@/components/ui/money";
/**
 * فهرست محصولات، با جستجو و فیلتر دسته و وضعیت.
 *
 * جستجو «ی/ي» و «ک/ك» و اعداد فارسی را یکسان می‌کند — این کار سمت
 * سرور انجام می‌شود، پس همان قاعده روی داده ذخیره‌شده هم اعمال است.
 *
 * @see docs/SPEC.md بخش ۴ و ۱۸
 */
export default function ProductsPage() {
  const { can } = useAuth();
  const canEdit = can("catalog.edit");

  const [filters, setFilters] = useState<ProductFilters>({});
  const [searchText, setSearchText] = useState("");
  // `?edit=<id>`: جستجوی سراسری مستقیم همین محصول را برای ویرایش باز می‌کند.
  const [editingId, setEditingId] = useState<number | null | undefined>(() => {
    if (typeof window === "undefined") return undefined;
    const raw = Number(new URLSearchParams(window.location.search).get("edit"));

    return Number.isInteger(raw) && raw > 0 ? raw : undefined;
  });

  /*
   | انتخاب برای ویرایش گروهی.
   |
   | با عوض شدن فیلتر یا صفحه پاک می‌شود: ردیفی که دیده نمی‌شود نباید
   | در عملیات بعدی شرکت کند، و ادمین هم خبر ندارد که هنوز انتخاب است.
   */
  const [selected, setSelected] = useState<number[]>([]);
  const [bulkOpen, setBulkOpen] = useState(false);

  const changeFilters = (next: (old: ProductFilters) => ProductFilters) => {
    setSelected([]);
    setFilters(next);
  };

  const categories = useCategories();
  const products = useProducts(filters);
  const archive = useArchiveProduct();
  const [archiveTarget, setArchiveTarget] = useState<Product | null>(null);
  const changeStatus = useChangeProductStatus();

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-brand text-2xl font-bold">محصول‌ها</h1>
          <p className="text-ink-muted mt-1 text-sm">
            بایگانی‌شده‌ها به‌صورت پیش‌فرض نشان داده نمی‌شوند.
          </p>
        </div>

        <ExcelToolbar kind="products" canImport={canEdit} />

        {canEdit && <Button onClick={() => setEditingId(null)}>محصول تازه</Button>}
      </header>

      <form
        className="plain-surface grid gap-3 rounded-2xl p-4 sm:grid-cols-[minmax(0,1fr)_12rem_10rem_auto]"
        onSubmit={(event) => {
          event.preventDefault();
          changeFilters((old) => ({
            ...old,
            q: searchText.trim() || undefined,
            page: 1,
          }));
        }}
      >
        <input
          className={inputClass}
          placeholder="جستجو در نام، کد کالا، کد IRC یا برند"
          value={searchText}
          onChange={(event) => setSearchText(event.target.value)}
          aria-label="جستجو"
        />

        <select
          className={inputClass}
          value={filters.category_id ?? ""}
          onChange={(event) =>
            changeFilters((old) => ({
              ...old,
              category_id:
                event.target.value === "" ? undefined : Number(event.target.value),
              page: 1,
            }))
          }
          aria-label="دسته"
        >
          <option value="">همه دسته‌ها</option>
          {(categories.data ?? []).map((row) => (
            <option key={row.id} value={row.id}>
              {row.name}
            </option>
          ))}
        </select>

        <select
          className={inputClass}
          value={filters.status ?? ""}
          onChange={(event) =>
            changeFilters((old) => ({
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

      {products.isError && <Alert tone="error">{errorMessage(products.error)}</Alert>}
      {changeStatus.isError && (
        <Alert tone="error">{errorMessage(changeStatus.error)}</Alert>
      )}

      {products.isLoading ? (
        <LoadingBlock />
      ) : (products.data?.rows ?? []).length === 0 ? (
        <Alert tone="info">محصولی با این شرط پیدا نشد.</Alert>
      ) : (
        <>
          {canEdit && selected.length > 0 && (
            <div className="plain-surface flex flex-wrap items-center gap-3 rounded-2xl p-3">
              <span className="text-sm font-medium">
                {selected.length} محصول انتخاب شده
              </span>

              <Button size="sm" onClick={() => setBulkOpen(true)}>
                ویرایش گروهی
              </Button>

              <Button variant="ghost" size="sm" onClick={() => setSelected([])}>
                لغو انتخاب
              </Button>
            </div>
          )}

          <ProductTable
            rows={products.data?.rows ?? []}
            canEdit={canEdit}
            selected={selected}
            onSelectedChange={setSelected}
            canDelete={can("catalog.delete")}
            archivingId={archive.isPending ? archive.variables : null}
            changingStatusId={changeStatus.isPending ? changeStatus.variables.id : null}
            onEdit={setEditingId}
            onArchive={(id) =>
              setArchiveTarget(
                (products.data?.rows ?? []).find((one) => one.id === id) ?? null,
              )
            }
            onChangeStatus={(id, status) => changeStatus.mutate({ id, status })}
          />

          <Pagination
            page={products.data?.meta.page ?? 1}
            lastPage={products.data?.meta.last_page ?? 1}
            total={products.data?.meta.total ?? 0}
            onChange={(page) => changeFilters((old) => ({ ...old, page }))}
          />
        </>
      )}

      {editingId !== undefined && (
        <ProductForm productId={editingId} onClose={() => setEditingId(undefined)} />
      )}

      <ConfirmDialog
        open={archiveTarget !== null}
        title="بایگانی محصول"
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

      {bulkOpen && (
        <BulkEditForm
          ids={selected}
          onClose={() => setBulkOpen(false)}
          onDone={() => {
            setBulkOpen(false);
            setSelected([]);
          }}
        />
      )}
    </div>
  );
}

function ProductTable({
  rows,
  canEdit,
  selected,
  onSelectedChange,
  canDelete,
  archivingId,
  changingStatusId,
  onEdit,
  onArchive,
  onChangeStatus,
}: {
  rows: Product[];
  canEdit: boolean;
  selected: number[];
  onSelectedChange: (ids: number[]) => void;
  canDelete: boolean;
  archivingId: number | null;
  changingStatusId: number | null;
  onEdit: (id: number) => void;
  onArchive: (id: number) => void;
  onChangeStatus: (id: number, status: ItemStatus) => void;
}) {
  const allOnPage = rows.every((row) => selected.includes(row.id));

  return (
    <div className="plain-surface overflow-x-auto rounded-2xl">
      <table className="w-full text-sm">
        <thead className="bg-page-tint text-ink-muted text-xs">
          <tr>
            {canEdit && (
              <th className="w-10 ps-4">
                {/* انتخاب همه، فقط همین صفحه — نه همه نتایج فیلتر. */}
                <input
                  type="checkbox"
                  aria-label="انتخاب همه ردیف‌های این صفحه"
                  className="size-4 accent-current"
                  checked={allOnPage && rows.length > 0}
                  onChange={(event) =>
                    onSelectedChange(
                      event.target.checked ? rows.map((row) => row.id) : [],
                    )
                  }
                />
              </th>
            )}
            <th className="px-4 py-3 text-start font-medium">
              <span className="sr-only">تصویر</span>
            </th>
            <th className="px-4 py-3 text-start font-medium">نام</th>
            <th className="px-4 py-3 text-start font-medium">کد کالا</th>
            <th className="px-4 py-3 text-start font-medium">دسته</th>
            <th className="px-4 py-3 text-start font-medium">قیمت پایه</th>
            <th className="px-4 py-3 text-start font-medium">واحد</th>
            <th className="px-4 py-3 text-start font-medium">وضعیت</th>
            <th className="px-4 py-3" />
          </tr>
        </thead>

        <tbody className="divide-line divide-y">
          {rows.map((row) => (
            <tr key={row.id} className="hover:bg-page-tint/50">
              {canEdit && (
                <td className="ps-4">
                  <input
                    type="checkbox"
                    aria-label={`انتخاب ${row.name}`}
                    className="size-4 accent-current"
                    checked={selected.includes(row.id)}
                    onChange={(event) =>
                      onSelectedChange(
                        event.target.checked
                          ? [...selected, row.id]
                          : selected.filter((id) => id !== row.id),
                      )
                    }
                  />
                </td>
              )}
              <td className="py-3 ps-4">
                <Thumb image={row.primary_image} name={row.name} />
              </td>
              <td className="px-4 py-3">
                <span className="font-medium">{row.name}</span>
                {row.is_tax_exempt && (
                  <Badge tone="neutral" className="ms-2">
                    معاف از مالیات
                  </Badge>
                )}
              </td>
              <td className="px-4 py-3" dir="ltr" data-numeric>
                {row.sku}
              </td>
              <td className="text-ink-muted px-4 py-3">{row.category_name ?? "—"}</td>
              <td className="px-4 py-3" data-numeric>
                <Money rial={row.base_price_rial} />
              </td>
              <td className="text-ink-muted px-4 py-3">{row.unit_name ?? "—"}</td>
              <td className="px-4 py-3">
                {/*
                  فیلد «وضعیت» از فرم برداشته شد (فرم فقط پیش‌نویس یا
                  انتشار دارد)، پس تغییر بعدی وضعیت همین‌جا انجام می‌شود —
                  یک کلیک، بدون باز کردن فرم.
                */}
                {canEdit ? (
                  <select
                    className="bg-surface border-line rounded-lg border px-2 py-1 text-xs"
                    aria-label={`وضعیت ${row.name}`}
                    value={row.status}
                    disabled={changingStatusId === row.id}
                    onChange={(event) =>
                      onChangeStatus(row.id, event.target.value as ItemStatus)
                    }
                  >
                    <option value="draft">پیش‌نویس</option>
                    <option value="active">فعال</option>
                    <option value="hidden">مخفی</option>
                    <option value="archived">بایگانی</option>
                  </select>
                ) : (
                  <Badge tone={statusTone(row.status)}>{row.status_label}</Badge>
                )}
              </td>
              <td className="px-4 py-3">
                <span className="flex justify-end gap-1">
                  {canEdit && (
                    <Button variant="ghost" size="sm" onClick={() => onEdit(row.id)}>
                      ویرایش
                    </Button>
                  )}
                  {canDelete && row.status !== "archived" && (
                    <Button
                      variant="ghost"
                      size="sm"
                      loading={archivingId === row.id}
                      // حذف نداریم: فاکتورهای قبلی به محصول ارجاع دارند.
                      onClick={() => onArchive(row.id)}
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
  );
}
