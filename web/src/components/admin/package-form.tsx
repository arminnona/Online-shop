"use client";

import { useMemo, useState } from "react";

import { ChequePlanEditor, type ChequeMode } from "@/components/admin/cheque-plan-editor";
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
import { useStockLots } from "@/lib/api/inventory";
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
import { formatNumber, toEnglishDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * فرم پکیج: اجزا و قیمت.
 *
 * قیمت پکیج دیگر مستقیم گرفته نمی‌شود — از جمع «قیمت هر واحد در این
 * پکیج × تعداد» تک‌تک اجزا حساب می‌شود. پیش‌فرض هر جزء قیمت خودش در
 * کاتالوگ است؛ با تغییر آن، هم قیمت کل پکیج و هم سود تخمینی آن جزء
 * به‌روز می‌شود (خواسته کاربر، ۱۴۰۵/۰۷/۱۲).
 *
 * سهم هر جزء از قیمت کل (`manual_share_bp`) در لحظه ذخیره از همین
 * قیمت‌های واحد حساب می‌شود، با باقیمانده بزرگ‌تر (`splitShares`) تا
 * جمعش همیشه دقیقاً ۱۰۰٪ شود — کاربر دیگر درصدی نمی‌بیند.
 *
 * @see docs/SPEC.md بخش ۵ — docs/ACCOUNTING.md بخش ۳
 */

/** ۱۰۰٪ به واحد صدم درصد. */
const FULL_SHARE_BP = 10_000;

interface ItemRow {
  product_id: number;
  product_name: string;
  /** قیمت فروش خود کالا در کاتالوگ — پیش‌فرض قیمت هر واحد در پکیج. */
  catalog_price_rial: number;
  qty: string;
  /** قیمتی که برای فروش این جزء، داخل این پکیج، تعیین شده. */
  unit_price_rial: number | null;
}

/**
 * سهم هر جزء از قیمت کل، با باقیمانده بزرگ‌تر تا جمع دقیقاً ۱۰۰٪ شود
 * (همان روش `Money::split` سمت سرور، اینجا برای درصد).
 */
function splitShares(weights: number[]): number[] {
  const totalWeight = weights.reduce((sum, w) => sum + w, 0);
  if (totalWeight <= 0) return weights.map(() => 0);

  const raw = weights.map((w) => (w / totalWeight) * FULL_SHARE_BP);
  const floors = raw.map((v) => Math.floor(v));
  let remainder = FULL_SHARE_BP - floors.reduce((sum, v) => sum + v, 0);

  const order = raw
    .map((v, i) => ({ i, frac: v - Math.floor(v) }))
    .sort((a, b) => b.frac - a.frac);

  const shares = [...floors];
  for (const { i } of order) {
    if (remainder <= 0) break;
    shares[i] += 1;
    remainder -= 1;
  }

  return shares;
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
  const [creditCapRial, setCreditCapRial] = useState<number | null>(
    row?.credit_cap_per_unit_rial ?? null,
  );
  const [chequeMode, setChequeMode] = useState<ChequeMode>(
    row?.cheque_mode ?? (row?.base_cheque_price_rial == null ? "off" : "manual"),
  );
  const [chequePoints, setChequePoints] = useState<{ day: number; percent: number }[]>(
    row?.cheque_points ?? [],
  );
  const [chequeStep, setChequeStep] = useState<number | null>(row?.cheque_step ?? null);
  const [notes, setNotes] = useState<ItemNote[]>(row?.notes ?? []);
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
    (row?.items ?? []).map((item) => {
      const qty = item.qty || 1;
      const catalogPriceRial = item.base_price_rial ?? 0;
      const unitPriceRial =
        item.manual_share_bp !== null && row?.base_price_rial
          ? Math.round(
              ((item.manual_share_bp / FULL_SHARE_BP) * row.base_price_rial) / qty,
            )
          : catalogPriceRial;

      return {
        product_id: item.product_id,
        product_name: item.product_name ?? "؟",
        catalog_price_rial: catalogPriceRial,
        qty: String(qty),
        unit_price_rial: unitPriceRial,
      };
    }),
  );

  /*
   | قیمت کل پکیج دیگر فیلد جداگانه نیست — همیشه جمع (قیمت واحد × تعداد)
   | تک‌تک اجزاست، همان‌طور که کاربر خواست: «قیمت بر اساس اونی که برای
   | هر کالا تعیین می‌کنم باشه».
   */
  const totalPriceRial = useMemo(
    () =>
      items.reduce((total, item) => {
        const qty = Number(toEnglishDigits(item.qty) || 0);
        return total + (item.unit_price_rial ?? 0) * qty;
      }, 0),
    [items],
  );

  const submit = (nextStatus: ItemStatus) => {
    const weights = items.map((item) => {
      const qty = Number(toEnglishDigits(item.qty) || 0);
      return (item.unit_price_rial ?? 0) * qty;
    });
    const shares = splitShares(weights);

    save.mutate(
      {
        name,
        description: description === "" ? null : description,
        status: nextStatus,
        base_price_rial: totalPriceRial > 0 ? totalPriceRial : null,
        cheque_mode: chequeMode,
        cheque_points: chequeMode === "manual" ? chequePoints : undefined,
        cheque_step: chequeStep,
        credit_cap_per_unit_rial: creditCapRial,

        // فرم همیشه قیمت هر جزء را مستقیم می‌گیرد — بدون سوییچ
        // خودکار/دستی که فقط گیج‌کننده بود.
        share_mode: "manual",
        notes: notes.filter((note) => note.title.trim() !== ""),

        // فهرست خالی یعنی «همه گروه‌ها».
        visible_group_ids: visibleGroupIds,

        // کد پکیج خودکار ساخته می‌شود.
        items: items.map((item, index) => ({
          product_id: item.product_id,
          qty: Number(toEnglishDigits(item.qty) || 0),
          manual_share_bp: shares[index],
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
            disabled={name.trim() === "" || totalPriceRial <= 0}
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

        <div className="plain-surface flex items-center justify-between gap-2 rounded-2xl p-4">
          <div>
            <p className="text-ink-muted text-xs">قیمت پکیج (شامل مالیات)</p>
            <p className="text-brand mt-1 text-xl font-bold" data-numeric>
              <Money rial={totalPriceRial} />
            </p>
          </div>
          <p className="text-ink-muted max-w-[60%] text-xs">
            از جمع «قیمت هر واحد × تعداد» اجزای پایین حساب می‌شود؛ قیمت هر جزء را پایین‌تر
            عوض کنید تا این عدد خودش تغییر کند.
          </p>
        </div>

        {fieldError(save.error, "base_price_rial") !== undefined && (
          <Alert tone="error">{fieldError(save.error, "base_price_rial")}</Alert>
        )}

        <ChequePlanEditor
          mode={chequeMode}
          points={chequePoints}
          cashPriceRial={totalPriceRial > 0 ? totalPriceRial : null}
          onModeChange={setChequeMode}
          onPointsChange={setChequePoints}
          step={chequeStep}
          onStepChange={setChequeStep}
          error={
            fieldError(save.error, "cheque_points") ??
            fieldError(save.error, "cheque_mode")
          }
        />

        <Field
          label="سقف اعتبار هر واحد"
          hint="خالی یعنی این پکیج اصلاً اعتبار نمی‌دهد — مستقل از سقف اجزای داخلش."
          error={fieldError(save.error, "credit_cap_per_unit_rial")}
        >
          {(props) => (
            <MoneyInput
              {...props}
              valueRial={creditCapRial}
              onChangeRial={setCreditCapRial}
            />
          )}
        </Field>

        <ItemsEditor items={items} error={save.error} onChange={setItems} />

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
          کد پکیج خودکار ساخته می‌شود. قیمت گروهی و سقف خرید در «قیمت‌ها و سقف‌ها» تنظیم
          می‌شوند.
        </Alert>
      </div>
    </Modal>
  );
}

function ItemsEditor({
  items,
  error,
  onChange,
}: {
  items: ItemRow[];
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
      <header>
        <h3 className="font-semibold">اجزای پکیج</h3>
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
            <li key={item.product_id} className="py-3">
              <div className="flex flex-wrap items-end gap-3">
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

                <Field
                  label="قیمت هر واحد در این پکیج (تومان)"
                  className="w-44"
                  error={fieldError(error, `items.${index}.manual_share_bp`)}
                >
                  {(props) => (
                    <MoneyInput
                      {...props}
                      valueRial={item.unit_price_rial}
                      onChangeRial={(unitPriceRial) =>
                        onChange(
                          items.map((row, i) =>
                            i === index
                              ? { ...row, unit_price_rial: unitPriceRial }
                              : row,
                          ),
                        )
                      }
                    />
                  )}
                </Field>

                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => onChange(items.filter((_, i) => i !== index))}
                >
                  حذف
                </Button>
              </div>

              <ItemProfitEstimate
                productId={item.product_id}
                qty={Number(toEnglishDigits(item.qty) || 0)}
                unitPriceRial={item.unit_price_rial ?? 0}
              />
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
          <ul className="thin-scroll mt-2 max-h-48 overflow-y-auto text-sm">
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
                          catalog_price_rial: row.base_price_rial,
                          qty: "1",
                          // پیش‌فرض: قیمت خودِ کالا در کاتالوگ، تا ادمین از
                          // صفر شروع نکند — همین‌جا هم قابل تغییر است.
                          unit_price_rial: row.base_price_rial,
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
                      <Money rial={row.base_price_rial} />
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

/**
 * سود تخمینی این جزء، به تفکیک مالک — فقط برای **تصمیم قیمت‌گذاری**،
 * نه حسابداری قطعی: سود واقعی هر فروش از روی دسته‌های واقعاً
 * تخصیص‌یافته همان لحظه حساب می‌شود (`LineAccounting`)، نه میانگین
 * اینجا.
 *
 * @see docs/ACCOUNTING.md بخش ۵
 */
function ItemProfitEstimate({
  productId,
  qty,
  unitPriceRial,
}: {
  productId: number;
  qty: number;
  unitPriceRial: number;
}) {
  const lots = useStockLots(productId);

  if (unitPriceRial <= 0 || lots.data === undefined || lots.data.lots.length === 0) {
    return null;
  }

  const byOwner = new Map<string, { onHand: number; costTotal: number }>();

  for (const lot of lots.data.lots) {
    const current = byOwner.get(lot.owner_name) ?? { onHand: 0, costTotal: 0 };
    current.onHand += lot.qty_on_hand;
    current.costTotal += lot.qty_on_hand * lot.unit_cost_rial;
    byOwner.set(lot.owner_name, current);
  }

  const rows = [...byOwner.entries()]
    .filter(([, v]) => v.onHand > 0)
    .map(([ownerName, v]) => {
      const avgCostRial = Math.round(v.costTotal / v.onHand);
      const profitPerUnitRial = unitPriceRial - avgCostRial;
      return { ownerName, avgCostRial, profitPerUnitRial };
    });

  if (rows.length === 0) return null;

  return (
    <div className="text-ink-muted mt-2 flex flex-wrap gap-x-4 gap-y-1 ps-2 text-xs">
      <span>
        سود تخمینی هر واحد (<Money rial={unitPriceRial} /> × {formatNumber(qty)} عدد):
      </span>
      {rows.map((row) => (
        <span key={row.ownerName}>
          {row.ownerName}: خرید <Money rial={row.avgCostRial} /> →{" "}
          <span
            className={row.profitPerUnitRial < 0 ? "text-red-600" : "text-emerald-600"}
          >
            سود <Money rial={row.profitPerUnitRial} />
          </span>
        </span>
      ))}
    </div>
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
                  <Money rial={row.gross_rial} />
                </td>
                <td className="py-2" data-numeric>
                  <Money rial={row.net_rial} />
                </td>
                <td className="py-2" data-numeric>
                  <Money rial={row.vat_rial} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </section>
  );
}
