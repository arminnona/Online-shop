"use client";

import { useEffect, useMemo, useState } from "react";

import { MediaManager } from "@/components/admin/media-manager";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { Field, inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import { useBrands, useDeleteBrand, useSaveBrand, type Brand } from "@/lib/api/catalog";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useUploadMediaTo } from "@/lib/api/media";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * برندها، کنار دسته‌ها و مشخصات: فهرست در ستون باریک، ویرایش در ستون پهن.
 *
 * همان چیدمان دسته‌هاست تا ادمین دو الگو یاد نگیرد. لوگو تصویر اصلیِ برند
 * است (همان `MediaManager` تصویر دسته). نام فارسی یکتاست؛ نام انگلیسی
 * برای جستجوی فروشگاه و ساختن نامک است.
 */
export function BrandsPanel({ canEdit }: { canEdit: boolean }) {
  const brands = useBrands();
  const [query, setQuery] = useState("");
  // null: برند تازه؛ undefined: هیچ‌کدام
  const [selectedId, setSelectedId] = useState<number | null | undefined>(undefined);

  const rows = useMemo(() => {
    const term = query.trim().toLowerCase();
    const all = brands.data ?? [];
    if (term === "") return all;
    return all.filter(
      (brand) =>
        brand.name.toLowerCase().includes(term) ||
        (brand.name_en ?? "").toLowerCase().includes(term),
    );
  }, [brands.data, query]);

  const selected =
    selectedId === undefined || selectedId === null
      ? null
      : ((brands.data ?? []).find((brand) => brand.id === selectedId) ?? null);

  if (brands.isLoading) return <LoadingBlock />;

  return (
    <div className="grid gap-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
      <section className="glass-card flex max-h-[70vh] flex-col overflow-hidden rounded-3xl">
        <div className="border-line space-y-2 border-b p-3">
          <div className="flex items-center gap-2">
            <input
              type="search"
              className={cn(inputClass, "h-10 flex-1")}
              placeholder="جستجوی برند (فارسی یا انگلیسی)"
              value={query}
              onChange={(event) => setQuery(event.target.value)}
            />
            {canEdit && (
              <Button size="sm" onClick={() => setSelectedId(null)}>
                برند تازه
              </Button>
            )}
          </div>
          <p className="text-ink-muted text-xs">
            {toPersianDigits((brands.data ?? []).length)} برند
          </p>
        </div>

        {brands.isError && (
          <Alert tone="error" className="m-3">
            {errorMessage(brands.error)}
          </Alert>
        )}

        <ul className="divide-line flex-1 divide-y overflow-y-auto">
          {rows.length === 0 && (
            <li className="text-ink-muted p-6 text-center text-sm">
              {query === "" ? "هنوز برندی ثبت نشده است." : "برندی با این نام نیست."}
            </li>
          )}

          {rows.map((brand) => {
            const on = brand.id === selectedId;
            return (
              <li key={brand.id}>
                <button
                  type="button"
                  onClick={() => setSelectedId(brand.id)}
                  className={cn(
                    "flex w-full items-center gap-3 px-3 py-2.5 text-start transition",
                    on ? "bg-brand-tint" : "hover:bg-page-tint",
                  )}
                >
                  <BrandLogo brand={brand} />
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-medium">
                      {brand.name}
                    </span>
                    {brand.name_en !== null && (
                      <span className="text-ink-muted block truncate text-xs" dir="ltr">
                        {brand.name_en}
                      </span>
                    )}
                  </span>
                  {!brand.is_active && <Badge>غیرفعال</Badge>}
                  <span className="text-ink-muted text-xs" data-numeric>
                    {toPersianDigits(brand.products_count)} کالا
                  </span>
                </button>
              </li>
            );
          })}
        </ul>
      </section>

      <div className="min-w-0">
        {selectedId === undefined ? (
          <Alert tone="info">
            یک برند را از فهرست انتخاب کنید{canEdit ? " یا «برند تازه» بسازید" : ""}.
          </Alert>
        ) : (
          <BrandEditor
            key={selectedId ?? "new"}
            brand={selected}
            canEdit={canEdit}
            onSaved={(brand) => setSelectedId(brand.id)}
            onDeleted={() => setSelectedId(undefined)}
          />
        )}
      </div>
    </div>
  );
}

function BrandLogo({ brand, size = "sm" }: { brand: Brand; size?: "sm" | "lg" }) {
  const box = size === "sm" ? "size-10 rounded-xl" : "size-16 rounded-2xl";

  return brand.logo !== null ? (
    // لوگوها کوچک‌اند و از سرور خودمان؛ next/image لازم نیست.
    // eslint-disable-next-line @next/next/no-img-element
    <img
      src={brand.logo.thumb_url}
      alt={brand.name}
      className={cn(box, "bg-surface ring-line shrink-0 object-contain p-1 ring-1")}
    />
  ) : (
    <span
      className={cn(
        box,
        "bg-page-tint text-ink-muted grid shrink-0 place-items-center font-bold",
        size === "lg" && "text-xl",
      )}
    >
      {brand.name.slice(0, 1)}
    </span>
  );
}

function BrandEditor({
  brand,
  canEdit,
  onSaved,
  onDeleted,
}: {
  brand: Brand | null;
  canEdit: boolean;
  onSaved: (brand: Brand) => void;
  onDeleted: () => void;
}) {
  const save = useSaveBrand(brand?.id ?? null);
  const remove = useDeleteBrand();
  const uploadDraft = useUploadMediaTo("brand");
  const [confirmRemove, setConfirmRemove] = useState(false);
  const [draft, setDraft] = useState<File[]>([]);
  const [saved, setSaved] = useState(false);

  const [name, setName] = useState(brand?.name ?? "");
  const [nameEn, setNameEn] = useState(brand?.name_en ?? "");
  const [slug, setSlug] = useState(brand?.slug ?? "");
  const [country, setCountry] = useState(brand?.country ?? "");
  const [description, setDescription] = useState(brand?.description ?? "");
  const [active, setActive] = useState(brand?.is_active ?? true);

  // پیام «ذخیره شد» کمی بعد می‌رود.
  useEffect(() => {
    if (!saved) return;
    const timer = window.setTimeout(() => setSaved(false), 2500);
    return () => window.clearTimeout(timer);
  }, [saved]);

  const submit = () =>
    save.mutate(
      {
        name,
        name_en: nameEn.trim() === "" ? null : nameEn,
        slug: slug.trim() === "" ? undefined : slug,
        country: country.trim() === "" ? null : country,
        description: description.trim() === "" ? null : description,
        is_active: active,
      },
      {
        onSuccess: ({ brand: savedBrand }) => {
          setSaved(true);
          if (draft.length > 0) {
            uploadDraft.mutate(
              { itemId: savedBrand.id, files: draft },
              { onSuccess: () => setDraft([]) },
            );
          }
          onSaved(savedBrand);
        },
      },
    );

  return (
    <section className="glass-card space-y-5 rounded-3xl p-5">
      <header className="flex flex-wrap items-center gap-3">
        {brand !== null && <BrandLogo brand={brand} size="lg" />}
        <div className="min-w-0 flex-1">
          <h2 className="text-lg font-bold">
            {brand === null ? "برند تازه" : brand.name}
          </h2>
          {brand !== null && (
            <p className="text-ink-muted text-xs">
              {toPersianDigits(brand.products_count)} کالا با این برند
              {brand.is_active && (
                <>
                  {" · "}
                  <a
                    href={`/brands/${brand.slug}`}
                    target="_blank"
                    rel="noreferrer"
                    className="text-brand-fg underline"
                  >
                    دیدن در فروشگاه
                  </a>
                </>
              )}
            </p>
          )}
        </div>
      </header>

      {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}

      <div className="grid gap-4 sm:grid-cols-2">
        <Field label="نام فارسی" required error={fieldError(save.error, "name")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              disabled={!canEdit}
              value={name}
              onChange={(event) => setName(event.target.value)}
            />
          )}
        </Field>

        <Field
          label="نام انگلیسی"
          hint="برای جستجو و ساختن نامک"
          error={fieldError(save.error, "name_en")}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              disabled={!canEdit}
              value={nameEn}
              onChange={(event) => setNameEn(event.target.value)}
            />
          )}
        </Field>

        <Field label="کشور" error={fieldError(save.error, "country")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              disabled={!canEdit}
              placeholder="مثلاً ژاپن"
              value={country}
              onChange={(event) => setCountry(event.target.value)}
            />
          )}
        </Field>

        <Field
          label="نامک (آدرس صفحه)"
          hint="خالی بماند، خودش ساخته می‌شود"
          error={fieldError(save.error, "slug")}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              disabled={!canEdit}
              value={slug}
              onChange={(event) => setSlug(event.target.value)}
            />
          )}
        </Field>
      </div>

      <Field label="توضیح کوتاه" error={fieldError(save.error, "description")}>
        {(props) => (
          <textarea
            {...props}
            rows={3}
            className={inputClass}
            disabled={!canEdit}
            value={description}
            onChange={(event) => setDescription(event.target.value)}
          />
        )}
      </Field>

      <label className="flex cursor-pointer items-center gap-2 text-sm">
        <input
          type="checkbox"
          className="size-4 accent-current"
          disabled={!canEdit}
          checked={active}
          onChange={(event) => setActive(event.target.checked)}
        />
        فعال (در فیلترها و صفحهٔ برند فروشگاه دیده می‌شود)
      </label>

      <MediaManager
        type="brand"
        itemId={brand?.id ?? null}
        draft={draft}
        onDraftChange={setDraft}
        title="لوگو (تصویر اصلی)"
      />

      {canEdit && (
        <div className="border-line flex flex-wrap items-center gap-2 border-t pt-4">
          <Button loading={save.isPending || uploadDraft.isPending} onClick={submit}>
            {brand === null ? "ساختن برند" : "ذخیره"}
          </Button>
          {saved && (
            <span className="cheque-pop text-xs font-medium text-emerald-700">
              ذخیره شد.
            </span>
          )}
          <span className="flex-1" />
          {brand !== null && (
            <Button variant="danger" onClick={() => setConfirmRemove(true)}>
              حذف برند
            </Button>
          )}
        </div>
      )}

      <ConfirmDialog
        open={confirmRemove && brand !== null}
        title="حذف برند"
        description={`برند «${brand?.name ?? ""}» حذف شود؟ ${
          (brand?.products_count ?? 0) > 0
            ? `برندِ ${toPersianDigits(brand?.products_count ?? 0)} کالا خالی می‌شود؛ خود کالاها می‌مانند.`
            : ""
        }`}
        confirmLabel="حذف"
        loading={remove.isPending}
        error={remove.error ?? undefined}
        onClose={() => setConfirmRemove(false)}
        onConfirm={() => {
          if (brand === null) return;
          remove.mutate(brand.id, {
            onSuccess: () => {
              setConfirmRemove(false);
              onDeleted();
            },
          });
        }}
      />
    </section>
  );
}
