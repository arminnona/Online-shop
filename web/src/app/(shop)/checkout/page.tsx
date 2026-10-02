"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import { useCheckout, usePlaceOrder } from "@/lib/api/cart";
import { errorMessage } from "@/lib/api/errors";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatToman, toPersianDigits } from "@/lib/format";

/**
 * صفحه پرداخت.
 *
 * **روش پرداخت اینجا انتخاب نمی‌شود.** سفارش اول ثبت می‌شود و بعد در
 * پنل مشتری فیش یا چک ثبت می‌شود — دلیلش این است که مبلغ نهایی لحظه
 * ثبت قطعی می‌شود (قیمت و موجودی داخل تراکنش دوباره بررسی می‌شوند) و
 * گرفتن پرداخت پیش از آن یعنی گرفتن پول برای عددی که ممکن است عوض
 * شود.
 *
 * **ردیف‌های مشکل‌دار پیش از زدن دکمه هشدار می‌دهند** و نه بعدش: سرور
 * آن‌ها را جدا می‌فرستد تا صفحه بتواند بگوید چه چیزی مانع است.
 *
 * @see docs/SPEC.md بخش ۱۳ و ۱۴
 */
export default function CheckoutPage() {
  const router = useRouter();
  const { user, isLoading: authLoading } = useAuth();

  const info = useCheckout(user !== null);
  const place = usePlaceOrder();

  const [addressId, setAddressId] = useState<number | null>(null);
  const [note, setNote] = useState("");

  if (authLoading || (user !== null && info.isLoading)) {
    return <LoadingBlock />;
  }

  if (user === null) {
    return (
      <div className="space-y-4">
        <h1 className="text-2xl font-bold">پرداخت</h1>
        <Alert tone="info">برای ثبت سفارش باید وارد شوید.</Alert>
        <Button asChild>
          <Link href="/login?next=/checkout">ورود</Link>
        </Button>
      </div>
    );
  }

  if (info.isError) {
    return <Alert tone="error">{errorMessage(info.error)}</Alert>;
  }

  const data = info.data;

  if (data === undefined) {
    return <Alert tone="info">سبد خرید خالی است.</Alert>;
  }

  const chosen = addressId ?? data.addresses.find((one) => one.is_default)?.id ?? null;
  const blocked = data.blocked_lines.length > 0 || data.totals.below_minimum;

  return (
    <div className="space-y-6">
      <h1 className="text-2xl font-bold">پرداخت</h1>

      {data.blocked_lines.length > 0 && (
        <Alert tone="warning">
          <p className="font-medium">این ردیف‌ها قابل خرید نیستند:</p>
          <ul className="mt-1 list-inside list-disc">
            {data.blocked_lines.map((row) => (
              <li key={row.name}>
                {row.name} — {row.problem}
              </li>
            ))}
          </ul>
          <Link href="/cart" className="mt-2 inline-block font-medium underline">
            بازگشت به سبد
          </Link>
        </Alert>
      )}

      {data.totals.below_minimum && (
        <Alert tone="warning">
          حداقل مبلغ سفارش {formatToman(data.totals.min_total_rial)} است.
        </Alert>
      )}

      <div className="grid gap-6 lg:grid-cols-[1fr_20rem] lg:items-start">
        <div className="space-y-6">
          <section className="space-y-3">
            <h2 className="font-bold">آدرس تحویل</h2>

            {data.addresses.length === 0 ? (
              <Alert tone="info">
                آدرسی ثبت نکرده‌اید.{" "}
                <Link href="/account/addresses" className="font-medium underline">
                  افزودن آدرس
                </Link>
              </Alert>
            ) : (
              <ul className="space-y-2">
                {data.addresses.map((address) => {
                  const on = chosen === address.id;

                  return (
                    <li key={address.id}>
                      <button
                        type="button"
                        aria-pressed={on}
                        onClick={() => setAddressId(address.id)}
                        className={cn(
                          "w-full rounded-2xl border p-3 text-start text-sm transition",
                          on
                            ? "border-brand ring-brand ring-1"
                            : "border-line hover:bg-page-tint",
                        )}
                      >
                        <span className="font-medium">
                          {address.province} — {address.city}
                        </span>
                        <span className="text-ink-muted mt-1 block leading-6">
                          {address.address}
                        </span>
                        {address.phone !== null && (
                          <span className="text-ink-muted block" dir="ltr" data-numeric>
                            {address.phone}
                          </span>
                        )}
                      </button>
                    </li>
                  );
                })}
              </ul>
            )}
          </section>

          <section className="space-y-2">
            <h2 className="font-bold">یادداشت برای فروشنده</h2>
            <textarea
              rows={3}
              className={inputClass}
              placeholder="اختیاری"
              value={note}
              onChange={(event) => setNote(event.target.value)}
            />
          </section>
        </div>

        <aside className="glass-card space-y-3 rounded-2xl p-4 lg:sticky lg:top-24">
          <h2 className="font-bold">جمع سفارش</h2>

          <dl className="space-y-2 text-sm">
            <Row label="کالاها (بدون مالیات)" rial={data.totals.items_net_rial} />
            <Row
              label={`مالیات (${toPersianDigits(data.totals.vat_rate_bp / 100)}٪)`}
              rial={data.totals.vat_rial}
            />
            <Row label="ارسال" rial={data.totals.shipping_rial} />

            <div className="border-line flex items-baseline justify-between border-t pt-2">
              <dt className="font-medium">قابل پرداخت</dt>
              <dd className="font-bold" data-numeric>
                {formatToman(data.totals.total_rial)}
              </dd>
            </div>
          </dl>

          <div className="text-ink-muted border-line space-y-1 border-t pt-3 text-xs leading-6">
            <p>گروه شما: {data.group.name}</p>
            {data.group.payment_deadline_hours !== null && (
              <p>
                مهلت پرداخت: {toPersianDigits(data.group.payment_deadline_hours)} ساعت پس
                از ثبت
              </p>
            )}
            <p>
              {data.group.allow_cheque
                ? "پرداخت با فیش، کارت‌به‌کارت یا چک."
                : "پرداخت با فیش یا کارت‌به‌کارت."}
            </p>
          </div>

          {place.isError && <Alert tone="error">{errorMessage(place.error)}</Alert>}

          <Button
            className="w-full justify-center"
            loading={place.isPending}
            disabled={blocked}
            onClick={() =>
              place.mutate(
                { addressId: chosen, note },
                {
                  // پرداخت در صفحه سفارش انجام می‌شود، پس مستقیم همان‌جا
                  // می‌رویم و مشتری دنبال سفارشش نمی‌گردد.
                  onSuccess: (order) => router.push(`/account/orders/${order.id}`),
                },
              )
            }
          >
            ثبت سفارش
          </Button>

          <p className="text-ink-muted text-xs leading-6">
            پس از ثبت، فیش یا چک را در صفحه همان سفارش ثبت می‌کنید. موجودی از همان لحظه
            ثبت برای شما رزرو می‌شود.
          </p>
        </aside>
      </div>
    </div>
  );
}

function Row({ label, rial }: { label: string; rial: number }) {
  return (
    <div className="flex items-baseline justify-between gap-2">
      <dt className="text-ink-muted">{label}</dt>
      <dd data-numeric>{formatToman(rial)}</dd>
    </div>
  );
}
