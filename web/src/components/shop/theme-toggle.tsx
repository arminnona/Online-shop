"use client";

import { useSyncExternalStore } from "react";

import { cn } from "@/lib/cn";

/**
 * کلید حالت روشن و تاریک.
 *
 * **سه حالت دارد و نه دو:** «مثل سیستم»، روشن، تاریک. حالت پیش‌فرض
 * همان سیستم است، چون کسی که گوشی‌اش شب خودکار تاریک می‌شود، انتظار
 * دارد این سایت هم همان کار را بکند. دو حالتی کردنش یعنی مجبور کردن
 * کاربر به یک انتخاب دائمی برای چیزی که سیستمش بهتر می‌داند.
 *
 * انتخاب روی `<html data-theme>` می‌نشیند و در `localStorage` می‌ماند.
 * توکن‌های رنگ خودشان هر دو حالت را می‌شناسند (globals.css)، پس اینجا
 * فقط یک صفت عوض می‌شود و هیچ رنگی دوباره تعریف نمی‌شود.
 *
 * **نوشتن در DOM بیرون از React انجام می‌شود** و حالت هم با
 * `useSyncExternalStore` از همان DOM خوانده می‌شود، نه از یک state
 * موازی. دلیلش اسکریپت ضدپرش در `layout` است که پیش از اولین رنگ‌آمیزی
 * همین صفت را می‌نویسد؛ اگر React حالت خودش را جدا نگه می‌داشت، آن دو
 * از هم فاصله می‌گرفتند.
 *
 * @see docs/SPEC.md بخش ۲۰
 */

export const THEME_KEY = "shop.theme";

type Theme = "system" | "light" | "dark";

const OPTIONS: { value: Theme; label: string; title: string }[] = [
  { value: "light", label: "☀", title: "روشن" },
  { value: "system", label: "◐", title: "مثل سیستم" },
  { value: "dark", label: "☾", title: "تاریک" },
];

function readTheme(): Theme {
  const attribute = document.documentElement.getAttribute("data-theme");

  return attribute === "light" || attribute === "dark" ? attribute : "system";
}

function applyTheme(theme: Theme): void {
  const root = document.documentElement;

  if (theme === "system") {
    root.removeAttribute("data-theme");
  } else {
    root.setAttribute("data-theme", theme);
  }

  try {
    window.localStorage.setItem(THEME_KEY, theme);
  } catch {
    // حافظه مرورگر می‌تواند پر یا خاموش باشد؛ انتخاب همین نشست کار می‌کند.
  }

  // به شنونده‌های `useSyncExternalStore` بگو چیزی عوض شد.
  window.dispatchEvent(new Event("themechange"));
}

function subscribe(onChange: () => void): () => void {
  window.addEventListener("themechange", onChange);
  return () => window.removeEventListener("themechange", onChange);
}

export function ThemeToggle({ className }: { className?: string }) {
  // تصویر سمت سرور `null` است: سرور نمی‌داند مرورگر چه حالتی دارد و
  // حدس زدنش یعنی یک لحظه دکمه اشتباه.
  const theme = useSyncExternalStore(subscribe, readTheme, () => null);

  return (
    <div
      className={cn(
        "border-line bg-surface/50 inline-flex rounded-2xl border p-0.5",
        className,
      )}
      role="radiogroup"
      aria-label="حالت نمایش"
    >
      {OPTIONS.map((option) => {
        const on = theme === option.value;

        return (
          <button
            key={option.value}
            type="button"
            role="radio"
            aria-checked={on}
            title={option.title}
            aria-label={option.title}
            onClick={() => applyTheme(option.value)}
            className={cn(
              "grid size-7 place-items-center rounded-xl text-xs transition",
              on ? "bg-brand text-white" : "text-ink-muted hover:bg-page-tint",
            )}
          >
            <span aria-hidden>{option.label}</span>
          </button>
        );
      })}
    </div>
  );
}
