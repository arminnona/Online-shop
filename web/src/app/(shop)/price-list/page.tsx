import type { Metadata } from "next";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";

import { PriceListView } from "./price-list-view";

export const metadata: Metadata = {
  title: "لیست کالا و قیمت",
  description: "همهٔ کالاها به تفکیک برند، با قیمت و امکان خرید اعتباری.",
};

/**
 * لیست کالا: همهٔ کالاها و پکیج‌ها گروه‌گروه بر اساس برند، با عکس، نام و کد
 * کالا، قیمت و امکان خرید چکی (`BrandPriceList`). جدول قیمت چکیِ ماه‌به‌ماه
 * (`PriceListTable`) در صفحهٔ شرایط خرید اعتباری و PDF مانده است.
 */
export default function PriceListPage() {
  return (
    <div className="space-y-6">
      <Breadcrumbs trail={[{ label: "خانه", href: "/" }, { label: "لیست کالا" }]} />

      <PriceListView />
    </div>
  );
}
