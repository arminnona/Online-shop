"use client";

import { useQuery } from "@tanstack/react-query";
import { useSearchParams } from "next/navigation";

import { PriceTable, sectionRows } from "@/components/shop/brand-price-list";
import { api } from "@/lib/api/client";
import { useBrand, type PriceListRow } from "@/lib/api/shop";
import { toPersianDigits } from "@/lib/format";
import { todayJalali } from "@/lib/jalali";

/** سقف صفحه‌های API (هر صفحه ۱۰۰ ردیف)؛ همان سقف ۱۰۰۰ ردیفِ PDF قبلی. */
const MAX_PAGES = 10;

export function PrintPriceList() {
  const params = useSearchParams();
  const query = Object.fromEntries(params.entries());
  const brand = useBrand();

  const rows = useQuery({
    queryKey: ["print", "price-list", query],
    queryFn: async () => {
      const all: PriceListRow[] = [];

      for (let page = 1; page <= MAX_PAGES; page++) {
        const result = await api.get<{ items: PriceListRow[] }>("/shop/price-list", {
          query: { ...query, page, per_page: 100 },
        });
        all.push(...result.data.items);

        if (page >= Number(result.meta?.last_page ?? 1)) break;
      }

      return all;
    },
  });

  const ready = rows.data !== undefined && brand.data !== undefined;
  const today = todayJalali();
  const filtered = Object.keys(query).length > 0;

  return (
    // `data-print-ready`: Chromium سرور تا این نشانه صبر می‌کند و بعد چاپ می‌گیرد.
    <div
      data-print-ready={ready ? "1" : undefined}
      className="bg-surface mx-auto w-full max-w-[60rem] space-y-5 p-6 [print-color-adjust:exact] print:p-0"
    >
      <header className="border-line flex items-center gap-4 border-b-2 pb-4">
        {brand.data?.logo_url ? (
          // لوگو از سرور خودمان است.
          // eslint-disable-next-line @next/next/no-img-element
          <img src={brand.data.logo_url} alt="" className="h-12 w-auto object-contain" />
        ) : null}
        <div className="min-w-0 flex-1">
          <p className="text-ink text-xl font-bold">{brand.data?.name}</p>
          <p className="text-ink-muted text-sm">
            {brand.data?.website ? <span dir="ltr">{brand.data.website}</span> : null}
            {brand.data?.website && brand.data?.phone ? " | " : null}
            {brand.data?.phone ? (
              <>
                تلفن: <span dir="ltr">{brand.data.phone}</span>
              </>
            ) : null}
          </p>
        </div>
        <div className="text-ink-muted text-end text-xs leading-6">
          <p>
            لیست کالا ·{" "}
            {toPersianDigits(
              `${today.jy}/${String(today.jm).padStart(2, "0")}/${String(today.jd).padStart(2, "0")}`,
            )}
          </p>
          {filtered && <p>فیلترشده</p>}
        </div>
      </header>

      {rows.data !== undefined && (
        <div className="border-line overflow-hidden rounded-xl border [&_tr]:break-inside-avoid">
          <PriceTable sections={sectionRows(rows.data)} />
        </div>
      )}
    </div>
  );
}
