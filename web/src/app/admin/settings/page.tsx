"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { useSaveShopSettings, useShopSettings } from "@/lib/api/pricing";

/**
 * تنظیم‌های سراسری.
 *
 * در این مرحله فقط یک تنظیم دارد. با آمدن ارسال و مالیات و پیامک همین
 * صفحه رشد می‌کند؛ کلیدها از پاسخ سرور می‌آیند، نه از فهرست دستی اینجا.
 *
 * @see docs/SPEC.md بخش ۸
 */
const DESCRIPTIONS: Record<string, { label: string; help: string }> = {
  "limits.count_package_components": {
    label: "اجزای پکیج در سقف خرید محصول شمرده شوند",
    help: "خاموش (پیش‌فرض): سقف پکیج جدا از سقف محصولات داخل آن است. روشن: خرید یک پکیج، سهمیه ماهانه محصولات داخلش را هم مصرف می‌کند.",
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
        {Object.entries(values).map(([key, value]) => {
          const meta = DESCRIPTIONS[key];

          return (
            <label key={key} className="flex cursor-pointer items-start gap-3 p-4">
              <input
                type="checkbox"
                className="mt-0.5 size-4 accent-current"
                checked={value === true}
                onChange={(event) =>
                  setValues((old) => ({ ...old, [key]: event.target.checked }))
                }
              />

              <span className="min-w-0 flex-1">
                <span className="block text-sm font-medium">{meta?.label ?? key}</span>
                {meta !== undefined && (
                  <span className="text-ink-muted mt-1 block text-xs leading-5">
                    {meta.help}
                  </span>
                )}
              </span>
            </label>
          );
        })}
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
