import type { Metadata } from "next";

import { PanelPlaceholder } from "@/components/ui/panel-placeholder";

export const metadata: Metadata = {
  title: "پنل شریک",
};

export default function Page() {
  return (
    <PanelPlaceholder
      title="پنل شریک"
      description="شریک موجودی و فروش خودش را می‌بیند. بخش عمده این پنل در فاز ۲ ساخته می‌شود."
      items={[
        "موجودی من و فروش‌های من (ردیف‌به‌ردیف)",
        "سود و کارمزد",
        "تسویه‌ها و مانده طلب",
        "برای شریک اصلی: سهم از کارمزد و هزینه اعتبار",
      ]}
      reference="SPEC بخش ۱۸ — ACCOUNTING بخش ۸"
    />
  );
}
