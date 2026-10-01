"use client";

import { useMemo, useState } from "react";

import { MediaManager } from "@/components/admin/media-manager";
import { NotesEditor, type ItemNote } from "@/components/admin/notes-editor";
import { VisibleGroups } from "@/components/admin/visible-groups";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { MoneyInput } from "@/components/ui/money-input";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useUploadMediaTo } from "@/lib/api/media";
import {
  usePackage,
  usePackageFormOptions,
  useProducts,
  useSavePackage,
  type ItemStatus,
  type Package,
  type SharePreviewRow,
} from "@/lib/api/catalog";
import { formatNumber, formatToman, toEnglishDigits } from "@/lib/format";

/**
 * فرم پکیج: اجزا، قیمت و روش سهم.
 *
 * در روش دستی، جمع درصد سهم‌ها باید دقیقاً ۱۰۰٪ باشد و فرم همان‌جا جمع
 * فعلی را نشان می‌دهد؛ سرور هم همین را بررسی می‌کند.
 *
 * @see docs/SPEC.md بخش ۵ — docs/ACCOUNTING.md بخش ۳
 */

/** ۱۰۰٪ به واحد صدم درصد. */
const FULL_SHARE_BP = 10_000;

interface ItemRow {
  product_id: number;
  product_name: string;
  qty: string;
  manual_share_bp: string;
}

/**
 * فرم را تا رسیدن داده پکیج نمی‌سازد، تا state از همان داده مقدار
 * اولیه بگیرد و لازم نباشد با useEffect پر شود.
 */
export function PackageForm({
  packageId,
  onClose,
}: {
  packageId: number | null;
  onClose: () => void;
}) {
  const existing = usePackage(packageId);

  if (packageId !== null && existing.data === undefined) {
    return (
      <Modal open size="xl" title="پکیج" onClose={onClose}>
        {existing.isError ? (
          <Alert tone="error">{errorMessage(existing.error)}</Alert>
        ) : (
          <LoadingBlock />
        )}
      </Modal>
    );
  }

  return (
    <PackageFormFields packageId={packageId} loaded={existing.data} onClose={onClose} />
  );
}

function PackageFormFields({
  packageId,
  loaded,
  onClose,
}: {
  packageId: number | null;
  loaded:
    { package: Package; capacity: number; share_preview: SharePreviewRow[] } | undefined;
  onClose: () => void;
}) {
  const options = usePackageFormOptions();
  const save = useSavePackage(packageId);

  const row = loaded?.package;

  const [name, setName] = useState(row?.name ?? "");
  const [description, setDescription] = useState(row?.description ?? "");
  const [basePriceRial, setBasePriceRial] = useState<number | null>(
    row?.base_price_rial ?? null,
  );
  const [notes, setNotes] = useState<ItemNote[]>(row?.notes ?? []);
  const [shareMode, setShareMode] = useState<"auto" | "manual">(
    row?.share_mode ?? "auto",
  );
  const [visibleGroupIds, setVisibleGroupIds] = useState<number[]>(
    row?.visible_group_ids ?? [],
  );

  /*
   | تصویرهای پکیج تازه تا لحظه ذخیره در مرورگر می‌مانند؛ دلیلش همان
   | است که در فرم محصول نوشته شده — آپلود به شناسه نیاز دارد.
   */
  const [draft, setDraft] = useState<File[]>([]);
  const uploadDraft = useUploadMediaTo("package");
  const [items, setItems] = useState<ItemRow[]>(
    (row?.items ?? []).map((item) => ({
      product_id: item.product_id,
      product_name: item.product_name ?? "؟",
      qty: String(item.qty),
      manual_share_bp:
        item.manual_share_bp === null ? "" : String(item.manual_share_bp / 100),
    })),
  );

  const shareSumBp = useMemo(
    () =>
      items.reduce(
        (total, item) =>
          total + Math.round(Number(toEnglishDigits(item.manual_share_bp) || 0) * 100),
        0,
      ),
    [items],
  );

  /*
   | سهم دستی باید دقیقاً ۱۰۰٪ باشد تا پکیج **منتشر** شود. برای
   | پیش‌نویس اشکالی ندارد، و چون فیلد وضعیت از فرم برداشته شد، این
   | شرط فقط روی دکمه «ذخیره و انتشار» می‌نشیند.
   */
  const sharesInvalid = shareMode === "manual" && shareSumBp !== FULL_SHARE_BP;

  const submit = (nextStatus: ItemStatus) => {
    save.mutate(
      {
        name,
        description: description === "" ? null : description,
        status: nextStatus,
        base_price_rial: basePriceRial,
        share_mode: shareMode,
        notes: notes.filter((note) => note.title.trim() !== ""),

        // فهرست خالی یعنی «همه گروه‌ها».
        visible_group_ids: visibleGroupIds,

        // کد پکیج خودکار ساخته می‌شود و سقف اعتبار در «قیمت‌ها و
        // سقف‌ها» تنظیم می‌شود — فرم هیچ‌کدام را نمی‌پرسد.
        items: items.map((item) => ({
          product_id: item.product_id,
          qty: Number(toEnglishDigits(item.qty) || 0),
          manual_share_bp:
            shareMode === "manual" && item.manual_share_bp !== ""
              ? Math.round(Number(toEnglishDigits(item.manual_share_bp)) * 100)
              : undefined,
        })),
      },
      {
        onSuccess: async ({ package: saved }) => {
          if (packageId === null && draft.length > 0) {
            try {
              await uploadDraft.mutateAsync({ itemId: saved.id, files: draft });
            } catch {
              return;
            }
          }

          onClose();
        },
      },
    );
  };

  return (
    <Modal
      open
      size="xl"
      title={packageId === null ? "پکیج تازه" : `ویرایش «${name}»`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>
          <Button
            variant="secondary"
            loading={save.isPending || uploadDraft.isPending}
            onClick={() => submit("draft")}
          >
            ذخیره پیش‌نویس
          </Button>
          <Button
            loading={save.isPending || uploadDraft.isPending}
            disabled={name.trim() === "" || sharesInvalid}
            onClick={() => submit("active")}
          >
            ذخیره و انتشار
          </Button>
        </>
      }
    >
      <div className="space-y-5">
        {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}

        {uploadDraft.isError && (
          <Alert tone="error">
            پکیج ذخیره شد ولی تصویرها فرستاده نشدند: {errorMessage(uploadDraft.error)}
          </Alert>
        )}

        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="نام پکیج" required error={fieldError(save.error, "name")}>
            {(props) => (
              <input
                {...props}
                className={inputClass}
                value={name}
                onChange={(event) => setName(event.target.value)}
                autoFocus
              />
            )}
          </Field>
        </div>

        <Field label="توضیح" error={fieldError(save.error, "description")}>
          {(props) => (
            <textarea
              {...props}
              rows={3}
              className={inputClass}
              value={description}
              onChange={(event) => setDescription(event.target.value)}
            />
          )}
        </Field>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field
            label="قیمت پکیج"
            required
            hint="شامل مالیات."
            error={fieldError(save.error, "base_price_rial")}
          >
            {(props) => (
              <MoneyInput
                {...props}
                valueRial={basePriceRial}
                onChangeRial={setBasePriceRial}
              />
            )}
          </Field>
        </div>

        <Field
          label="روش سهم اجزا از قیمت"
          hint="خودکار: به نسبت قیمت پایه هر جزء × تعدادش."
          error={fieldError(save.error, "share_mode")}
        >
          {(props) => (
            <select
              {...props}
              className={inputClass}
              value={shareMode}
              onChange={(event) => setShareMode(event.target.value as "auto" | "manual")}
            >
              {(options.data?.share_modes ?? []).map((row) => (
                <option key={row.value} value={row.value}>
                  {row.label}
                </option>
              ))}
            </select>
          )}
        </Field>

        <ItemsEditor
          items={items}
          shareMode={shareMode}
          shareSumBp={shareSumBp}
          error={save.error}
          onChange={setItems}
        />

        <NotesEditor notes={notes} error={save.error} onChange={setNotes} />

        <VisibleGroups
          groups={options.data?.customer_groups ?? []}
          selected={visibleGroupIds}
          onChange={setVisibleGroupIds}
        />

        <MediaManager
          type="package"
          itemId={packageId}
          draft={draft}
          onDraftChange={setDraft}
        />

        {loaded !== undefined && (
          <CapacityAndPreview
            capacity={loaded.capacity}
            preview={loaded.share_preview}
            items={loaded.package.items ?? []}
          />
        )}

        <Alert tone="info">
          کد پکیج خودکار ساخته می‌شود. سقف اعتبار، قیمت گروهی و سقف خرید در «قیمت‌ها و
          سقف‌ها» تنظیم می‌شوند.
        </Alert>
      </div>
    </Modal>
  );
}

function ItemsEditor({
  items,
  shareMode,
  shareSumBp,
  error,
  onChange,
}: {
  items: ItemRow[];
  shareMode: "auto" | "manual";
  shareSumBp: number;
  error: unknown;
  onChange: (items: ItemRow[]) => void;
}) {
  const [search, setSearch] = useState("");
  const chosenIds = items.map((item) => item.product_id);

  // فقط وقتی جستجو می‌شود که کاربر چیزی تایپ کرده باشد، تا فهرست کل
  // محصولات بی‌دلیل کشیده نشود.
  const products = useProducts(search.trim() === "" ? {} : { q: search.trim() });

  return (
    <section className="plain-surface rounded-2xl p-4">
      <header className="flex flex-wrap items-center gap-2">
        <h3 className="min-w-0 flex-1 font-semibold">اجزای پکیج</h3>

        {shareMode === "manual" && (
          <Badge tone={shareSumBp === 10_000 ? "success" : "danger"}>
            جمع سهم‌ها: {formatNumber(Math.round(shareSumBp / 100))}٪
          </Badge>
        )}
      </header>

      {fieldError(error, "items") !== undefined && (
        <Alert tone="error" className="mt-3">
          {fieldError(error, "items")}
        </Alert>
      )}

      {items.length === 0 ? (
        <p className="text-ink-muted mt-3 text-sm">
          هنوز جزئی اضافه نشده است. پکیج فعال باید حداقل یک جزء داشته باشد.
        </p>
      ) : (
        <ul className="divide-line mt-3 divide-y">
          {items.map((item, index) => (
            <li key={item.product_id} className="flex flex-wrap items-end gap-3 py-3">
              <span className="min-w-0 flex-1 text-sm font-medium">
                {item.product_name}
              </span>

              <Field label="تعداد" className="w-24">
                {(props) => (
                  <input
                    {...props}
                    className={inputClass}
                    dir="ltr"
                    inputMode="numeric"
                    value={item.qty}
                    onChange={(event) =>
                      onChange(
                        items.map((row, i) =>
                          i === index ? { ...row, qty: event.target.value } : row,
                        ),
                      )
                    }
                  />
                )}
              </Field>

              {shareMode === "manual" && (
                <Field
                  label="سهم (٪)"
                  className="w-24"
                  error={fieldError(error, `items.${index}.manual_share_bp`)}
                >
                  {(props) => (
                    <input
                      {...props}
                      className={inputClass}
                      dir="ltr"
                      inputMode="decimal"
                      value={item.manual_share_bp}
                      onChange={(event) =>
                        onChange(
                          items.map((row, i) =>
                            i === index
                              ? { ...row, manual_share_bp: event.target.value }
                              : row,
                          ),
                        )
                      }
                    />
                  )}
                </Field>
              )}

              <Button
                variant="ghost"
                size="sm"
                onClick={() => onChange(items.filter((_, i) => i !== index))}
              >
                حذف
              </Button>
            </li>
          ))}
        </ul>
      )}

      <div className="border-line mt-4 border-t pt-4">
        <Field label="افزودن محصول" hint="نام یا کد کالا را بنویسید.">
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={search}
              onChange={(event) => setSearch(event.target.value)}
            />
          )}
        </Field>

        {search.trim() !== "" && (
          <ul className="mt-2 max-h-48 overflow-y-auto text-sm">
            {(products.data?.rows ?? [])
              .filter((row) => !chosenIds.includes(row.id))
              .map((row) => (
                <li key={row.id}>
                  <button
                    type="button"
                    className="hover:bg-page-tint flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-start"
                    onClick={() => {
                      onChange([
                        ...items,
                        {
                          product_id: row.id,
                          product_name: row.name,
                          qty: "1",
                          manual_share_bp: "",
                        },
                      ]);
                      setSearch("");
                    }}
                  >
                    <span className="min-w-0 flex-1 truncate">{row.name}</span>
                    <span className="text-ink-muted text-xs" dir="ltr">
                      {row.sku}
                    </span>
                    <span className="text-ink-muted text-xs" data-numeric>
                      {formatToman(row.base_price_rial)}
                    </span>
                  </button>
                </li>
              ))}
          </ul>
        )}
      </div>
    </section>
  );
}

function CapacityAndPreview({
  capacity,
  preview,
  items,
}: {
  capacity: number;
  preview: {
    product_id: number;
    gross_rial: number;
    net_rial: number;
    vat_rial: number;
  }[];
  items: { product_id: number; product_name: string | null }[];
}) {
  const nameOf = (productId: number) =>
    items.find((item) => item.product_id === productId)?.product_name ?? "؟";

  return (
    <section className="plain-surface rounded-2xl p-4">
      <h3 className="font-semibold">ظرفیت و سهم اجزا (ذخیره‌شده)</h3>
      <p className="text-ink-muted mt-1 text-xs">
        این اعداد از آخرین وضعیت ذخیره‌شده‌اند و بعد از ذخیره تغییرها به‌روز می‌شوند.
      </p>

      <p className="mt-3 text-sm">
        ظرفیت فعلی:{" "}
        {capacity === 0 ? (
          <Badge tone="danger">ناموجود</Badge>
        ) : (
          <Badge tone="success">{formatNumber(capacity)} پکیج</Badge>
        )}
      </p>

      {preview.length > 0 && (
        <table className="mt-3 w-full text-sm">
          <thead className="text-ink-muted text-xs">
            <tr>
              <th className="py-2 text-start font-medium">جزء</th>
              <th className="py-2 text-start font-medium">سهم از قیمت</th>
              <th className="py-2 text-start font-medium">بدون مالیات</th>
              <th className="py-2 text-start font-medium">ارزش افزوده</th>
            </tr>
          </thead>
          <tbody className="divide-line divide-y">
            {preview.map((row) => (
              <tr key={row.product_id}>
                <td className="py-2">{nameOf(row.product_id)}</td>
                <td className="py-2" data-numeric>
                  {formatToman(row.gross_rial)}
                </td>
                <td className="py-2" data-numeric>
                  {formatToman(row.net_rial)}
                </td>
                <td className="py-2" data-numeric>
                  {formatToman(row.vat_rial)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </section>
  );
}
