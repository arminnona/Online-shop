"use client";

import { useState } from "react";

import { ThemeColorPicker } from "@/components/admin/theme-color-picker";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { formatCardNumber, PAYMENT_METHOD_LABELS } from "@/lib/api/payment-info";
import {
  useDeletePostLogo,
  useSaveShopSettings,
  useShopSettings,
  useUploadPostLogo,
} from "@/lib/api/pricing";
import { HEX_RE } from "@/lib/theme";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";

/**
 * تنظیم‌های سراسری.
 *
 * کلیدها از پاسخ سرور می‌آیند و فهرست اینجا فقط برچسب و نوع هر کلید
 * است. پس تنظیم تازه بک‌اند خودش در صفحه ظاهر می‌شود (با نام خامش) و
 * جا نمی‌ماند.
 *
 * سه تنظیم «پیش‌فرض کالای تازه» جای سه فیلد فرم محصول را گرفته‌اند.
 *
 * @see docs/SPEC.md بخش ۸ — docs/DECISIONS.md تصمیم ۶۷
 */
type SettingKind =
  | { kind: "boolean" }
  | { kind: "number"; scale?: number; unit?: string }
  | { kind: "text"; long?: boolean; placeholder?: string }
  | { kind: "choice"; choices: { value: string; label: string }[] };

type SettingMeta = { label: string; help: string } & SettingKind;

const DESCRIPTIONS: Record<string, SettingMeta> = {
  "tax.vat_rate_bp": {
    kind: "number",
    scale: 100,
    unit: "درصد",
    label: "نرخ مالیات بر ارزش افزوده",
    help: "درصد مالیاتی که روی کالاهای غیرمعاف محاسبه و در فاکتور نشان داده می‌شود (مثلاً ۱۰).",
  },
  "shipping.flat_rial": {
    kind: "number",
    scale: 10,
    unit: "تومان",
    label: "هزینه ثابت ارسال",
    help: "مبلغی که به هر سفارش به‌عنوان هزینه ارسال اضافه می‌شود. صفر یعنی ارسال رایگان.",
  },
  "orders.min_total_rial": {
    kind: "number",
    scale: 10,
    unit: "تومان",
    label: "حداقل مبلغ سفارش",
    help: "سفارشی که جمعش از این مبلغ کمتر باشد ثبت نمی‌شود. صفر یعنی بدون حداقل.",
  },
  "orders.auto_cancel_hours": {
    kind: "number",
    unit: "ساعت",
    label: "لغو خودکار سفارش پرداخت‌نشده",
    help: "اگر سفارش بعد از مهلت پرداخت به‌علاوه این تعداد ساعت هنوز هیچ پرداختی نداشته باشد، خودکار لغو و موجودی آزاد می‌شود. صفر یعنی خاموش.",
  },
  "loyalty.points_per_million_rial": {
    kind: "number",
    unit: "امتیاز",
    label: "امتیاز به ازای هر یک میلیون ریال خرید",
    help: "مشتری بعد از تسویه کامل سفارش (پول واقعاً رسیده و چک پاس‌نشده‌ای نمانده) به ازای هر یک میلیون ریال مبلغ خالص، این تعداد امتیاز می‌گیرد؛ کسر آن گرد به پایین می‌شود. صفر یعنی امتیازدهی خاموش.",
  },
  "loyalty.penalty_points_per_day": {
    kind: "number",
    unit: "امتیاز در روز",
    label: "جریمه امتیاز برای هر روز چک برگشتی",
    help: "از تاریخ برگشت چک تا تسویه بدهی، هر روز این تعداد امتیاز از مشتری کم می‌شود (بدون سقف). صفر یعنی جریمه خاموش.",
  },
  "brand.name": {
    kind: "text",
    label: "نام فروشگاه",
    help: "در هدر سایت، فاکتور و صفحه‌های فروشگاه نمایش داده می‌شود (حداکثر ۶۰ نویسه).",
  },
  "brand.tagline": {
    kind: "text",
    label: "شعار فروشگاه",
    help: "جمله کوتاه زیر نام فروشگاه (حداکثر ۱۲۰ نویسه).",
  },
  "brand.national_id": {
    kind: "text",
    label: "شناسه ملی شرکت",
    help: "روی فاکتور چاپ می‌شود.",
  },
  "brand.economic_code": {
    kind: "text",
    label: "کد اقتصادی",
    help: "روی فاکتور چاپ می‌شود.",
  },
  "brand.address": {
    kind: "text",
    long: true,
    label: "آدرس فروشگاه",
    help: "روی فاکتور چاپ می‌شود.",
  },
  "brand.phone": {
    kind: "text",
    label: "تلفن فروشگاه",
    help: "روی فاکتور چاپ می‌شود.",
  },
  "post.sender_name": {
    kind: "text",
    label: "نام فرستنده روی برچسب پست",
    help: "خالی یعنی نام فروشگاه.",
  },
  "post.sender_address": {
    kind: "text",
    long: true,
    label: "آدرس فرستنده روی برچسب پست",
    help: "خالی یعنی آدرس فروشگاه.",
  },
  "post.sender_phone": {
    kind: "text",
    label: "تلفن فرستنده روی برچسب پست",
    help: "خالی یعنی تلفن فروشگاه.",
  },
  "post.sender_postal_code": {
    kind: "text",
    label: "کد پستی فرستنده",
    help: "روی برچسب پست چاپ می‌شود.",
  },
  "post.sender_national_id": {
    kind: "text",
    label: "کد ملی فرستنده",
    help: "روی برچسب پست چاپ می‌شود؛ خالی یعنی شناسه ملی شرکت.",
  },
  "limits.count_package_components": {
    kind: "boolean",
    label: "اجزای پکیج در سقف خرید محصول شمرده شوند",
    help: "خاموش (پیش‌فرض): سقف پکیج جدا از سقف محصولات داخل آن است. روشن: خرید یک پکیج، سهمیه ماهانه محصولات داخلش را هم مصرف می‌کند.",
  },

  /*
   | این سه تنظیم جای سه فیلد در فرم محصول را گرفتند.
   |
   | برای بیشتر کالاها یکی هستند، پس پرسیدنشان در هر ثبت فقط یک تصمیم
   | اضافه بود. کالای تازه مقدار اینجا را می‌گیرد.
   */
  "catalog.default_out_of_stock_behavior": {
    kind: "choice",
    choices: [
      { value: "show_label", label: "با برچسب «ناموجود» نمایش داده شود" },
      { value: "hide", label: "از فهرست فروشگاه حذف شود" },
    ],
    label: "رفتار کالای تازه در ناموجودی",
    help: "وقتی موجودی آزاد یک کالا صفر شود، در فروشگاه چه اتفاقی بیفتد.",
  },

  "catalog.default_low_stock_threshold": {
    kind: "number",
    label: "آستانه هشدار کمبود برای کالای تازه",
    help: "وقتی موجودی از این عدد کمتر شود، در داشبورد هشدار داده می‌شود. صفر یعنی بدون هشدار.",
  },

  "inventory.default_allocation_strategy": {
    kind: "choice",
    choices: [
      { value: "equal_round_robin", label: "مساوی با چرخش" },
      { value: "proportional_to_stock", label: "به نسبت موجودی" },
      { value: "priority", label: "اولویت‌دار" },
      { value: "first_in_first_out", label: "اول‌ورود (FIFO)" },
    ],
    label: "روش کسر موجودی بین مالک‌ها",
    help: "کالای تازه همین روش را می‌گیرد؛ روش یک کالای مشخص را از ویرایش گروهی در فهرست محصول‌ها عوض کنید.",
  },
};

export default function SettingsPage() {
  const settings = useShopSettings();
  const save = useSaveShopSettings();

  if (settings.isLoading || settings.data === undefined) {
    return (
      <div className="space-y-6">
        <h1 className="text-brand text-2xl font-bold">تنظیمات</h1>
        {settings.isError ? (
          <Alert tone="error">{errorMessage(settings.error)}</Alert>
        ) : (
          <LoadingBlock />
        )}
      </div>
    );
  }

  return <SettingsFields initial={settings.data} save={save} />;
}

/**
 * مقدار اولیه از داده بارگذاری‌شده می‌آید، نه از `useEffect` — همان
 * الگوی فرم‌های دیگر پنل.
 */
function SettingsFields({
  initial,
  save,
}: {
  initial: Record<string, unknown>;
  save: ReturnType<typeof useSaveShopSettings>;
}) {
  const [values, setValues] = useState<Record<string, unknown>>(initial);

  const dirty = Object.keys(values).some((key) => values[key] !== initial[key]);
  const generalEntries = Object.entries(values).filter(
    ([key]) =>
      !key.startsWith("payment.") &&
      !key.startsWith("theme.") &&
      // لوگو با آپلود عوض می‌شود، نه با ذخیرهٔ فرم.
      key !== "post.logo_path" &&
      // کلید قدیمی؛ تنها منبع رنگ فروشگاه حالا theme.shop_color است.
      key !== "brand.primary_color",
  );
  const themeInvalid = ["theme.shop_color", "theme.admin_color"].some((key) => {
    const v = String(values[key] ?? "");
    return v !== "" && !HEX_RE.test(v);
  });
  const cardDigits = String(values["payment.card_number"] ?? "").replace(/\D/g, "");
  const cardInvalid = cardDigits !== "" && cardDigits.length !== 16;
  const set = (key: string, next: unknown) =>
    setValues((old) => ({ ...old, [key]: next }));

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-brand text-2xl font-bold">تنظیمات</h1>
        <p className="text-ink-muted mt-1 text-sm">
          تنظیم‌هایی که روی قاعده‌های کسب‌وکار اثر می‌گذارند و بعد از راه‌اندازی دوباره هم
          می‌مانند.
        </p>
      </header>

      {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}
      {save.isSuccess && !dirty && <Alert tone="success">تنظیمات ذخیره شد.</Alert>}

      <section className="plain-surface divide-line divide-y rounded-2xl">
        {generalEntries.map(([key, value]) => (
          <SettingRow
            key={key}
            settingKey={key}
            value={value}
            onChange={(next) => setValues((old) => ({ ...old, [key]: next }))}
          />
        ))}
      </section>

      <section className="plain-surface space-y-4 rounded-2xl p-4">
        <div>
          <h2 className="font-bold">رنگ و تم</h2>
          <p className="text-ink-muted mt-1 text-xs leading-5">
            رنگ پایه را انتخاب کنید؛ بقیهٔ رنگ‌ها (سایه‌ها، گرادیان‌ها، دکمه‌ها) خودکار
            ساخته می‌شوند. خالی یعنی رنگ پیش‌فرض. بعد از «ذخیره» اعمال می‌شود.
          </p>
        </div>

        <ThemeColorPicker
          label="رنگ تم فروشگاه"
          kind="shop"
          value={String(values["theme.shop_color"] ?? "")}
          onChange={(next) => set("theme.shop_color", next)}
        />
        <ThemeColorPicker
          label="رنگ تم پنل ادمین"
          kind="admin"
          value={String(values["theme.admin_color"] ?? "")}
          onChange={(next) => set("theme.admin_color", next)}
        />
      </section>

      <PostLogoSection path={String(initial["post.logo_path"] ?? "")} />

      <section className="plain-surface space-y-4 rounded-2xl p-4">
        <div>
          <h2 className="font-bold">اطلاعات پرداخت</h2>
          <p className="text-ink-muted mt-1 text-xs leading-5">
            این اطلاعات در صفحه پرداخت و صفحه سفارش به مشتری نشان داده می‌شود.
          </p>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field
            label="شماره کارت (۱۶ رقم)"
            error={cardInvalid ? "شماره کارت باید ۱۶ رقم باشد." : undefined}
          >
            {(props) => (
              <input
                {...props}
                dir="ltr"
                inputMode="numeric"
                className={inputClass}
                placeholder="0000-0000-0000-0000"
                value={formatCardNumber(
                  toEnglishDigits(String(values["payment.card_number"] ?? "")),
                )}
                onChange={(event) =>
                  set(
                    "payment.card_number",
                    toEnglishDigits(event.target.value).replace(/\D/g, "").slice(0, 16),
                  )
                }
              />
            )}
          </Field>

          <Field label="نام صاحب کارت">
            {(props) => (
              <input
                {...props}
                className={inputClass}
                value={String(values["payment.card_holder"] ?? "")}
                onChange={(event) => set("payment.card_holder", event.target.value)}
              />
            )}
          </Field>

          <Field label="چک به نام چه کسی صادر شود">
            {(props) => (
              <input
                {...props}
                className={inputClass}
                value={String(values["payment.cheque_payee"] ?? "")}
                onChange={(event) => set("payment.cheque_payee", event.target.value)}
              />
            )}
          </Field>

          <Field label="توضیح چک">
            {(props) => (
              <input
                {...props}
                className={inputClass}
                value={String(values["payment.cheque_note"] ?? "")}
                onChange={(event) => set("payment.cheque_note", event.target.value)}
              />
            )}
          </Field>

          <Field label="توضیح فیش" className="sm:col-span-2">
            {(props) => (
              <textarea
                {...props}
                rows={2}
                className={inputClass}
                value={String(values["payment.receipt_note"] ?? "")}
                onChange={(event) => set("payment.receipt_note", event.target.value)}
              />
            )}
          </Field>

          {Object.entries(PAYMENT_METHOD_LABELS).map(([method, label]) => (
            <Field
              key={method}
              label={`راهنمای پرداخت: ${label}`}
              className="sm:col-span-2"
            >
              {(props) => (
                <textarea
                  {...props}
                  rows={2}
                  className={inputClass}
                  value={String(values[`payment.instructions.${method}`] ?? "")}
                  onChange={(event) =>
                    set(`payment.instructions.${method}`, event.target.value)
                  }
                />
              )}
            </Field>
          ))}
        </div>

        {cardDigits.length === 16 && (
          <p className="text-ink-muted text-xs" data-numeric>
            نمایش به مشتری: {toPersianDigits(formatCardNumber(cardDigits))}
          </p>
        )}
      </section>

      <div className="flex justify-end">
        <Button
          disabled={!dirty || cardInvalid || themeInvalid}
          loading={save.isPending}
          onClick={() => save.mutate(withoutLogo(values))}
        >
          ذخیره
        </Button>
      </div>
    </div>
  );
}

/**
 * یک ردیف تنظیم، بر اساس نوعش.
 *
 * نوع از `DESCRIPTIONS` می‌آید و نه از خود مقدار: یک تنظیم عددی که
 * فعلاً صفر است، با حدس زدن از روی مقدار، تیک‌دار نشان داده می‌شد.
 * کلید ناشناخته هم ردیف خام می‌گیرد تا تنظیم تازه بک‌اند بی‌صدا ناپدید
 * نشود.
 */
function SettingRow({
  settingKey,
  value,
  onChange,
}: {
  settingKey: string;
  value: unknown;
  onChange: (value: unknown) => void;
}) {
  const meta = DESCRIPTIONS[settingKey];

  const caption = (
    <span className="min-w-0 flex-1">
      <span className="block text-sm font-medium">{meta?.label ?? settingKey}</span>
      {meta !== undefined && (
        <span className="text-ink-muted mt-1 block text-xs leading-5">{meta.help}</span>
      )}
    </span>
  );

  if (meta === undefined || meta.kind === "boolean") {
    return (
      <label className="flex cursor-pointer items-start gap-3 p-4">
        <input
          type="checkbox"
          className="mt-0.5 size-4 accent-current"
          checked={value === true}
          onChange={(event) => onChange(event.target.checked)}
        />
        {caption}
      </label>
    );
  }

  return (
    <div className="flex flex-wrap items-start gap-3 p-4">
      {caption}

      {meta.kind === "choice" ? (
        <select
          className={inputClass + " w-auto min-w-56"}
          aria-label={meta.label}
          value={String(value ?? "")}
          onChange={(event) => onChange(event.target.value)}
        >
          {meta.choices.map((choice) => (
            <option key={choice.value} value={choice.value}>
              {choice.label}
            </option>
          ))}
        </select>
      ) : meta.kind === "text" ? (
        meta.long === true ? (
          <textarea
            className={inputClass + " min-h-20 w-full sm:w-96"}
            aria-label={meta.label}
            value={String(value ?? "")}
            onChange={(event) => onChange(event.target.value)}
          />
        ) : (
          <input
            type="text"
            className={inputClass + " w-full sm:w-72"}
            aria-label={meta.label}
            placeholder={meta.placeholder}
            value={String(value ?? "")}
            onChange={(event) => onChange(event.target.value)}
          />
        )
      ) : (
        <NumberSetting
          label={meta.label}
          value={typeof value === "number" ? value : 0}
          scale={meta.scale ?? 1}
          unit={meta.unit}
          onChange={onChange}
        />
      )}
    </div>
  );
}

/**
 * مقدار ذخیره‌شده با `scale` به واحد نمایشی تبدیل می‌شود (ریال ← تومان،
 * بی‌پی ← درصد). تایپ در پیش‌نویس محلی است و با خروج از فیلد ثبت می‌شود؛
 * وگرنه تایپ «1.» وسط راه به «1» گرد می‌شد. ارقام فارسی هم پذیرفته می‌شود.
 */
function NumberSetting({
  label,
  value,
  scale,
  unit,
  onChange,
}: {
  label: string;
  value: number;
  scale: number;
  unit?: string;
  onChange: (value: unknown) => void;
}) {
  const shown = String(value / scale);
  const [draft, setDraft] = useState<string | null>(null);

  const commit = () => {
    if (draft === null) return;
    const parsed = Number(
      toEnglishDigits(draft)
        .replace(/[,٬\s]/g, "")
        .replace("٫", "."),
    );
    if (draft.trim() !== "" && Number.isFinite(parsed) && parsed >= 0) {
      onChange(Math.round(parsed * scale));
    }
    setDraft(null);
  };

  return (
    <div className="flex items-center gap-2">
      <input
        type="text"
        inputMode="decimal"
        dir="ltr"
        className={inputClass + " w-32"}
        aria-label={label}
        value={draft ?? shown}
        onChange={(event) => setDraft(event.target.value)}
        onBlur={commit}
        onKeyDown={(event) => {
          if (event.key === "Enter") commit();
        }}
      />
      {unit !== undefined && <span className="text-ink-muted text-xs">{unit}</span>}
    </div>
  );
}

/** مسیر لوگو با ذخیرهٔ فرم نمی‌رود؛ مقدار کهنهٔ صفحه نباید روی فایل تازه بنشیند. */
function withoutLogo(values: Record<string, unknown>): Record<string, unknown> {
  const rest = { ...values };
  delete rest["post.logo_path"];
  return rest;
}

/** لوگوی «خروجی پست»؛ فایل همان لحظه آپلود می‌شود. */
function PostLogoSection({ path }: { path: string }) {
  const upload = useUploadPostLogo();
  const remove = useDeletePostLogo();

  return (
    <section className="plain-surface space-y-3 rounded-2xl p-4">
      <div>
        <h2 className="font-bold">لوگوی برچسب پست</h2>
        <p className="text-ink-muted mt-1 text-xs leading-5">
          بالای هر برچسب «خروجی پست» چاپ می‌شود. تصویر سیاه‌وسفید یا با زمینهٔ روشن بهتر
          چاپ می‌شود. مشخصات فرستنده در همین صفحه، بخش «post»، تنظیم می‌شود.
        </p>
      </div>

      {(upload.isError || remove.isError) && (
        <Alert tone="error">{errorMessage(upload.error ?? remove.error)}</Alert>
      )}

      <div className="flex flex-wrap items-center gap-3">
        {path !== "" ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img
            src={`/files/${path}`}
            alt="لوگوی پست"
            className="h-16 rounded border p-1"
          />
        ) : (
          <span className="text-ink-muted text-sm">لوگویی انتخاب نشده.</span>
        )}

        <label className="border-line hover:bg-page-tint cursor-pointer rounded-xl border px-3 py-1.5 text-sm">
          {upload.isPending
            ? "در حال آپلود…"
            : path !== ""
              ? "تعویض لوگو"
              : "انتخاب لوگو"}
          <input
            type="file"
            accept="image/png,image/jpeg,image/webp"
            className="sr-only"
            onChange={(event) => {
              const file = event.target.files?.[0];
              if (file !== undefined) upload.mutate(file);
              event.target.value = "";
            }}
          />
        </label>

        {path !== "" && (
          <Button
            variant="ghost"
            size="sm"
            loading={remove.isPending}
            onClick={() => remove.mutate()}
          >
            حذف
          </Button>
        )}
      </div>
    </section>
  );
}
