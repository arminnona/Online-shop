"use client";

import { useState } from "react";

import { AttributeFields } from "@/components/admin/attribute-fields";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { MoneyInput } from "@/components/ui/money-input";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import {
  useCategories,
  useProduct,
  useProductFormOptions,
  useSaveProduct,
  useUnits,
  type AttributeDefinition,
  type ItemStatus,
  type OutOfStockBehavior,
  type Product,
} from "@/lib/api/catalog";
import { cn } from "@/lib/cn";

/**
 * فرم مرحله‌ای محصول.
 *
 * پنج مرحله طبق SPEC بخش ۴. **در هر مرحله می‌شود پیش‌نویس ذخیره کرد** و
 * هر ذخیره فقط فیلدهای همان مرحله را می‌فرستد — پس مرحله «قیمت» دسته و
 * واحد را پاک نمی‌کند.
 *
 * @see docs/SPEC.md بخش ۴
 */

const STEPS = [
  "اطلاعات پایه",
  "مشخصات دسته",
  "قیمت و سقف",
  "اعتبار و مالیات",
  "انتشار",
] as const;

interface FormState {
  name: string;
  sku: string;
  slug: string;
  description: string;
  category_id: string;
  unit_id: string;
  status: ItemStatus;
  out_of_stock_behavior: OutOfStockBehavior;
  is_tax_exempt: boolean;
  base_price_rial: number | null;
  credit_cap_per_unit_rial: number | null;
  allocation_strategy: string;
  reserved_for_packages: string;
  low_stock_threshold: string;
  irc_code: string;
  brand: string;
  origin_country: string;
  attributes: Record<string, unknown>;
}

const EMPTY: FormState = {
  name: "",
  sku: "",
  slug: "",
  description: "",
  category_id: "",
  unit_id: "",
  status: "draft",
  out_of_stock_behavior: "show_label",
  is_tax_exempt: false,
  base_price_rial: null,
  credit_cap_per_unit_rial: null,
  allocation_strategy: "equal_round_robin",
  reserved_for_packages: "0",
  low_stock_threshold: "0",
  irc_code: "",
  brand: "",
  origin_country: "",
  attributes: {},
};

const STRATEGY_LABELS: Record<string, string> = {
  equal_round_robin: "مساوی با چرخش (پیش‌فرض)",
  largest_stock_first: "به نسبت موجودی",
  cheapest_cost_first: "ارزان‌ترین قیمت خرید اول",
  oldest_lot_first: "اول‌ورود (FIFO)",
};

/**
 * فرم را تا رسیدن داده محصول نمی‌سازد.
 *
 * این‌طوری state فرم از همان داده **مقدار اولیه** می‌گیرد و لازم نیست
 * با useEffect پر شود — پر کردن state از داخل effect یک رندر اضافه و
 * یک لحظه فرم خالی می‌ساخت.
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
      <Modal open size="xl" title="محصول" onClose={onClose}>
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

/** داده محصول را به شکل state فرم درمی‌آورد. */
function toFormState(product: Product | undefined): FormState {
  if (product === undefined) {
    return EMPTY;
  }

  return {
    name: product.name,
    sku: product.sku,
    slug: product.slug,
    description: product.description ?? "",
    category_id: String(product.category_id ?? ""),
    unit_id: String(product.unit_id ?? ""),
    status: product.status,
    out_of_stock_behavior: product.out_of_stock_behavior,
    is_tax_exempt: product.is_tax_exempt,
    base_price_rial: product.base_price_rial,
    credit_cap_per_unit_rial: product.credit_cap_per_unit_rial,
    allocation_strategy: product.allocation_strategy,
    reserved_for_packages: String(product.reserved_for_packages),
    low_stock_threshold: String(product.low_stock_threshold),
    irc_code: product.irc_code ?? "",
    brand: product.brand ?? "",
    origin_country: product.origin_country ?? "",
    attributes: product.attributes,
  };
}

function ProductFormFields({
  productId,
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

  const [step, setStep] = useState(0);
  const [state, setState] = useState<FormState>(initial);

  const categoryId = state.category_id === "" ? undefined : Number(state.category_id);
  const options = useProductFormOptions(categoryId);
  const save = useSaveProduct(productId);

  const set = <K extends keyof FormState>(key: K, value: FormState[K]) =>
    setState((old) => ({ ...old, [key]: value }));

  const submit = (status: ItemStatus) => {
    save.mutate(
      {
        name: state.name,
        sku: state.sku === "" ? undefined : state.sku,
        slug: state.slug === "" ? undefined : state.slug,
        description: state.description === "" ? null : state.description,
        category_id: state.category_id === "" ? null : Number(state.category_id),
        unit_id: state.unit_id === "" ? null : Number(state.unit_id),
        status,
        out_of_stock_behavior: state.out_of_stock_behavior,
        is_tax_exempt: state.is_tax_exempt,
        base_price_rial: state.base_price_rial,
        credit_cap_per_unit_rial: state.credit_cap_per_unit_rial,
        allocation_strategy: state.allocation_strategy,
        reserved_for_packages: Number(state.reserved_for_packages || 0),
        low_stock_threshold: Number(state.low_stock_threshold || 0),
        irc_code: state.irc_code === "" ? null : state.irc_code,
        brand: state.brand === "" ? null : state.brand,
        origin_country: state.origin_country === "" ? null : state.origin_country,
        attributes: state.attributes,
      },
      { onSuccess: () => onClose() },
    );
  };

  // تا گزینه‌های دسته تازه نرسیده، از تعریف‌هایی که با محصول آمده
  // استفاده می‌شود تا فرم یک لحظه خالی نشود.
  const definitions = options.data?.attribute_definitions ?? initialDefinitions;

  return (
    <Modal
      open
      size="xl"
      title={productId === null ? "محصول تازه" : `ویرایش «${state.name}»`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>

          {/* پیش‌نویس در هر مرحله قابل ذخیره است، حتی ناقص. */}
          <Button
            variant="secondary"
            loading={save.isPending}
            onClick={() => submit("draft")}
          >
            ذخیره پیش‌نویس
          </Button>

          {step < STEPS.length - 1 ? (
            <Button onClick={() => setStep((value) => value + 1)}>مرحله بعد</Button>
          ) : (
            <Button loading={save.isPending} onClick={() => submit(state.status)}>
              ذخیره و انتشار
            </Button>
          )}
        </>
      }
    >
      <>
        <Stepper current={step} onChange={setStep} />

        {save.isError && (
          <Alert tone="error" className="mt-4">
            {errorMessage(save.error)}
          </Alert>
        )}

        <div className="mt-5 space-y-4">
          {step === 0 && (
            <>
              <Field label="نام محصول" required error={fieldError(save.error, "name")}>
                {(props) => (
                  <input
                    {...props}
                    className={inputClass}
                    value={state.name}
                    onChange={(event) => set("name", event.target.value)}
                    autoFocus
                  />
                )}
              </Field>

              <div className="grid gap-4 sm:grid-cols-2">
                <Field
                  label="دسته"
                  required
                  error={fieldError(save.error, "category_id")}
                >
                  {(props) => (
                    <select
                      {...props}
                      className={inputClass}
                      value={state.category_id}
                      onChange={(event) => set("category_id", event.target.value)}
                    >
                      <option value="">— انتخاب کنید —</option>
                      {(categories.data ?? []).map((row) => (
                        <option key={row.id} value={row.id}>
                          {row.name}
                        </option>
                      ))}
                    </select>
                  )}
                </Field>

                <Field
                  label="واحد فروش"
                  required
                  error={fieldError(save.error, "unit_id")}
                >
                  {(props) => (
                    <select
                      {...props}
                      className={inputClass}
                      value={state.unit_id}
                      onChange={(event) => set("unit_id", event.target.value)}
                    >
                      <option value="">— انتخاب کنید —</option>
                      {(units.data ?? []).map((row) => (
                        <option key={row.id} value={row.id}>
                          {row.name}
                        </option>
                      ))}
                    </select>
                  )}
                </Field>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <Field
                  label="کد کالا (SKU)"
                  hint="خالی بگذارید تا خودکار ساخته شود."
                  error={fieldError(save.error, "sku")}
                >
                  {(props) => (
                    <input
                      {...props}
                      className={inputClass}
                      dir="ltr"
                      value={state.sku}
                      onChange={(event) => set("sku", event.target.value)}
                    />
                  )}
                </Field>

                <Field
                  label="نامک (slug)"
                  hint="خالی بگذارید تا از روی نام ساخته شود."
                  error={fieldError(save.error, "slug")}
                >
                  {(props) => (
                    <input
                      {...props}
                      className={inputClass}
                      dir="auto"
                      value={state.slug}
                      onChange={(event) => set("slug", event.target.value)}
                    />
                  )}
                </Field>
              </div>

              <Field label="توضیح" error={fieldError(save.error, "description")}>
                {(props) => (
                  <textarea
                    {...props}
                    rows={4}
                    className={inputClass}
                    value={state.description}
                    onChange={(event) => set("description", event.target.value)}
                  />
                )}
              </Field>

              <div className="grid gap-4 sm:grid-cols-3">
                <Field label="برند" error={fieldError(save.error, "brand")}>
                  {(props) => (
                    <input
                      {...props}
                      className={inputClass}
                      value={state.brand}
                      onChange={(event) => set("brand", event.target.value)}
                    />
                  )}
                </Field>

                <Field
                  label="کشور سازنده"
                  error={fieldError(save.error, "origin_country")}
                >
                  {(props) => (
                    <input
                      {...props}
                      className={inputClass}
                      value={state.origin_country}
                      onChange={(event) => set("origin_country", event.target.value)}
                    />
                  )}
                </Field>

                <Field label="کد IRC" error={fieldError(save.error, "irc_code")}>
                  {(props) => (
                    <input
                      {...props}
                      className={inputClass}
                      dir="ltr"
                      value={state.irc_code}
                      onChange={(event) => set("irc_code", event.target.value)}
                    />
                  )}
                </Field>
              </div>
            </>
          )}

          {step === 1 && (
            <AttributeFields
              definitions={definitions}
              values={state.attributes}
              loading={options.isLoading}
              categoryChosen={state.category_id !== ""}
              error={save.error}
              onChange={(values) => set("attributes", values)}
            />
          )}

          {step === 2 && (
            <>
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

              <Alert tone="info">
                قیمت گروهی، پله‌ای، جشنواره و سقف خرید در بخش «قیمت‌ها» تنظیم می‌شوند که
                در مرحله بعدی ساخته می‌شود.
              </Alert>

              <div className="grid gap-4 sm:grid-cols-2">
                <Field
                  label="آستانه هشدار کمبود"
                  hint="وقتی موجودی از این عدد کمتر شود، در داشبورد هشدار داده می‌شود."
                  error={fieldError(save.error, "low_stock_threshold")}
                >
                  {(props) => (
                    <input
                      {...props}
                      type="number"
                      min={0}
                      dir="ltr"
                      className={inputClass}
                      value={state.low_stock_threshold}
                      onChange={(event) => set("low_stock_threshold", event.target.value)}
                    />
                  )}
                </Field>

                <Field
                  label="کنار گذاشته برای پکیج"
                  hint="این تعداد در فروش تکی قابل فروش نیست و روی ظرفیت پکیج اثری ندارد."
                  error={fieldError(save.error, "reserved_for_packages")}
                >
                  {(props) => (
                    <input
                      {...props}
                      type="number"
                      min={0}
                      dir="ltr"
                      className={inputClass}
                      value={state.reserved_for_packages}
                      onChange={(event) =>
                        set("reserved_for_packages", event.target.value)
                      }
                    />
                  )}
                </Field>
              </div>

              <Field
                label="روش کسر موجودی بین مالک‌ها"
                error={fieldError(save.error, "allocation_strategy")}
              >
                {(props) => (
                  <select
                    {...props}
                    className={inputClass}
                    value={state.allocation_strategy}
                    onChange={(event) => set("allocation_strategy", event.target.value)}
                  >
                    {(
                      options.data?.allocation_strategies ?? [state.allocation_strategy]
                    ).map((value) => (
                      <option key={value} value={value}>
                        {STRATEGY_LABELS[value] ?? value}
                      </option>
                    ))}
                  </select>
                )}
              </Field>
            </>
          )}

          {step === 3 && (
            <>
              <label className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  className="border-line size-4 rounded"
                  checked={state.is_tax_exempt}
                  onChange={(event) => set("is_tax_exempt", event.target.checked)}
                />
                معاف از ارزش افزوده
              </label>

              <Alert tone="info">
                قیمت سایت شامل مالیات است و مالیات در فاکتور جدا نوشته می‌شود. سود شرکا از
                مبلغ بدون مالیات حساب می‌شود.
              </Alert>

              <Field
                label="سقف اعتبار هر واحد"
                hint="خالی بگذارید تا این کالا اعتبار ندهد."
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
            </>
          )}

          {step === 4 && (
            <>
              <Field label="وضعیت" required error={fieldError(save.error, "status")}>
                {(props) => (
                  <select
                    {...props}
                    className={inputClass}
                    value={state.status}
                    onChange={(event) => set("status", event.target.value as ItemStatus)}
                  >
                    {(options.data?.statuses ?? []).map((row) => (
                      <option key={row.value} value={row.value}>
                        {row.label}
                      </option>
                    ))}
                  </select>
                )}
              </Field>

              <Field
                label="رفتار در ناموجودی"
                error={fieldError(save.error, "out_of_stock_behavior")}
              >
                {(props) => (
                  <select
                    {...props}
                    className={inputClass}
                    value={state.out_of_stock_behavior}
                    onChange={(event) =>
                      set(
                        "out_of_stock_behavior",
                        event.target.value as OutOfStockBehavior,
                      )
                    }
                  >
                    {(options.data?.out_of_stock_behaviors ?? []).map((row) => (
                      <option key={row.value} value={row.value}>
                        {row.label}
                      </option>
                    ))}
                  </select>
                )}
              </Field>

              <Alert tone="info">
                تصاویر و گروه‌های مجاز برای دیدن، در مرحله بعدی ساخت پنل اضافه می‌شوند.
              </Alert>
            </>
          )}
        </div>
      </>
    </Modal>
  );
}

function Stepper({
  current,
  onChange,
}: {
  current: number;
  onChange: (step: number) => void;
}) {
  return (
    <ol className="flex flex-wrap gap-2">
      {STEPS.map((label, index) => (
        <li key={label}>
          <button
            type="button"
            onClick={() => onChange(index)}
            aria-current={index === current ? "step" : undefined}
            className={cn(
              "rounded-xl px-3 py-1.5 text-xs font-medium transition",
              index === current
                ? "bg-brand text-white"
                : "bg-page-tint text-ink-muted hover:text-ink",
            )}
          >
            {index + 1}. {label}
          </button>
        </li>
      ))}
    </ol>
  );
}
