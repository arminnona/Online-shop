import { serverGet } from "@/lib/api/server";
import { DEFAULT_SHOP_COLOR, HEX_RE } from "@/lib/theme";

/**
 * رنگ تم فروشگاه از تنظیمات، برای جاهایی که CSS به آن‌ها نمی‌رسد: نماد اپ،
 * مانیفست و رنگ نوار وضعیت گوشی. فقط سمت سرور؛ بدون تنظیم، رنگ پیش‌فرض.
 */
export async function shopColor(): Promise<string> {
  const brand = await serverGet<{ brand: { shop_color: string | null } }>("/shop/brand");
  const color = brand?.data?.brand.shop_color ?? "";

  return HEX_RE.test(color) ? color : DEFAULT_SHOP_COLOR;
}

/** ترکیب رنگ hex با سفید (`amount` مثبت) یا سیاه (منفی)، بین ۰ و ۱. */
export function shade(hex: string, amount: number): string {
  const target = amount > 0 ? 255 : 0;
  const weight = Math.abs(amount);

  return `#${[1, 3, 5]
    .map((at) => {
      const channel = parseInt(hex.slice(at, at + 2), 16);
      return Math.round(channel + (target - channel) * weight)
        .toString(16)
        .padStart(2, "0");
    })
    .join("")}`;
}
