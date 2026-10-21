import type { Metadata } from "next";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";

import { PriceListView } from "./price-list-view";

export const metadata: Metadata = {
  title: "لیست کالا و قیمت",
  description: "همهٔ کالاها با قیمت نقد، قیمت خرید اعتباری در ماه‌های مختلف و موجودی.",
};

/**
 * لیست کالا: همهٔ کالاها و پکیج‌ها در یک جدول با قیمت نقد، قیمت چکی در ۱، ۲، ۳،
 * … ماه، موجودی و پیوند صفحهٔ کالا. جدول از `PriceListTable` است؛ صفحهٔ شرایط
 * خرید اعتباری هم همان را (فقط کالاهای چکی) نشان می‌دهد.
 */
export default function PriceListPage() {
  return (
    <div className="space-y-6">
      <Breadcrumbs trail={[{ label: "خانه", href: "/" }, { label: "لیست کالا" }]} />

      <PriceListView />
    </div>
  );
}
