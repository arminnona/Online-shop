"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { useSaveShopSettings, useShopSettings } from "@/lib/api/pricing";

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
  | { kind: "number" }
  | { kind: "choice"; choices: { value: string; label: string }[] };

type SettingMeta = { label: string; help: string } & SettingKind;

const DESCRIPTIONS: Record<string, SettingMeta> = {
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
        {Object.entries(values).map(([key, value]) => (
          <SettingRow
            key={key}
            settingKey={key}
            value={value}
            onChange={(next) => setValues((old) => ({ ...old, [key]: next }))}
          />
        ))}
      </section>

      <div className="flex justify-end">
        <Button
          disabled={!dirty}
          loading={save.isPending}
          onClick={() => save.mutate(values)}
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
      ) : (
        <input
          type="number"
          min={0}
          dir="ltr"
          className={inputClass + " w-28"}
          aria-label={meta.label}
          value={String(value ?? 0)}
          onChange={(event) =>
            onChange(event.target.value === "" ? 0 : Number(event.target.value))
          }
        />
      )}
    </div>
  );
}
