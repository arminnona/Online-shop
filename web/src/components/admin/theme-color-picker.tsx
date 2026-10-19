"use client";

import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import {
  ADMIN_PRESETS,
  adminPalette,
  DEFAULT_ADMIN_COLOR,
  DEFAULT_SHOP_COLOR,
  HEX_RE,
  onColor,
  SHOP_PRESETS,
  shopPalette,
} from "@/lib/theme";

/**
 * انتخابگر رنگ تم: ورودی color + کد hex + چهار رنگ پیشنهادی + پیش‌نمایش.
 * مقدار خالی یعنی «پیش‌فرض داخلی».
 */
export function ThemeColorPicker({
  label,
  kind,
  value,
  onChange,
}: {
  label: string;
  kind: "shop" | "admin";
  value: string;
  onChange: (value: string) => void;
}) {
  const presets = kind === "admin" ? ADMIN_PRESETS : SHOP_PRESETS;
  const fallback = kind === "admin" ? DEFAULT_ADMIN_COLOR : DEFAULT_SHOP_COLOR;
  const invalid = value !== "" && !HEX_RE.test(value);
  const effective = HEX_RE.test(value) ? value : fallback;

  return (
    <div className="border-line space-y-3 rounded-xl border p-3">
      <div className="flex flex-wrap items-center gap-3">
        <span className="min-w-0 flex-1 text-sm font-medium">{label}</span>

        <input
          type="color"
          aria-label={`${label} (انتخاب)`}
          className="border-line h-9 w-12 cursor-pointer rounded-lg border bg-transparent p-0.5"
          value={effective}
          onChange={(event) => onChange(event.target.value)}
        />
        <input
          type="text"
          dir="ltr"
          aria-label={`${label} (کد رنگ)`}
          className={inputClass + " w-32"}
          placeholder={fallback}
          maxLength={7}
          value={value}
          onChange={(event) => {
            const v = event.target.value.trim();
            onChange(v === "" || v.startsWith("#") ? v : "#" + v);
          }}
        />
        <Button
          variant="secondary"
          size="sm"
          disabled={value === ""}
          onClick={() => onChange("")}
        >
          بازگشت به پیش‌فرض
        </Button>
      </div>

      {invalid && (
        <p className="text-xs text-red-600">کد رنگ باید به شکل #RRGGBB باشد.</p>
      )}

      <div className="flex flex-wrap items-center gap-2">
        <span className="text-ink-muted text-xs">پیشنهاد:</span>
        {presets.map((preset) => (
          <button
            key={preset.color}
            type="button"
            onClick={() => onChange(preset.color)}
            className={
              "flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs transition " +
              (value.toLowerCase() === preset.color
                ? "border-current font-bold"
                : "border-line")
            }
          >
            <span className="size-4 rounded-full" style={{ background: preset.color }} />
            {preset.name}
          </button>
        ))}
      </div>

      <ThemePreview kind={kind} color={effective} />
    </div>
  );
}

/** پیش‌نمایش زنده، بدون دست زدن به تم واقعی صفحه. */
function ThemePreview({ kind, color }: { kind: "shop" | "admin"; color: string }) {
  if (kind === "shop") {
    const p = shopPalette(color);
    const brand = p["--st-brand"] ?? color;
    const soft = p["--st-soft"] ?? color;

    return (
      <div className="border-line flex flex-wrap items-center gap-3 rounded-xl border p-3">
        <span
          className="rounded-lg px-4 py-1.5 text-xs font-bold text-white"
          style={{ background: `linear-gradient(135deg, ${brand}, ${soft})` }}
        >
          افزودن به سبد
        </span>
        <span className="text-xs font-bold" style={{ color: brand }}>
          پیوند و عنوان
        </span>
        <span
          className="rounded-full px-2 py-0.5 text-[10px]"
          style={{ background: `color-mix(in oklab, ${brand} 14%, white)`, color: brand }}
        >
          برچسب
        </span>
      </div>
    );
  }

  const p = adminPalette(color);
  const teal = p["--at-teal"] ?? color;

  return (
    <div
      className="flex flex-wrap items-center gap-3 rounded-xl p-3"
      style={{
        background: `linear-gradient(152deg, ${p["--at-from"]}, ${p["--at-shell"]} 50%, ${p["--at-to"]})`,
      }}
    >
      <span className="rounded-xl border border-white/25 bg-white/15 px-3 py-1.5 text-xs font-bold text-white">
        آیتم فعال
      </span>
      <span
        className="rounded-lg px-3 py-1.5 text-xs font-bold text-white"
        style={{
          background: `linear-gradient(135deg, ${p["--at-btn-from"]}, ${p["--at-btn-to"]})`,
        }}
      >
        دکمه
      </span>
      <span
        className="rounded-lg px-3 py-1.5 text-xs font-bold"
        style={{
          background: `linear-gradient(115deg, ${teal}, ${p["--at-hero-mid"]}, #dfc5a4)`,
          color: onColor(teal),
        }}
      >
        کارت اصلی
      </span>
    </div>
  );
}
