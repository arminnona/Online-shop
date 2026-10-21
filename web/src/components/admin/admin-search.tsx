"use client";

import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";

import { IconSearch } from "@/components/shop/icons";
import { Modal } from "@/components/ui/modal";
import { Spinner } from "@/components/ui/spinner";
import { useAdminSearch, type AdminSearchItem } from "@/lib/api/admin-search";
import { cn } from "@/lib/cn";
import { toEnglishDigits } from "@/lib/format";
import { useDebouncedValue } from "@/lib/use-debounced-value";

/**
 * جستجوی سراسری پنل: دکمهٔ بالای صفحه و میان‌بر Ctrl+K (یا ⌘K).
 *
 * سفارش با شماره، مشتری با نام یا موبایل، کالا با نام یا کد. با کلیدهای ↑ ↓ بین
 * نتیجه‌ها جابه‌جا شوید و Enter بزنید. هر گروه را سرور فقط برای کسی می‌فرستد که
 * دسترسی همان بخش را دارد.
 */
export function AdminSearch() {
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [term, setTerm] = useState("");
  const [active, setActive] = useState(0);

  const debounced = useDebouncedValue(toEnglishDigits(term));
  const result = useAdminSearch(debounced);

  const flat = useMemo(
    () => (result.data ?? []).flatMap((group) => group.items),
    [result.data],
  );

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k") {
        event.preventDefault();
        setOpen(true);
      }
    };

    window.addEventListener("keydown", onKey);

    return () => window.removeEventListener("keydown", onKey);
  }, []);

  const close = () => {
    setOpen(false);
    setTerm("");
    setActive(0);
  };

  const go = (item: AdminSearchItem) => {
    close();
    router.push(item.href);
  };

  const onKeyDown = (event: React.KeyboardEvent) => {
    if (event.key === "ArrowDown") {
      event.preventDefault();
      setActive((old) => Math.min(flat.length - 1, old + 1));
    } else if (event.key === "ArrowUp") {
      event.preventDefault();
      setActive((old) => Math.max(0, old - 1));
    } else if (event.key === "Enter" && flat[active] !== undefined) {
      event.preventDefault();
      go(flat[active]);
    }
  };

  const groups = result.data ?? [];
  // اندیس تخت هر نتیجه (برای انتخاب با کلید)؛ بدون تغییر متغیر در رندر.
  const offsets = groups.map((_, position) =>
    groups.slice(0, position).reduce((sum, group) => sum + group.items.length, 0),
  );
  const searching = debounced.trim().length >= 2;

  return (
    <>
      <button
        type="button"
        onClick={() => setOpen(true)}
        className="flex items-center gap-2 rounded-2xl border border-white/20 px-3 py-2 text-sm text-white/75 transition hover:bg-white/10 hover:text-white"
        aria-label="جستجوی سریع (Ctrl+K)"
      >
        <IconSearch className="size-4" />
        <span className="hidden sm:inline">جستجوی سریع</span>
        <kbd className="hidden rounded-md border border-white/25 px-1.5 text-[10px] text-white/60 md:inline">
          Ctrl K
        </kbd>
      </button>

      <Modal
        open={open}
        title="جستجوی سریع"
        description="شمارهٔ سفارش، نام یا موبایل مشتری، یا نام و کد کالا"
        onClose={close}
      >
        <div className="space-y-3" onKeyDown={onKeyDown}>
          <div className="relative">
            <IconSearch className="text-ink-muted pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2" />
            <input
              autoFocus
              value={term}
              onChange={(event) => {
                setTerm(event.target.value);
                setActive(0);
              }}
              placeholder="مثلاً ۰۹۱۲… یا شمارهٔ سفارش یا نام کالا"
              aria-label="جستجوی سراسری"
              className="border-line bg-surface focus:border-brand focus:ring-brand-ring w-full rounded-xl border py-2.5 ps-9 pe-3 text-sm outline-none focus:ring-3"
            />
          </div>

          {!searching && (
            <p className="text-ink-muted text-sm">حداقل دو نویسه بنویسید.</p>
          )}

          {searching && result.isFetching && result.data === undefined && (
            <Spinner className="text-ink-muted text-sm" />
          )}

          {searching && !result.isFetching && (result.data?.length ?? 0) === 0 && (
            <p className="text-ink-muted text-sm">چیزی پیدا نشد.</p>
          )}

          <div className="max-h-[22rem] space-y-3 overflow-y-auto">
            {groups.map((group, groupIndex) => (
              <section key={group.key}>
                <h3 className="text-ink-muted px-1 pb-1 text-xs font-medium">
                  {group.label}
                </h3>
                <ul>
                  {group.items.map((item, itemIndex) => {
                    const mine = offsets[groupIndex] + itemIndex;

                    return (
                      <li key={`${group.key}-${item.id}`}>
                        <button
                          type="button"
                          onClick={() => go(item)}
                          onMouseEnter={() => setActive(mine)}
                          className={cn(
                            "flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2 text-start text-sm transition",
                            active === mine ? "bg-brand-tint-2" : "hover:bg-page-tint",
                          )}
                        >
                          <span className="font-medium">{item.title}</span>
                          <span className="text-ink-muted truncate text-xs">
                            {item.subtitle}
                          </span>
                        </button>
                      </li>
                    );
                  })}
                </ul>
              </section>
            ))}
          </div>
        </div>
      </Modal>
    </>
  );
}
