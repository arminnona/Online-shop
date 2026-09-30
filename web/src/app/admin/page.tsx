import type { Metadata } from "next";

import { PanelPlaceholder } from "@/components/ui/panel-placeholder";

export const metadata: Metadata = {
  title: "پنل ادمین",
};

export default function Page() {
  return (
    <PanelPlaceholder
      title="پنل ادمین"
      description="داشبورد کارمندان: فروش امروز، سفارش‌های منتظر، معوق‌ها، چک‌های نزدیک سررسید و موجودی کم."
      items={[
        "کاتالوگ: دسته‌ها و مشخصات، محصولات، پکیج‌ها",
        "قیمت‌ها: ماتریس قیمت، جشنواره، سقف‌ها",
        "انبار: رسیدها، دسته‌های موجودی، حرکت‌ها و دفتر مالکیت",
        "سفارش‌ها (کانبان و لیست)، پرداخت‌ها و چک‌ها",
        "شرکا و تسویه‌ها، اعتبار، گزارش‌ها",
        "کاربران و نقش‌ها، لاگ تغییرات، تنظیمات",
      ]}
      reference="SPEC بخش ۱۷ تا ۱۹"
    />
  );
}
