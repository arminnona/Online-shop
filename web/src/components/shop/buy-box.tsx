"use client";

import Link from "next/link";
import { useSyncExternalStore, useState } from "react";
import { createPortal } from "react-dom";

import { IconBasket, IconCheck, IconWallet } from "@/components/shop/icons";
import { ChequeCalculator } from "@/components/shop/cheque/cheque-calculator";
import { ChequePriceLine, discountPercent, Price } from "@/components/shop/price";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { useAddToCart } from "@/lib/api/cart";
import { errorMessage } from "@/lib/api/errors";
import type { ChequePrice, ItemType, SalesUnitOption } from "@/lib/api/shop";
import { dueLabel, percentAt, unitPrice } from "@/lib/cheque-math";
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
 * **نقدی یا چکی همین‌جا انتخاب می‌شود.** روز صفر نمودار نقد است و هر روز
 * دیگر چک با همان سررسید؛ کالا دقیقاً با همین حالت به سبد می‌رود. کسی که
 * خرید چکی برایش فعال نیست، نمودار را فقط می‌بیند و نقدی می‌خرد.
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
  chequeCanBuy = true,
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
  /** خرید اعتباری برای این بیننده فعال است؟ نه ⟵ زیر قیمت چکی یادآوری می‌آید. */
  chequeCanBuy?: boolean;
}) {
  const add = useAddToCart();

  const [unitId, setUnitId] = useState<number | null>(salesUnits[0]?.unit_id ?? null);
  const [qty, setQty] = useState(1);
  // مدت چک انتخاب‌شده روی نمودار؛ صفر یعنی نقدی.
  const [day, setDay] = useState(0);
  // ترکیب تعداد، واحد و مدتی که آخرین بار به سبد رفت؛ تا عوض نشده، نوار پایین «سبد خرید» است.
  const [addedKey, setAddedKey] = useState<string | null>(null);
  const selectionKey = `${qty}:${unitId ?? 0}:${day}`;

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

  // خرید چکی برای این بیننده ممکن است و کالا طرح چک دارد؟
  const plan =
    chequePrice !== null &&
    chequeCanBuy &&
    chequePrice.cash_unit_rial != null &&
    (chequePrice.points?.length ?? 0) > 0
      ? {
          cash: chequePrice.cash_unit_rial,
          points: chequePrice.points ?? [],
        }
      : null;
  const asCheque = plan !== null && day > 0;
  const lineTotal = asCheque
    ? unitPrice(plan.cash, percentAt(plan.points, day)) * baseQty
    : pricePerSelected * qty;

  // همان کاری که دکمهٔ جعبه خرید و دکمهٔ نوار پایین گوشی می‌کنند: با حالت انتخاب‌شده.
  const addNow = () =>
    add.mutate(
      {
        itemType,
        itemId,
        qty,
        unitId,
        paymentType: asCheque ? "cheque" : "cash",
        chequeDays: asCheque ? day : null,
      },
      { onSuccess: () => setAddedKey(selectionKey) },
    );
  const modeLabel =
    plan === null ? null : asCheque ? `چکی، سررسید ${dueLabel(day)}` : "نقدی";

  const off = discountPercent(basePrice, compareAtRial);
  const saving =
    comparePerSelected === null ? 0 : (comparePerSelected - pricePerSelected) * qty;

  return (
    <div className="glass-card border-t-brand space-y-5 rounded-3xl border-t-2 p-4 sm:p-5">
      {/* گوشی: قیمت‌ها در نوار پایین‌اند و اینجا تکرار نمی‌شوند. */}
      <div className="space-y-1.5 max-lg:hidden">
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

      {chequePrice !== null &&
        chequePrice.cash_unit_rial != null &&
        (chequePrice.points?.length ?? 0) > 0 && (
          <ChequeCalculator
            cashUnitRial={chequePrice.cash_unit_rial}
            points={chequePrice.points ?? []}
            step={chequePrice.step ?? 1}
            qty={baseQty}
            {...(plan !== null ? { value: day, onChange: setDay } : {})}
          />
        )}

      {/* فقط گوشی: توضیح قیمت زیر نمودار (روی دسکتاپ زیر قیمت بالاست). */}
      <p className="text-ink-muted -mt-2 text-xs lg:hidden">
        قیمت هر {chosen?.name ?? unitName ?? "واحد"}، شامل مالیات
      </p>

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
            id="buy-add"
            className="h-12 flex-1 rounded-2xl text-sm"
            loading={add.isPending}
            disabled={!isAvailable}
            onClick={addNow}
          >
            {isAvailable && <IconBasket className="size-4.5" />}
            {!isAvailable ? (
              "ناموجود"
            ) : plan !== null ? (
              <span className="flex flex-col items-center leading-5">
                <span>افزودن به سبد</span>
                <span key={day} className="cheque-pop text-[11px] font-normal opacity-90">
                  {modeLabel}
                </span>
              </span>
            ) : chequePrice !== null && !chequeCanBuy ? (
              <span className="flex flex-col items-center leading-5">
                <span>افزودن به سبد</span>
                <span className="text-[11px] font-normal opacity-90">(خرید نقدی)</span>
              </span>
            ) : (
              "افزودن به سبد"
            )}
          </Button>
        </div>

        {/* قیمت چکی دیده می‌شود ولی خرید اعتباری برای این حساب فعال نیست: زیر دکمه می‌آید. */}
        {chequePrice !== null && !chequeCanBuy && (
          <p className="text-ink-muted text-center text-xs leading-6">
            خرید با قیمت چکی برای حساب شما فعال نیست.{" "}
            <a href="/cheque/terms" className="text-brand-fg font-medium underline">
              شرایط خرید اعتباری
            </a>
          </p>
        )}

        {/* جمع این خرید: همان عددی که مشتری عمده در ذهن دارد. */}
        <div className="border-line flex items-baseline justify-between border-t pt-3 text-sm">
          <span className="text-ink-muted">
            جمع این کالا{plan !== null && (asCheque ? " (چکی)" : " (نقدی)")}
          </span>
          <span className="font-bold" data-numeric>
            <Money rial={lineTotal} />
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
            {addedKey !== null && addedKey.endsWith(":0")
              ? "به سبد اضافه شد."
              : "به‌صورت چکی به سبد اضافه شد."}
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
            اعتبار هدیه‌ای که از این خرید می‌گیرید: حدود{" "}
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

      <MobileBuyBar
        totalRial={lineTotal}
        compareTotalRial={
          asCheque || comparePerSelected === null ? null : comparePerSelected * qty
        }
        chequeTotalRial={
          chequePrice === null || asCheque
            ? null
            : chequePrice.unit_price_rial * factor * qty
        }
        chequeDays={chequePrice?.max_cheque_days ?? null}
        chequeBlocked={chequePrice !== null && !chequeCanBuy}
        isAvailable={isAvailable}
        labeled={chequePrice !== null && !asCheque}
        modeLabel={modeLabel}
        modeKey={day}
        asCheque={asCheque}
        loading={add.isPending}
        inCart={addedKey === selectionKey}
        onPress={addNow}
      />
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
 * جعبه خرید پایین‌تر از عکس است و مشتری که تا مشخصات پایین رفته، برای
 * خرید باید برگردد.
 *
 * **همان انتخاب جعبه خرید را دارد** (تعداد، واحد، و نقدی یا روز چک): قیمتش جمع
 * همان انتخاب است و دکمه‌اش مثل دکمهٔ جعبه خرید «افزودن به سبد / چکی، سررسید X»
 * است و همان‌طور اضافه می‌کند. پس از افزودن، تا انتخاب عوض نشده، «ادامه، سبد
 * خرید» می‌شود.
 *
 * اگر قیمت چکی دیده می‌شود ولی خرید اعتباری فعال نیست، به‌جای قیمتی که
 * نمی‌شود با آن خرید، «شرایط خرید چکی» می‌آید و دکمه «خرید نقدی» می‌نویسد.
 */
function MobileBuyBar({
  totalRial,
  compareTotalRial,
  chequeTotalRial,
  chequeDays,
  chequeBlocked,
  isAvailable,
  labeled,
  modeLabel,
  modeKey,
  asCheque,
  loading,
  inCart,
  onPress,
}: {
  totalRial: number;
  compareTotalRial: number | null;
  chequeTotalRial: number | null;
  chequeDays: number | null;
  chequeBlocked: boolean;
  isAvailable: boolean;
  labeled: boolean;
  /** «نقدی» یا «چکی، سررسید X»؛ null یعنی کالا طرح چک ندارد. */
  modeLabel: string | null;
  modeKey: number;
  asCheque: boolean;
  loading: boolean;
  /** همین تعداد و واحد هم‌اکنون به سبد رفته: دکمه به «سبد خرید» تبدیل می‌شود. */
  inCart: boolean;
  onPress: () => void;
}) {
  const mounted = useSyncExternalStore(
    () => () => {},
    () => true,
    () => false,
  );

  const bar = (
    // پایینِ صفحه: روی صفحهٔ کالا نوار زبانه‌ها نیست و این نوار جایش را می‌گیرد.
    <div className="bg-surface/95 ring-line/70 fixed inset-x-0 bottom-0 z-30 rounded-t-[1.75rem] px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] shadow-[0_-12px_32px_-16px_rgb(0_0_0/0.35)] ring-1 backdrop-blur-xl lg:hidden">
      <div className="flex items-center gap-3">
        <div className="min-w-0 flex-1">
          <Price
            rial={totalRial}
            compareAtRial={compareTotalRial}
            labeled={labeled}
            className="justify-start"
          />
          {asCheque && (
            <span
              key={modeKey}
              className="cheque-pop text-brand-fg block text-xs font-medium"
            >
              {modeLabel}
            </span>
          )}
          {chequeTotalRial !== null &&
            (chequeBlocked ? (
              <Link
                href="/cheque/terms"
                className="text-brand-fg mt-0.5 block text-xs font-medium underline"
              >
                شرایط خرید اعتباری
              </Link>
            ) : (
              <ChequePriceLine
                rial={chequeTotalRial}
                maxDays={chequeDays}
                className="justify-start"
              />
            ))}
        </div>

        {inCart ? (
          <Link
            href="/cart"
            className="btn-brand next-step-halo flex items-center gap-2 rounded-2xl px-6 py-2.5 text-center text-sm font-bold transition active:scale-[0.98]"
          >
            <IconBasket className="size-4.5" />
            ادامه، سبد خرید
          </Link>
        ) : (
          <button
            type="button"
            onClick={onPress}
            disabled={!isAvailable || loading}
            aria-busy={loading}
            className={cn(
              "flex items-center gap-2 rounded-2xl px-5 py-2.5 text-center text-sm font-bold transition active:scale-[0.98]",
              isAvailable
                ? "btn-brand disabled:opacity-80"
                : "border-line text-ink-muted pointer-events-none border",
            )}
          >
            {isAvailable && <IconBasket className="size-4.5 shrink-0" />}
            {!isAvailable ? (
              "ناموجود"
            ) : modeLabel !== null ? (
              <span className="flex flex-col leading-5">
                <span>افزودن به سبد</span>
                <span
                  key={modeKey}
                  className="cheque-pop text-[11px] font-normal opacity-90"
                >
                  {modeLabel}
                </span>
              </span>
            ) : chequeBlocked ? (
              <span className="flex flex-col leading-5">
                <span>افزودن به سبد</span>
                <span className="text-[11px] font-normal opacity-90">(خرید نقدی)</span>
              </span>
            ) : (
              "افزودن به سبد"
            )}
          </button>
        )}
      </div>
    </div>
  );

  // پرتال به body: کارت جعبه خرید `backdrop-filter` دارد و آن، برای فرزند
  // `fixed` یک قاب مرجع تازه می‌سازد؛ نوار به‌جای لبهٔ صفحه، به کارت می‌چسبید.
  return mounted ? createPortal(bar, document.body) : null;
}
