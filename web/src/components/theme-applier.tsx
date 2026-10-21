"use client";

import { usePathname } from "next/navigation";
import { useEffect } from "react";

import { useBrand } from "@/lib/api/shop";
import {
  applyColorScheme,
  applyTheme,
  buildThemeCache,
  readThemeCache,
  writeThemeCache,
} from "@/lib/theme";

/**
 * رنگ تم فروشگاه و ادمین را از تنظیمات می‌گیرد و روی `<html>` می‌نویسد.
 *
 * آخرین مقدار در localStorage می‌ماند و اسکریپت ضدپرش در `<head>` پیش از
 * اولین رنگ‌آمیزی آن را می‌نویسد؛ این کامپوننت فقط بعد از رسیدن داده
 * آن را به‌روز می‌کند. بدون رنگ تنظیم‌شده هیچ متغیری نوشته نمی‌شود.
 */
export function ThemeApplier() {
  const brand = useBrand();
  const pathname = usePathname();
  const inAdmin = pathname.startsWith("/admin");

  const loaded = brand.data !== undefined;
  const shop = brand.data?.shop_color ?? null;
  const admin = brand.data?.admin_color ?? null;

  useEffect(() => applyColorScheme(inAdmin), [inAdmin]);

  useEffect(() => {
    if (loaded) {
      const cache = buildThemeCache(shop, admin);
      writeThemeCache(cache);
      applyTheme(cache, inAdmin);
      return;
    }

    const cached = readThemeCache();
    if (cached !== null) applyTheme(cached, inAdmin);
  }, [loaded, shop, admin, inAdmin]);

  return null;
}
