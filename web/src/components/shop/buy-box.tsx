"use client";

import Link from "next/link";
import { useState } from "react";

import { IconBasket, IconCheck, IconWallet } from "@/components/shop/icons";
import { ChequePriceLine, discountPercent, Price } from "@/components/shop/price";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { useAddToCart } from "@/lib/api/cart";
import { errorMessage } from "@/lib/api/errors";
import type { ChequePrice, ItemType, SalesUnitOption } from "@/lib/api/shop";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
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
 * **جمع کل سفارش پیش از افزودن نشان داده می‌شود.** در خرید عمده، عددی
 * که تصمیم را می‌سازد قیمت واحد نیست؛ حاصلِ ضرب است و مشتری نباید آن
 * را در ذهن حساب کند.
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
  priceTiers = [],
  chequePrice = null,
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
  /** اگر سرور پله‌های قیمت را فرستاده باشد، برای جمع استفاده می‌شود. */
  priceTiers?: { min_qty: number; unit_price_rial: number }[];
  /** قیمت چکی به ازای واحد پایه؛ فقط برای مشتری مجاز. */
  chequePrice?: ChequePrice | null;
}) {
  const add = useAddToCart();

  const [unitId, setUnitId] = useState<number | null>(salesUnits[0]?.unit_id ?? null);
  const [qty, setQty] = useState(1);

  const chosen = salesUnits.find((one) => one.unit_id === unitId) ?? null;
  const factor = chosen?.factor ?? 1;

  // قیمت هر واحد انتخابی = قیمت پایه × ضریب (همان محاسبه سبد).
  const baseQty = qty * factor;
  const tier = [...priceTiers]
    .sort((a, b) => b.min_qty - a.min_qty)
    .find((one) => baseQty >= one.min_qty);
  const basePrice = tier?.unit_price_rial ?? unitPriceRial;
  const pricePerSelected = basePrice * factor;
  const comparePerSelected = compareAtRial === null ? null : compareAtRial * factor;

  const off = discountPercent(basePrice, compareAtRial);
  const saving =
    comparePerSelected === null ? 0 : (comparePerSelected - pricePerSelected) * qty;

  return (
    <div className="glass-card border-t-brand space-y-5 rounded-3xl border-t-2 p-4 sm:p-5">
      <div className="space-y-1.5">
        <div className="flex flex-wrap items-center justify-end gap-2">
          <Price
            rial={pricePerSelected}
            compareAtRial={comparePerSelected}
            size="lg"
            labeled={chequePrice !== null}
          />
          {off !== null && (
            <span className="pill bg-rose-600/90 font-bold text-white">
              {toPersianDigits(off)}٪
            </span>
          )}
        </div>

        {chequePrice !== null && (
          <ChequePriceLine
            size="md"
            rial={chequePrice.unit_price_rial * factor}
            maxDays={chequePrice.max_cheque_days}
          />
        )}

        <p className="text-ink-muted text-end text-xs">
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
                    "rounded-2xl border px-3.5 py-2 text-sm transition",
                    on
                      ? "bg-brand border-brand text-white"
                      : "border-line hover:border-brand/50 hover:bg-brand-tint",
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

      <div className="space-y-3">
        <div className="flex items-end gap-3">
          <label className="space-y-2">
            <span className="block text-sm font-medium">تعداد</span>

            <span className="border-line bg-surface/60 flex h-12 items-center rounded-2xl border">
              <button
                type="button"
                className="hover:bg-page-tint h-full rounded-s-2xl px-3.5 text-lg"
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
                className="no-spinner h-full w-14 bg-transparent text-center font-medium outline-none"
                data-numeric
              />

              <button
                type="button"
                className="hover:bg-page-tint h-full rounded-e-2xl px-3.5 text-lg"
                aria-label="بیشتر"
                onClick={() => setQty((old) => old + 1)}
              >
                +
              </button>
            </span>
          </label>

          <Button
            className="h-12 flex-1 rounded-2xl text-sm"
            loading={add.isPending}
            disabled={!isAvailable}
            onClick={() => add.mutate({ itemType, itemId, qty, unitId })}
          >
            {isAvailable && <IconBasket className="size-4.5" />}
            {isAvailable ? "افزودن به سبد" : "ناموجود"}
          </Button>
        </div>

        {/* جمع این خرید: همان عددی که مشتری عمده در ذهن دارد. */}
        <div className="border-line flex items-baseline justify-between border-t pt-3 text-sm">
          <span className="text-ink-muted">جمع این کالا</span>
          <span className="font-bold" data-numeric>
            <Money rial={pricePerSelected * qty} />
          </span>
        </div>

        {saving > 0 && (
          <p className="text-xs font-medium text-rose-600 dark:text-rose-400">
            <Money rial={saving} /> کمتر از قیمت پایه
          </p>
        )}

        {factor > 1 && (
          <p className="text-ink-muted text-xs">
            {toPersianDigits(qty)} {chosen?.name} = {toPersianDigits(qty * factor)} عدد
          </p>
        )}
      </div>

      {add.isError && <Alert tone="error">{errorMessage(add.error)}</Alert>}

      {add.isSuccess && !add.isPending && (
        <Alert tone="success">
          <span className="flex flex-wrap items-center gap-x-2">
            <IconCheck className="size-4 shrink-0" />
            به سبد اضافه شد.
            <Link href="/cart" className="font-medium underline">
              رفتن به سبد
            </Link>
          </span>
        </Alert>
      )}

      {creditPerUnitRial !== null && creditPerUnitRial > 0 && (
        <div className="bg-brand-tint flex gap-3 rounded-2xl p-3.5">
          <IconWallet className="text-brand-fg mt-0.5 size-5 shrink-0" />

          <p className="text-xs leading-6">
            اعتباری که از این خرید می‌گیرید: حدود{" "}
            <strong data-numeric>
              <Money rial={creditPerUnitRial * qty * factor} />
            </strong>
            <br />
            {/* عدد دقیق لحظه ثبت سفارش معلوم می‌شود: اعتبار از سود شرکای
                اصلی بریده می‌شود و نمی‌تواند از آن بیشتر شود. */}
            <span className="text-ink-muted">
              مبلغ نهایی هنگام ثبت سفارش قطعی می‌شود و پس از بسته شدن سفارش قابل استفاده
              است.
            </span>
          </p>
        </div>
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
      <p className="flex items-center gap-2 text-sm font-medium text-rose-600 dark:text-rose-400">
        <span className="size-2 rounded-full bg-current" aria-hidden />
        فعلاً ناموجود
      </p>
    );
  }

  if (qty > 0 && qty <= 10) {
    return (
      <p className="flex items-center gap-2 text-sm font-medium text-amber-700 dark:text-amber-400">
        <span className="animate-pulse-soft size-2 rounded-full bg-current" aria-hidden />
        فقط {toPersianDigits(qty)} عدد باقی مانده
      </p>
    );
  }

  return (
    <p className="flex items-center gap-2 text-sm font-medium text-emerald-700 dark:text-emerald-400">
      <span className="size-2 rounded-full bg-current" aria-hidden />
      موجود
    </p>
  );
}

/**
 * نوار خرید چسبان روی گوشی.
 *
 * روی دسکتاپ جعبه خرید خودش می‌چسبد و همیشه دیده می‌شود. روی گوشی اما
 * جعبه خرید بالای صفحه می‌ماند و مشتری که تا مشخصات پایین رفته، برای
 * خرید باید تا بالا برگردد.
 *
 * این نوار **خودش به سبد اضافه نمی‌کند** و فقط به جعبه خرید می‌پرد:
 * تعداد و واحد فروش آنجا انتخاب می‌شوند و دکمه‌ای که با تعداد ۱ و واحد
 * پیش‌فرض اضافه کند، همان اشتباهی است که بعداً باید در سبد اصلاح شود.
 */
export function MobileBuyBar({
  unitPriceRial,
  compareAtRial,
  isAvailable,
  chequePrice = null,
}: {
  unitPriceRial: number;
  compareAtRial: number | null;
  isAvailable: boolean;
  chequePrice?: ChequePrice | null;
}) {
  return (
    <div className="glass-bar fixed inset-x-0 bottom-14 z-30 border-t px-4 py-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] lg:hidden">
      <div className="flex items-center gap-3">
        <div className="min-w-0 flex-1">
          <Price
            rial={unitPriceRial}
            compareAtRial={compareAtRial}
            labeled={chequePrice !== null}
          />
          {chequePrice !== null && (
            <ChequePriceLine
              rial={chequePrice.unit_price_rial}
              maxDays={chequePrice.max_cheque_days}
            />
          )}
        </div>

        <a
          href="#buy"
          className={cn(
            "rounded-2xl px-5 py-2.5 text-sm font-bold transition",
            isAvailable
              ? "btn-brand"
              : "border-line text-ink-muted pointer-events-none border",
          )}
        >
          {isAvailable ? "انتخاب و خرید" : "ناموجود"}
        </a>
      </div>
    </div>
  );
}
