"use client";

import { useEffect, useRef, useState } from "react";

import { IconChevronDown, IconLogout, IconUser } from "@/components/shop/icons";
import { useAuth, useLogout } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * کاربر وارد‌شده، در نوار بالای پنل.
 *
 * یک قرص کوچک (آواتار، نام و نقش) که با کلیک یک کارت شناور باز می‌کند:
 * نام، موبایل، نقش و «خروج از حساب». خروج داخل کارت است و نه کنار
 * لینک‌های صفحه: دکمه‌ای که کل نشست را می‌بندد نباید با یک کلیک
 * اشتباهی زده شود.
 *
 * روی گوشی فقط آواتار دیده می‌شود تا نوار بالا جا بماند. با کلیک بیرون
 * یا Escape بسته می‌شود.
 */
export function UserMenu() {
  const { user } = useAuth();
  const logout = useLogout();
  const [open, setOpen] = useState(false);
  const root = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;

    function onPointer(event: PointerEvent) {
      if (root.current !== null && !root.current.contains(event.target as Node)) {
        setOpen(false);
      }
    }

    function onKey(event: KeyboardEvent) {
      if (event.key === "Escape") setOpen(false);
    }

    document.addEventListener("pointerdown", onPointer);
    document.addEventListener("keydown", onKey);

    return () => {
      document.removeEventListener("pointerdown", onPointer);
      document.removeEventListener("keydown", onKey);
    };
  }, [open]);

  if (user === null || user === undefined) {
    return null;
  }

  const name = user.name ?? user.mobile;

  return (
    <div ref={root} className="relative">
      <button
        type="button"
        onClick={() => setOpen((value) => !value)}
        aria-haspopup="menu"
        aria-expanded={open}
        className={cn(
          "flex items-center gap-2.5 rounded-full bg-white/10 py-1 ps-1 pe-3 text-start transition",
          "hover:bg-white/15 focus-visible:ring-2 focus-visible:ring-white/40 focus-visible:outline-none",
          open && "bg-white/20",
        )}
      >
        <span className="grid size-8 shrink-0 place-items-center rounded-full bg-white/20 text-white">
          <IconUser className="size-4.5" />
        </span>

        <span className="hidden min-w-0 sm:block">
          <span className="block max-w-32 truncate text-[13px] leading-4 font-medium text-white">
            {name}
          </span>
          <span className="block max-w-32 truncate text-[11px] leading-4 text-white/55">
            {user.type_label}
          </span>
        </span>

        <IconChevronDown
          className={cn(
            "hidden size-3.5 text-white/60 transition-transform sm:block",
            open && "rotate-180",
          )}
        />
      </button>

      {open && (
        <div
          role="menu"
          className="enter-fade absolute end-0 top-full z-40 mt-2 w-64 overflow-hidden rounded-3xl bg-white text-slate-800 shadow-2xl ring-1 ring-black/5"
        >
          <div className="flex items-center gap-3 bg-slate-50 px-4 py-4">
            <span className="bg-brand text-brand-fg grid size-11 shrink-0 place-items-center rounded-2xl text-white">
              <IconUser className="size-5" />
            </span>

            <span className="min-w-0">
              <span className="block truncate text-sm font-bold">{name}</span>
              <span className="block truncate text-xs text-slate-500">
                {user.type_label}
              </span>
              {user.name !== null && (
                <span
                  className="block truncate text-xs text-slate-500"
                  dir="ltr"
                  data-numeric
                >
                  {toPersianDigits(user.mobile)}
                </span>
              )}
            </span>
          </div>

          <button
            type="button"
            role="menuitem"
            onClick={() => logout.mutate()}
            disabled={logout.isPending}
            className="flex w-full items-center gap-3 px-4 py-3.5 text-sm text-red-700 transition hover:bg-red-50 disabled:opacity-50"
          >
            <IconLogout className="size-4.5" />
            {logout.isPending ? "در حال خروج…" : "خروج از حساب"}
          </button>
        </div>
      )}
    </div>
  );
}
