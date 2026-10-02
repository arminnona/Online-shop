"use client";

import Link from "next/link";
import { useState } from "react";

import { Price } from "@/components/shop/price";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { useAddToCart } from "@/lib/api/cart";
import { errorMessage } from "@/lib/api/errors";
import type { ItemType, SalesUnitOption } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { formatToman, toPersianDigits } from "@/lib/format";

/**
 * جعبه خرید: واحد فروش، تعداد، و افزودن به سبد.
 *
 * **واحد فروش پیش از تعداد می‌آید**، چون تعداد بی واحد معنا ندارد:
 * «۳» می‌تواند سه عدد باشد یا سه کارتن. ضریب تبدیل کنار نام واحد
 * نوشته می‌شود تا مشتری بداند «۱ کارتن» چند عدد است.
 *
 * **هیچ سقفی اینجا اعمال نمی‌شود.** سقف سفارش و ماهانه و مضرب، و
 * موجودی، همه سمت سرور بررسی می‌شوند و پیام خطایشان همان‌جا ساخته
 * می‌شود. تکرارشان در فرانت یعنی دو قاعده که روزی از هم فاصله
 * می‌گیرند؛ اینجا فقط آنچه سرور گفته نشان داده می‌شود.
 *
 * @see docs/SPEC.md بخش ۸ و ۱۲
 */
export function BuyBox({
  itemType,
  itemId,
  unitPriceRial,
  compareAtRial,
  isAvailable,
  availableQty,
  unitName,
  salesUnits = [],
  creditPerUnitRial,
  remainingThisMonth,
}: {
  itemType: ItemType;
  itemId: number;
  unitPriceRial: number;
  compareAtRial: number | null;
  isAvailable: boolean;
  availableQty: number;
  unitName: string | null;
  salesUnits?: SalesUnitOption[];
  creditPerUnitRial: number | null;
  remainingThisMonth: number | null;
}) {
  const add = useAddToCart();

  const [unitId, setUnitId] = useState<number | null>(salesUnits[0]?.unit_id ?? null);
  const [qty, setQty] = useState(1);

  const chosen = salesUnits.find((one) => one.unit_id === unitId) ?? null;
  const factor = chosen?.factor ?? 1;

  return (
    <div className="glass-card space-y-4 rounded-2xl p-4">
      <div className="space-y-1">
        <Price rial={unitPriceRial} compareAtRial={compareAtRial} size="lg" />
        <p className="text-ink-muted text-xs">
          قیمت هر {chosen?.name ?? unitName ?? "واحد"}، شامل مالیات
        </p>
      </div>

      <Availability isAvailable={isAvailable} qty={availableQty} />

      {salesUnits.length > 1 && (
        <div className="space-y-2">
          <span className="text-sm font-medium">واحد فروش</span>

          <div className="flex flex-wrap gap-2">
            {salesUnits.map((unit) => {
              const on = unit.unit_id === unitId;

              return (
                <button
                  key={unit.unit_id ?? 0}
                  type="button"
                  aria-pressed={on}
                  onClick={() => setUnitId(unit.unit_id)}
                  className={cn(
                    "rounded-xl border px-3 py-1.5 text-sm transition",
                    on
                      ? "bg-brand border-brand text-white"
                      : "border-line hover:bg-page-tint",
                  )}
                >
                  {unit.name ?? "واحد"}
                  {unit.factor > 1 && (
                    <span
                      className={cn(
                        "ms-1 text-xs",
                        on ? "text-white/75" : "text-ink-muted",
                      )}
                    >
                      ({toPersianDigits(unit.factor)} عدد)
                    </span>
                  )}
                </button>
              );
            })}
          </div>
        </div>
      )}

      <div className="flex items-end gap-3">
        <label className="space-y-2">
          <span className="block text-sm font-medium">تعداد</span>

          <span className="border-line flex h-11 items-center rounded-xl border">
            <button
              type="button"
              className="hover:bg-page-tint h-full px-3 text-lg"
              aria-label="کمتر"
              onClick={() => setQty((old) => Math.max(1, old - 1))}
            >
              −
            </button>

            <input
              type="number"
              min={1}
              value={qty}
              dir="ltr"
              onChange={(event) => setQty(Math.max(1, Number(event.target.value) || 1))}
              className="h-full w-16 bg-transparent text-center outline-none"
              data-numeric
            />

            <button
              type="button"
              className="hover:bg-page-tint h-full px-3 text-lg"
              aria-label="بیشتر"
              onClick={() => setQty((old) => old + 1)}
            >
              +
            </button>
          </span>
        </label>

        <Button
          className="h-11 flex-1"
          loading={add.isPending}
          disabled={!isAvailable}
          onClick={() => add.mutate({ itemType, itemId, qty, unitId })}
        >
          {isAvailable ? "افزودن به سبد" : "ناموجود"}
        </Button>
      </div>

      {factor > 1 && (
        <p className="text-ink-muted text-xs">
          {toPersianDigits(qty)} {chosen?.name} = {toPersianDigits(qty * factor)} عدد
        </p>
      )}

      {add.isError && <Alert tone="error">{errorMessage(add.error)}</Alert>}

      {add.isSuccess && !add.isPending && (
        <Alert tone="success">
          به سبد اضافه شد.{" "}
          <Link href="/cart" className="font-medium underline">
            رفتن به سبد
          </Link>
        </Alert>
      )}

      {creditPerUnitRial !== null && creditPerUnitRial > 0 && (
        <p className="text-ink-muted border-line border-t pt-3 text-xs leading-6">
          اعتباری که از این خرید می‌گیرید: حدود{" "}
          <strong data-numeric>{formatToman(creditPerUnitRial * qty * factor)}</strong>
          <br />
          {/* عدد دقیق لحظه ثبت سفارش معلوم می‌شود: اعتبار از سود شرکای
              اصلی بریده می‌شود و نمی‌تواند از آن بیشتر شود. */}
          مبلغ نهایی هنگام ثبت سفارش قطعی می‌شود و پس از بسته شدن سفارش قابل استفاده است.
        </p>
      )}

      {remainingThisMonth !== null && (
        <p className="text-ink-muted text-xs">
          سقف باقی‌مانده این ماه شما: {toPersianDigits(remainingThisMonth)} عدد
        </p>
      )}
    </div>
  );
}

/**
 * وضعیت موجودی.
 *
 * عدد دقیق فقط وقتی گفته می‌شود که **کم** باشد. «۲۴۰۰ عدد موجود است»
 * به مشتری چیزی نمی‌دهد و به رقیب عدد انبار را می‌دهد؛ «فقط ۳ عدد
 * باقی مانده» تصمیم خرید را عوض می‌کند (SPEC بخش ۱۸).
 */
function Availability({ isAvailable, qty }: { isAvailable: boolean; qty: number }) {
  if (!isAvailable) {
    return (
      <p className="text-sm font-medium text-rose-600 dark:text-rose-400">
        فعلاً ناموجود
      </p>
    );
  }

  if (qty > 0 && qty <= 10) {
    return (
      <p className="text-sm font-medium text-amber-700 dark:text-amber-400">
        فقط {toPersianDigits(qty)} عدد باقی مانده
      </p>
    );
  }

  return (
    <p className="text-sm font-medium text-emerald-700 dark:text-emerald-400">موجود</p>
  );
}
