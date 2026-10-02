"use client";

import Link from "next/link";

import { Price } from "@/components/shop/price";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { LoadingBlock } from "@/components/ui/spinner";
import {
  useCart,
  useClearCart,
  useRemoveCartLine,
  useUpdateCartLine,
  type CartLine,
  type CartTotals,
} from "@/lib/api/cart";
import { errorMessage } from "@/lib/api/errors";
import { itemHref } from "@/lib/api/shop";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatToman, toPersianDigits } from "@/lib/format";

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
    return <LoadingBlock />;
  }

  const lines = cart.data?.lines ?? [];
  const totals = cart.data?.totals;

  if (lines.length === 0) {
    return (
      <div className="space-y-4">
        <h1 className="text-2xl font-bold">سبد خرید</h1>
        <Alert tone="info">سبد خرید خالی است.</Alert>
        <Link href="/" className="text-brand text-sm underline">
          رفتن به فروشگاه
        </Link>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-2xl font-bold">سبد خرید</h1>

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

      <div className="grid gap-6 lg:grid-cols-[1fr_20rem] lg:items-start">
        <ul className="space-y-3">
          {lines.map((line) => (
            <Row key={line.id} line={line} />
          ))}
        </ul>

        {totals !== undefined && <Summary totals={totals} signedIn={user !== null} />}
      </div>
    </div>
  );
}

function Row({ line }: { line: CartLine }) {
  const update = useUpdateCartLine();
  const remove = useRemoveCartLine();

  const busy = update.isPending || remove.isPending;
  const error = update.error ?? remove.error;

  return (
    <li
      className={cn(
        "glass-card space-y-3 rounded-2xl p-3",
        line.problem !== null && "border-amber-300 dark:border-amber-800",
      )}
    >
      <div className="flex flex-wrap items-start gap-3">
        <Link
          href={itemHref({ type: line.item_type, slug: line.slug })}
          className="min-w-0 flex-1 text-sm font-medium hover:underline"
        >
          {line.name}
        </Link>

        <Price
          rial={line.unit_price_rial}
          compareAtRial={line.compare_at_rial}
          size="sm"
        />
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <span className="border-line flex h-9 items-center rounded-xl border">
          <button
            type="button"
            className="hover:bg-page-tint h-full px-2.5"
            aria-label="کمتر"
            disabled={busy || line.qty <= 1}
            onClick={() => update.mutate({ lineId: line.id, qty: line.qty - 1 })}
          >
            −
          </button>

          <span className="w-10 text-center text-sm" data-numeric>
            {toPersianDigits(line.qty)}
          </span>

          <button
            type="button"
            className="hover:bg-page-tint h-full px-2.5"
            aria-label="بیشتر"
            disabled={busy}
            onClick={() => update.mutate({ lineId: line.id, qty: line.qty + 1 })}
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
          {formatToman(line.gross_rial)}
        </span>

        <Button
          variant="ghost"
          size="sm"
          disabled={busy}
          onClick={() => remove.mutate(line.id)}
        >
          حذف
        </Button>
      </div>

      {/* دلیل را سرور نوشته؛ فرانت قاعده را تکرار نمی‌کند. */}
      {line.problem !== null && (
        <p className="text-xs text-amber-700 dark:text-amber-400">{line.problem}</p>
      )}

      {error !== null && error !== undefined && (
        <Alert tone="error">{errorMessage(error)}</Alert>
      )}
    </li>
  );
}

function Summary({ totals, signedIn }: { totals: CartTotals; signedIn: boolean }) {
  const blocked = totals.below_minimum || totals.items_gross_rial === 0;

  return (
    <aside className="glass-card space-y-3 rounded-2xl p-4 lg:sticky lg:top-24">
      <h2 className="font-bold">جمع سفارش</h2>

      <dl className="space-y-2 text-sm">
        <Line label="کالاها (بدون مالیات)" rial={totals.items_net_rial} />
        <Line
          label={`مالیات ارزش افزوده (${toPersianDigits(totals.vat_rate_bp / 100)}٪)`}
          rial={totals.vat_rial}
        />
        <Line label="هزینه ارسال" rial={totals.shipping_rial} />

        <div className="border-line flex items-baseline justify-between border-t pt-2">
          <dt className="font-medium">قابل پرداخت</dt>
          <dd className="font-bold" data-numeric>
            {formatToman(totals.total_rial)}
          </dd>
        </div>
      </dl>

      {totals.below_minimum && (
        <Alert tone="warning">
          حداقل مبلغ سفارش {formatToman(totals.min_total_rial)} است.
        </Alert>
      )}

      {signedIn ? (
        <Button asChild className="w-full justify-center" disabled={blocked}>
          <Link href="/checkout">ادامه و پرداخت</Link>
        </Button>
      ) : (
        <>
          <Button asChild className="w-full justify-center">
            <Link href="/login?next=/checkout">ورود و ادامه</Link>
          </Button>
          <p className="text-ink-muted text-xs">سبد شما پس از ورود حفظ می‌شود.</p>
        </>
      )}
    </aside>
  );
}

function Line({ label, rial }: { label: string; rial: number }) {
  return (
    <div className="flex items-baseline justify-between gap-2">
      <dt className="text-ink-muted">{label}</dt>
      <dd data-numeric>{formatToman(rial)}</dd>
    </div>
  );
}
