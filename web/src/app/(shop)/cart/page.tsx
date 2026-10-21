"use client";

import Link from "next/link";
import { useState } from "react";

import {
  IconArrowLeft,
  IconBasket,
  IconShield,
  IconTrash,
  IconTruck,
  IconWallet,
} from "@/components/shop/icons";
import {
  chequeAvailability,
  PaymentModeSwitch,
  useEffectivePaymentMode,
} from "@/components/shop/payment-mode-switch";
import {
  CartChequePlanner,
  useCartChequeAt,
} from "@/components/shop/cheque/cart-cheque-planner";
import { ChequePriceLine, Price } from "@/components/shop/price";
import { Steps } from "@/components/shop/steps";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  useCart,
  useClearCart,
  useRemoveCartLine,
  useUpdateCartLine,
  type CartLine,
  type CartTotals,
  type ChequeQuote,
} from "@/lib/api/cart";
import { errorMessage } from "@/lib/api/errors";
import { itemHref } from "@/lib/api/shop";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * سبد خرید.
 *
 * **ردیف مشکل‌دار می‌ماند و از جمع بیرون می‌رود.** حذف خودکارش بدترین
 * کار است: مشتری نمی‌فهمد چه چیزی و چرا رفت. دلیل هر ردیف را سرور
 * می‌نویسد («فقط ۳ عدد موجود است»، «سقف ماهانه پر شده») و همان‌جا کنار
 * ردیف نشان داده می‌شود.
 *
 * **مهمان هم سبد دارد** و فقط برای پرداخت وارد می‌شود؛ سبدش هنگام ورود
 * با سبد حسابش ادغام می‌شود (SPEC بخش ۱۳).
 *
 * @see docs/SPEC.md بخش ۱۲ و ۱۳
 */
export default function CartPage() {
  const cart = useCart();
  const clear = useClearCart();
  const { user } = useAuth();

  if (cart.isLoading) {
    return <CartSkeleton />;
  }

  const lines = cart.data?.lines ?? [];
  const totals = cart.data?.totals;
  const cheque = cart.data?.cheque ?? null;

  if (lines.length === 0) {
    return <EmptyCart />;
  }

  return (
    <div className="space-y-6">
      <Steps current={1} />

      <header className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-bold">
          سبد خرید
          <span className="text-ink-muted ms-2 text-sm font-normal" data-numeric>
            {toPersianDigits(lines.length)} قلم
          </span>
        </h1>

        <Button
          variant="ghost"
          size="sm"
          loading={clear.isPending}
          onClick={() => clear.mutate()}
        >
          خالی کردن سبد
        </Button>
      </header>

      {cart.isError && <Alert tone="error">{errorMessage(cart.error)}</Alert>}

      {totals?.has_problem === true && (
        <Alert tone="warning">
          ردیف‌های مشخص‌شده قابل خرید نیستند و در جمع حساب نشده‌اند. تعدادشان را عوض کنید
          یا حذفشان کنید.
        </Alert>
      )}

      <div className="grid gap-6 lg:grid-cols-[1fr_22rem] lg:items-start">
        {/*
          کالاها، نوع پرداخت و برنامهٔ چک **در یک کارت**‌اند: جدا از هم،
          سبد مثل چند صفحهٔ بی‌ربط دیده می‌شد. ترتیب هم ترتیب تصمیم است:
          کالا ← نقدی یا چکی ← (اگر چکی) مدت.
        */}
        <div className="glass-card divide-line divide-y overflow-hidden rounded-3xl">
          <ul className="divide-line divide-y">
            {lines.map((line) => (
              <Row key={line.id} line={line} onError={() => void cart.refetch()} />
            ))}
          </ul>

          {user !== null && <PaymentSection cheque={cheque} />}
        </div>

        {totals !== undefined && (
          <Summary totals={totals} cheque={cheque} signedIn={user !== null} />
        )}
      </div>
    </div>
  );
}

/**
 * سبد خالی.
 *
 * یک جمله و یک لینک کافی نیست: مشتری که اینجا رسیده، یا سبدش را تازه
 * خالی کرده یا اشتباهی آمده. هر دو حالت یک راه خروج روشن می‌خواهند.
 */
function EmptyCart() {
  return (
    <div className="space-y-6">
      <Steps current={1} />

      <div className="glass-card flex flex-col items-center gap-4 rounded-4xl px-6 py-14 text-center">
        <span className="bg-page-tint text-ink-muted/60 grid size-20 place-items-center rounded-full">
          <IconBasket className="size-9" />
        </span>

        <div className="space-y-1">
          <h1 className="text-xl font-bold">سبد خرید شما خالی است</h1>
          <p className="text-ink-muted text-sm">
            از دسته‌ها شروع کنید یا نام کالا را در بالای صفحه جستجو کنید.
          </p>
        </div>

        <Link
          href="/categories"
          className="btn-brand inline-flex items-center gap-2 rounded-2xl px-5 py-2.5 text-sm font-bold hover:gap-3"
        >
          دیدن دسته‌ها
          <IconArrowLeft className="size-4" />
        </Link>
      </div>
    </div>
  );
}

function CartSkeleton() {
  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_22rem]" aria-hidden>
      <div className="space-y-3">
        {Array.from({ length: 3 }, (_, index) => (
          <div key={index} className="skeleton h-28 rounded-3xl" />
        ))}
      </div>
      <div className="skeleton h-64 rounded-3xl" />
    </div>
  );
}

function Row({ line, onError }: { line: CartLine; onError: () => void }) {
  const update = useUpdateCartLine();
  const remove = useRemoveCartLine();

  const busy = update.isPending || remove.isPending;

  // تعداد تایپ‌شده با خروج از فیلد یا Enter ثبت می‌شود، نه با هر کلید.
  const [draft, setDraft] = useState<string | null>(null);
  const setQty = (qty: number) => update.mutate({ lineId: line.id, qty }, { onError });
  const commit = () => {
    if (draft === null) return;
    const value = Math.floor(Number(toEnglishDigits(draft)));
    setDraft(null);
    if (Number.isFinite(value) && value >= 1 && value !== line.qty) setQty(value);
  };
  const error = update.error ?? remove.error;

  return (
    <li className={cn("space-y-3 p-4", line.problem !== null && "bg-amber-500/5")}>
      <div className="flex flex-wrap items-start gap-3">
        <div className="min-w-0 flex-1 space-y-1">
          <Link
            href={itemHref({ type: line.item_type, slug: line.slug })}
            className="hover:text-brand-fg block text-sm font-medium transition"
            data-clamp="2"
          >
            {line.name}
          </Link>
          {line.price_source_label !== "" && (
            <span className="pill bg-page-tint text-ink-muted">
              {line.price_source_label}
            </span>
          )}
        </div>

        <div className="space-y-0.5">
          <Price
            rial={line.unit_price_rial}
            compareAtRial={line.compare_at_rial}
            size="sm"
            labeled={line.cheque_price != null}
          />
          {line.cheque_price != null && (
            <ChequePriceLine
              rial={line.cheque_price.unit_price_rial}
              maxDays={line.cheque_price.max_cheque_days}
            />
          )}
        </div>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <span className="border-line bg-surface/60 flex h-10 items-center rounded-2xl border">
          {/* تعداد ۱ که برسد، «−» تبدیل به سطل قرمز می‌شود و ردیف را حذف می‌کند. */}
          {line.qty <= 1 ? (
            <button
              type="button"
              className="h-full rounded-s-2xl px-3 text-rose-600 hover:bg-rose-500/10 disabled:opacity-40 dark:text-rose-400"
              aria-label="حذف از سبد"
              disabled={busy}
              onClick={() => remove.mutate(line.id, { onError })}
            >
              <IconTrash className="size-4.5" />
            </button>
          ) : (
            <button
              type="button"
              className="hover:bg-page-tint h-full rounded-s-2xl px-3 disabled:opacity-40"
              aria-label="کمتر"
              disabled={busy}
              onClick={() => setQty(line.qty - 1)}
            >
              −
            </button>
          )}

          <input
            inputMode="numeric"
            aria-label="تعداد"
            dir="ltr"
            data-numeric
            disabled={busy}
            className="w-14 bg-transparent text-center text-sm font-medium outline-none"
            value={draft ?? String(line.qty)}
            onChange={(event) => setDraft(event.target.value)}
            onBlur={commit}
            onKeyDown={(event) => {
              if (event.key === "Enter") {
                event.preventDefault();
                commit();
              }
            }}
          />

          <button
            type="button"
            className="hover:bg-page-tint h-full rounded-e-2xl px-3 disabled:opacity-40"
            aria-label="بیشتر"
            disabled={busy}
            onClick={() => setQty(line.qty + 1)}
          >
            +
          </button>
        </span>

        {line.unit_name !== null && (
          <span className="text-ink-muted text-xs">
            {line.unit_name}
            {line.factor > 1 && ` — ${toPersianDigits(line.base_qty)} عدد`}
          </span>
        )}

        <span className="ms-auto text-sm font-bold" data-numeric>
          <Money rial={line.gross_rial} />
        </span>
      </div>

      {/* دلیل را سرور نوشته؛ فرانت قاعده را تکرار نمی‌کند. */}
      {line.problem !== null && (
        <p className="rounded-xl bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-400">
          {line.problem}
        </p>
      )}

      {error !== null && error !== undefined && (
        <Alert tone="error">{errorMessage(error)}</Alert>
      )}
    </li>
  );
}

function Summary({
  totals,
  cheque,
  signedIn,
}: {
  totals: CartTotals;
  cheque: ChequeQuote | null;
  signedIn: boolean;
}) {
  const [mode] = useEffectivePaymentMode(cheque);
  const atTerm = useCartChequeAt(cheque);
  const chequeTotal =
    mode === "cheque" ? (atTerm?.totalRial ?? cheque?.cheque_total_rial ?? null) : null;

  const blocked =
    totals.below_minimum || totals.items_gross_rial === 0 || totals.has_problem;

  return (
    <aside className="space-y-3 lg:sticky lg:top-40">
      <div className="glass-card bg-brand-tint border-brand-line space-y-3 rounded-3xl p-4">
        <h2 className="font-bold">جمع سفارش</h2>

        <dl className="space-y-2 text-sm">
          <Line label="کالاها (بدون مالیات)" rial={totals.items_net_rial} />
          <Line
            label={`مالیات ارزش افزوده (${toPersianDigits(totals.vat_rate_bp / 100)}٪)`}
            rial={totals.vat_rial}
          />
          <Line label="هزینه ارسال" rial={totals.shipping_rial} />

          <div className="border-line flex items-baseline justify-between border-t pt-3">
            <dt className="font-medium">
              {chequeTotal === null ? "قابل پرداخت" : "جمع نقدی"}
            </dt>
            <dd
              className={cn(
                "text-lg font-bold",
                chequeTotal === null ? "text-brand-fg" : "text-ink-muted text-sm",
              )}
              data-numeric
            >
              <Money rial={totals.total_rial} />
            </dd>
          </div>

          {chequeTotal !== null && (
            <div className="flex items-baseline justify-between">
              <dt className="font-medium">جمع با قیمت چکی</dt>
              <dd className="text-brand-fg text-lg font-bold" data-numeric>
                <Money rial={chequeTotal} />
              </dd>
            </div>
          )}
        </dl>

        {chequeTotal !== null && (
          <p className="text-ink-muted text-xs leading-6">
            در خرید اعتباری، کل سفارش با قیمت چکیِ مدت انتخابی حساب می‌شود؛ ردیف‌های بالا
            قیمت نقدی‌اند. چک‌ها را در مرحله بعد ثبت می‌کنید.
          </p>
        )}

        {totals.below_minimum && (
          <Alert tone="warning">
            حداقل مبلغ سفارش <Money rial={totals.min_total_rial} /> است.
          </Alert>
        )}

        {signedIn ? (
          blocked ? (
            <Button className="h-12 w-full justify-center rounded-2xl" disabled>
              ادامه و پرداخت
            </Button>
          ) : (
            <Button asChild className="h-12 w-full justify-center rounded-2xl">
              <Link href="/checkout">
                ادامه و پرداخت
                <IconArrowLeft className="size-4" />
              </Link>
            </Button>
          )
        ) : (
          <>
            <Button asChild className="h-12 w-full justify-center rounded-2xl">
              <Link href="/login?next=/checkout">ورود و ادامه</Link>
            </Button>
            <p className="text-ink-muted text-xs">سبد شما پس از ورود حفظ می‌شود.</p>
          </>
        )}
      </div>

      {/* یادآوری سه قول، درست کنار دکمه پرداخت: آخرین جایی که مشتری
          مردد می‌شود. */}
      <ul className="glass-card divide-line divide-y rounded-3xl text-sm">
        {[
          { icon: IconTruck, label: "ارسال به سراسر کشور" },
          { icon: IconShield, label: "اصالت کالا" },
          { icon: IconWallet, label: "اعتبار خرید پس از بسته شدن سفارش" },
        ].map((one) => (
          <li key={one.label} className="flex items-center gap-3 px-4 py-3">
            <one.icon className="text-brand-fg size-4.5 shrink-0" />
            <span className="text-xs">{one.label}</span>
          </li>
        ))}
      </ul>
    </aside>
  );
}

/**
 * نوع پرداخت و، اگر «چکی» انتخاب شده و ممکن است، برنامهٔ چک؛ هر دو بدون
 * قاب، چون داخل کارت سبد می‌نشینند.
 */
function PaymentSection({ cheque }: { cheque: ChequeQuote | null }) {
  const [mode] = useEffectivePaymentMode(cheque);
  const { visible } = chequeAvailability(cheque);

  if (!visible && !(mode === "cheque" && cheque !== null)) return null;

  return (
    <>
      <div className="p-4">
        <PaymentModeSwitch cheque={cheque} bare />
      </div>

      {mode === "cheque" && cheque !== null && (
        <div>
          <CartChequePlanner cheque={cheque} bare />
        </div>
      )}
    </>
  );
}

function Line({ label, rial }: { label: string; rial: number }) {
  return (
    <div className="flex items-baseline justify-between gap-2">
      <dt className="text-ink-muted">{label}</dt>
      <dd data-numeric>
        <Money rial={rial} />
      </dd>
    </div>
  );
}
