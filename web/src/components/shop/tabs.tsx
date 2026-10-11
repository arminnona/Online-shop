"use client";

import { useId, useState, type ReactNode } from "react";

import { cn } from "@/lib/cn";

/**
 * تب‌های محتوا.
 *
 * **تبِ خالی ساخته نمی‌شود.** هر تب یک `when` دارد و تب‌هایی که محتوا
 * ندارند از فهرست بیرون می‌افتند — سه عنوان که دوتایش خالی باز شود،
 * بدتر از نداشتن تب است.
 *
 * اگر فقط **یک** تب بماند، نوار تب اصلاً کشیده نمی‌شود و محتوا مستقیم
 * با یک تیتر معمولی می‌آید: نوار تبی که یک گزینه دارد، فقط فضا می‌گیرد.
 *
 * ناوبری با صفحه‌کلید از قاعده ARIA پیروی می‌کند: پیکان چپ و راست بین
 * تب‌ها می‌رود — و در راست‌به‌چپ جهتشان برعکس است.
 *
 * @see docs/SPEC.md بخش ۲۰
 */
export type Tab = { key: string; label: string; when: boolean; body: ReactNode };

export function Tabs({ tabs }: { tabs: Tab[] }) {
  const base = useId();
  const usable = tabs.filter((one) => one.when);

  const [activeKey, setActiveKey] = useState(usable[0]?.key ?? "");

  if (usable.length === 0) {
    return null;
  }

  if (usable.length === 1) {
    return (
      <section className="space-y-3">
        <h2 className="text-lg font-bold">{usable[0].label}</h2>
        {usable[0].body}
      </section>
    );
  }

  const index = Math.max(
    0,
    usable.findIndex((one) => one.key === activeKey),
  );
  const active = usable[index];

  const move = (step: number) => {
    const next = (index + step + usable.length) % usable.length;
    setActiveKey(usable[next].key);
  };

  return (
    <section className="space-y-4">
      <div
        role="tablist"
        aria-label="بخش‌های کالا"
        className="bg-brand-tint no-scrollbar inline-flex max-w-full gap-1 overflow-x-auto rounded-2xl p-1"
        onKeyDown={(event) => {
          // در راست‌به‌چپ، پیکان چپ یعنی «جلوتر».
          if (event.key === "ArrowLeft") move(1);
          if (event.key === "ArrowRight") move(-1);
        }}
      >
        {usable.map((tab) => {
          const on = tab.key === active.key;

          return (
            <button
              key={tab.key}
              type="button"
              role="tab"
              id={`${base}-tab-${tab.key}`}
              aria-selected={on}
              aria-controls={`${base}-panel-${tab.key}`}
              tabIndex={on ? 0 : -1}
              onClick={() => setActiveKey(tab.key)}
              className={cn(
                "rounded-xl px-4 py-2 text-sm whitespace-nowrap transition",
                on
                  ? "bg-surface text-brand-fg ring-brand-line font-medium shadow-sm ring-1"
                  : "text-ink-muted hover:text-brand-fg",
              )}
            >
              {tab.label}
            </button>
          );
        })}
      </div>

      <div
        role="tabpanel"
        id={`${base}-panel-${active.key}`}
        aria-labelledby={`${base}-tab-${active.key}`}
        tabIndex={0}
      >
        {active.body}
      </div>
    </section>
  );
}
