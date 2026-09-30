import type { Metadata } from "next";

import { PanelPlaceholder } from "@/components/ui/panel-placeholder";

export const metadata: Metadata = {
  title: "پنل مشتری",
};

export default function Page() {
  return (
    <PanelPlaceholder
      title="پنل مشتری"
      description="داشبورد مشتری و همه کارهایی که خودش انجام می‌دهد."
      items={[
        "سفارش‌ها با خط زمانی و جزئیات هر سفارش",
        "آپلود فیش یا ثبت چک",
        "فاکتورها و پیش‌فاکتورها",
        "کیف اعتبار، آدرس‌ها، پروفایل و اطلاعات فاکتور",
        "تکرار سفارش قبلی",
      ]}
      reference="SPEC بخش ۱۸"
    />
  );
}
