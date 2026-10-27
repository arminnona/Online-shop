"use client";

import { useState } from "react";

import { AttributeFields } from "@/components/admin/attribute-fields";
import { BrandPicker } from "@/components/admin/brand-picker";
import { ChequePlanEditor, type ChequeMode } from "@/components/admin/cheque-plan-editor";
import { MediaManager } from "@/components/admin/media-manager";
import { NotesEditor, type ItemNote } from "@/components/admin/notes-editor";
import { VisibleGroups } from "@/components/admin/visible-groups";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { MoneyInput } from "@/components/ui/money-input";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useUploadMediaTo } from "@/lib/api/media";
import {
  useCategories,
  useProduct,
  useProductFormOptions,
  useSaveProduct,
  useUnits,
  type AttributeDefinition,
  type ItemStatus,
  type Product,
} from "@/lib/api/catalog";

/**
 * فرم محصول — **یک صفحه، چهار فیلد اجباری**.
 *
 * نسخه قبلی پنج مرحله و شانزده فیلد داشت، در حالی که فقط چهار فیلد
 * واقعاً اجباری بود. بقیه حالا یکی از این سه سرنوشت را دارند:
 *
 *   • **خودکار:** کد کالا (`P-000001`) و نامک، از نام ساخته می‌شوند.
 *   • **تنظیم سراسری:** رفتار در ناموجودی، آستانه هشدار کمبود و روش
 *     کسر موجودی. برای بیشتر کالاها یکی هستند، پس یک بار در «تنظیمات»
 *     گذاشته می‌شوند نه در هر ثبت.
 *   • **یادداشت آزاد:** جای کشور سازنده و کد IRC و گارانتی. ادمین با
 *     دکمه + هر چه لازم داشت عنوان می‌دهد.
 *
 * فیلد «وضعیت» هم حذف شد و جایش دو دکمه ذخیره آمد: «پیش‌نویس» کار
 * نیمه‌تمام را نگه می‌دارد و «انتشار» کالا را فعال می‌کند. تغییر وضعیت
 * بعدی از خود فهرست انجام می‌شود.
 *
 * @see docs/SPEC.md بخش ۴ — docs/DECISIONS.md تصمیم ۶۲ و ۶۶ و ۶۷
 */
interface FormState {
  name: string;
  description: string;
  price_list_note: string;
  category_id: string;
  brand_id: string;
  unit_id: string;
  is_tax_exempt: boolean;
  base_price_rial: number | null;
  cheque_mode: ChequeMode;
  cheque_points: { day: number; percent: number }[];
  cheque_step: number | null;
  credit_cap_per_unit_rial: number | null;
  attributes: Record<string, unknown>;
  notes: ItemNote[];
  visible_group_ids: number[];
}

const EMPTY: FormState = {
  name: "",
  description: "",
  price_list_note: "",
  category_id: "",
  brand_id: "",
  unit_id: "",
  is_tax_exempt: false,
  base_price_rial: null,
  cheque_mode: "off",
  cheque_points: [],
  cheque_step: null,
  credit_cap_per_unit_rial: null,
  attributes: {},
  notes: [],
  visible_group_ids: [],
};

/**
 * لایه بیرونی فقط داده را می‌گیرد؛ فرم واقعی پس از رسیدن داده ساخته
 * می‌شود تا `useState` از همان ابتدا مقدار درست داشته باشد.
 *
 * پر کردن state از داخل `useEffect` یک رندر اضافه و یک لحظه فرم خالی
 * می‌ساخت، و قاعده `react-hooks/set-state-in-effect` را هم می‌شکست.
 */
export function ProductForm({
  productId,
  onClose,
}: {
  productId: number | null;
  onClose: () => void;
}) {
  const existing = useProduct(productId);

  if (productId !== null && existing.data === undefined) {
    return (
      <Modal open size="lg" title="محصول" onClose={onClose}>
        {existing.isError ? (
          <Alert tone="error">{errorMessage(existing.error)}</Alert>
        ) : (
          <LoadingBlock />
        )}
      </Modal>
    );
  }

  return (
    <ProductFormFields
      productId={productId}
      initial={toFormState(existing.data?.product)}
      initialDefinitions={existing.data?.attribute_definitions ?? []}
      onClose={onClose}
    />
  );
}

function toFormState(product: Product | undefined): FormState {
  if (product === undefined) {
    return EMPTY;
  }

  return {
    name: product.name,
    description: product.description ?? "",
    price_list_note: product.price_list_note ?? "",
    category_id: String(product.category_id ?? ""),
    brand_id: String(product.brand_id ?? ""),
    unit_id: String(product.unit_id ?? ""),
    is_tax_exempt: product.is_tax_exempt,
    base_price_rial: product.base_price_rial,
    cheque_mode:
      product.cheque_mode ?? (product.base_cheque_price_rial === null ? "off" : "manual"),
    cheque_points: product.cheque_points ?? [],
    cheque_step: product.cheque_step ?? null,
    credit_cap_per_unit_rial: product.credit_cap_per_unit_rial,
    attributes: product.attributes,
    notes: product.notes ?? [],
    visible_group_ids: product.visible_group_ids ?? [],
  };
}

function ProductFormFields({
  productId: initialProductId,
  initial,
  initialDefinitions,
  onClose,
}: {
  productId: number | null;
  initial: FormState;
  initialDefinitions: AttributeDefinition[];
  onClose: () => void;
}) {
  const categories = useCategories();
  const units = useUnits();

  // بعد از ساخت موفق، فرم به حالت ویرایش همان کالا می‌رود تا تلاش دوباره
  // برای آپلود تصویر کالای تکراری نسازد.
  const [createdId, setCreatedId] = useState<number | null>(null);
  const productId = initialProductId ?? createdId;

  const [state, setState] = useState<FormState>(initial);

  const categoryId = state.category_id === "" ? undefined : Number(state.category_id);
  const options = useProductFormOptions(categoryId);
  const save = useSaveProduct(productId);

  /*
   | تصویرهای کالای تازه تا لحظه ذخیره در مرورگر می‌مانند و بعد یکجا
   | می‌روند بالا، چون آپلود به شناسه کالا نیاز دارد. اگر ذخیره خطا
   | بدهد هیچ تصویری نرفته و فهرست دست‌نخورده مانده؛ اگر آپلود خطا
   | بدهد فرم باز می‌ماند و خطا را نشان می‌دهد — کالا ذخیره شده و
   | ادمین می‌تواند دوباره تلاش کند.
   */
  const [draft, setDraft] = useState<File[]>([]);
  const uploadDraft = useUploadMediaTo("product");

  const set = <K extends keyof FormState>(key: K, value: FormState[K]) =>
    setState((old) => ({ ...old, [key]: value }));

  const submit = (status: ItemStatus) => {
    save.mutate(
      {
        name: state.name,
        description: state.description === "" ? null : state.description,
        price_list_note:
          state.price_list_note.trim() === "" ? null : state.price_list_note.trim(),
        category_id: state.category_id === "" ? null : Number(state.category_id),
        brand_id: state.brand_id === "" ? null : Number(state.brand_id),
        unit_id: state.unit_id === "" ? null : Number(state.unit_id),
        status,
        is_tax_exempt: state.is_tax_exempt,
        base_price_rial: state.base_price_rial,
        cheque_mode: state.cheque_mode,
        cheque_points: state.cheque_mode === "manual" ? state.cheque_points : undefined,
        cheque_step: state.cheque_step,
        credit_cap_per_unit_rial: state.credit_cap_per_unit_rial,
        attributes: state.attributes,

        // یادداشت بی‌عنوان ارزشی ندارد و سرور هم ردش می‌کند؛ پیش از
        // فرستادن کنار گذاشته می‌شود تا ردیف نیمه‌پرشده خطا نسازد.
        notes: state.notes.filter((note) => note.title.trim() !== ""),

        // فهرست خالی یعنی «همه گروه‌ها»؛ سرور هم همین را می‌فهمد.
        visible_group_ids: state.visible_group_ids,

        // کد کالا و نامک فرستاده نمی‌شوند: نبودنشان یعنی «خودت بساز»،
        // و برای محصول موجود دست‌نخورده می‌مانند.
      },
      {
        onSuccess: async ({ product }) => {
          if (initialProductId === null) setCreatedId(product.id);

          if (draft.length > 0) {
            try {
              await uploadDraft.mutateAsync({ itemId: product.id, files: draft });
              setDraft([]);
            } catch {
              // خطا در `uploadDraft.error` نشان داده می‌شود.
              return;
            }
          }

          onClose();
        },
      },
    );
  };

  // تا گزینه‌های دسته تازه نرسیده، از تعریف‌هایی که با محصول آمده
  // استفاده می‌شود تا فرم یک لحظه خالی نشود.
  const definitions = options.data?.attribute_definitions ?? initialDefinitions;

  return (
    <Modal
      open
      size="lg"
      title={productId === null ? "محصول تازه" : `ویرایش «${state.name}»`}
      onClose={onClose}
      footer={
        <>
          <Button variant="ghost" onClick={onClose}>
            بستن
          </Button>

          {/* پیش‌نویس هیچ فیلد اجباری ندارد؛ کار نیمه‌تمام را نگه می‌دارد. */}
          <Button
            variant="secondary"
            loading={save.isPending || uploadDraft.isPending}
            onClick={() => submit("draft")}
          >
            ذخیره پیش‌نویس
          </Button>

          <Button
            loading={save.isPending || uploadDraft.isPending}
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
            کالا ذخیره شد ولی تصویرها فرستاده نشدند: {errorMessage(uploadDraft.error)}
          </Alert>
        )}

        <Field label="نام محصول" required error={fieldError(save.error, "name")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={state.name}
              onChange={(event) => set("name", event.target.value)}
            />
          )}
        </Field>

        <div className="grid gap-4 sm:grid-cols-3">
          <Field
            label="دسته"
            required
            hint="مشخصه‌های کالا را همین دسته تعیین می‌کند."
            error={fieldError(save.error, "category_id")}
          >
            {(props) => (
              <select
                {...props}
                className={inputClass}
                value={state.category_id}
                onChange={(event) => set("category_id", event.target.value)}
              >
                <option value="">انتخاب کنید…</option>
                {(categories.data ?? []).map((category) => (
                  <option key={category.id} value={category.id}>
                    {category.name}
                  </option>
                ))}
              </select>
            )}
          </Field>

          <Field label="برند" error={fieldError(save.error, "brand_id")}>
            {(props) => (
              <BrandPicker
                id={props.id}
                value={state.brand_id}
                onChange={(value) => set("brand_id", value)}
              />
            )}
          </Field>

          <Field label="واحد فروش" required error={fieldError(save.error, "unit_id")}>
            {(props) => (
              <select
                {...props}
                className={inputClass}
                value={state.unit_id}
                onChange={(event) => set("unit_id", event.target.value)}
              >
                <option value="">انتخاب کنید…</option>
                {(units.data ?? []).map((unit) => (
                  <option key={unit.id} value={unit.id}>
                    {unit.name}
                  </option>
                ))}
              </select>
            )}
          </Field>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field
            label="قیمت پایه"
            required
            hint="قیمت گروه «عمومی» برای تعداد ۱، شامل مالیات."
            error={fieldError(save.error, "base_price_rial")}
          >
            {(props) => (
              <MoneyInput
                {...props}
                valueRial={state.base_price_rial}
                onChangeRial={(rial) => set("base_price_rial", rial)}
              />
            )}
          </Field>

          <div className="flex items-end">
            <label className="flex cursor-pointer items-center gap-2 pb-2 text-sm">
              <input
                type="checkbox"
                className="size-4 accent-current"
                checked={state.is_tax_exempt}
                onChange={(event) => set("is_tax_exempt", event.target.checked)}
              />
              معاف از مالیات
            </label>
          </div>
        </div>

        <ChequePlanEditor
          mode={state.cheque_mode}
          points={state.cheque_points}
          cashPriceRial={state.base_price_rial}
          onModeChange={(mode) => set("cheque_mode", mode)}
          onPointsChange={(points) => set("cheque_points", points)}
          step={state.cheque_step}
          onStepChange={(value) => set("cheque_step", value)}
          error={
            fieldError(save.error, "cheque_points") ??
            fieldError(save.error, "cheque_mode")
          }
        />

        <Field
          label="سقف اعتبار هر واحد"
          hint="خالی یعنی این کالا اصلاً اعتبار نمی‌دهد — عمدی، نه فراموشی. یک عدد برای همه گروه‌هاست."
          error={fieldError(save.error, "credit_cap_per_unit_rial")}
        >
          {(props) => (
            <MoneyInput
              {...props}
              valueRial={state.credit_cap_per_unit_rial}
              onChangeRial={(rial) => set("credit_cap_per_unit_rial", rial)}
            />
          )}
        </Field>

        <Field label="توضیح" error={fieldError(save.error, "description")}>
          {(props) => (
            <textarea
              {...props}
              rows={3}
              className={inputClass}
              value={state.description}
              onChange={(event) => set("description", event.target.value)}
            />
          )}
        </Field>

        <Field
          label="توضیحات لیست"
          hint="یک خط کوتاه که زیر نام کالا در «لیست کالا» و PDF آن می‌آید؛ مثلاً «بستهٔ ۵۰ عددی»."
          error={fieldError(save.error, "price_list_note")}
        >
          {(props) => (
            <input
              {...props}
              maxLength={300}
              className={inputClass}
              value={state.price_list_note}
              onChange={(event) => set("price_list_note", event.target.value)}
            />
          )}
        </Field>

        {/* مشخصه‌های دسته، درجا — نه در یک مرحله جدا. */}
        {state.category_id !== "" && definitions.length > 0 && (
          <AttributeFields
            definitions={definitions}
            values={state.attributes}
            loading={options.isLoading}
            categoryChosen
            error={save.error}
            onChange={(values) => set("attributes", values)}
          />
        )}

        <NotesEditor
          notes={state.notes}
          error={save.error}
          onChange={(notes) => set("notes", notes)}
        />

        <VisibleGroups
          groups={options.data?.customer_groups ?? []}
          selected={state.visible_group_ids}
          onChange={(ids) => set("visible_group_ids", ids)}
        />

        <MediaManager
          type="product"
          itemId={productId}
          draft={draft}
          onDraftChange={setDraft}
        />

        <Alert tone="info">
          کد کالا و نامک خودکار ساخته می‌شوند. رفتار در ناموجودی، آستانه هشدار کمبود و روش
          کسر موجودی از «تنظیمات» می‌آیند. قیمت گروهی و پله‌ای، جشنواره و سقف خرید در
          «قیمت‌ها و سقف‌ها».
        </Alert>
      </div>
    </Modal>
  );
}
