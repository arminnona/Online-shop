"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useRef, useState } from "react";

import { PaymentInfoCard } from "@/components/shop/payment-info-card";
import { IconCheck, IconPin } from "@/components/shop/icons";
import { Steps } from "@/components/shop/steps";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { fieldError } from "@/lib/api/errors";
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
  const [nameInput, setNameInput] = useState<string | null>(null);

  // کلید یکتای ثبت سفارش: تا وقتی سبد و آدرس و یادداشت همان است ثابت
  // می‌ماند (تا ارسال دوباره سفارش تکراری نسازد) و فقط بعد از موفقیت یا
  // تغییر سبد تازه می‌شود.
  const keyRef = useRef<{ key: string; signature: string } | null>(null);

  if (authLoading || (user !== null && info.isLoading)) {
    return (
      <div className="grid gap-6 lg:grid-cols-[1fr_22rem]" aria-hidden>
        <div className="skeleton h-64 rounded-3xl" />
        <div className="skeleton h-72 rounded-3xl" />
      </div>
    );
  }

  if (user === null) {
    return (
      <div className="space-y-4">
        <Steps current={2} />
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
  const customerName = (nameInput ?? data.customer_name ?? "").trim();
  const nameInvalid = customerName.length < 3;
  const blocked =
    data.blocked_lines.length > 0 ||
    data.totals.below_minimum ||
    chosen === null ||
    nameInvalid;

  const signature = `${chosen}|${note}|${customerName}|${data.totals.total_rial}|${data.totals.base_unit_count}|${data.blocked_lines.length}`;

  const submit = () => {
    if (keyRef.current === null || keyRef.current.signature !== signature) {
      keyRef.current = { key: crypto.randomUUID(), signature };
    }

    place.mutate(
      { addressId: chosen, note, customerName, idempotencyKey: keyRef.current.key },
      {
        // پرداخت در صفحه سفارش انجام می‌شود، پس مستقیم همان‌جا
        // می‌رویم و مشتری دنبال سفارشش نمی‌گردد.
        onSuccess: (order) => {
          keyRef.current = null;
          router.push(`/account/orders/${order.id}`);
        },
        // قیمت یا موجودی عوض شده؛ صفحه باید عدد تازه را نشان دهد.
        onError: () => {
          void info.refetch();
        },
      },
    );
  };

  return (
    <div className="space-y-6">
      <Steps current={2} />

      <h1 className="text-2xl font-bold">ثبت سفارش</h1>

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
          <section className="space-y-2">
            <Field
              label="نام و نام خانوادگی گیرنده/خریدار"
              required
              error={
                fieldError(place.error, "customer_name") ??
                (nameInput !== null && nameInvalid ? "نام باید حداقل ۳ نویسه باشد." : undefined)
              }
            >
              {(props) => (
                <input
                  {...props}
                  className={inputClass}
                  maxLength={100}
                  autoComplete="name"
                  value={nameInput ?? data.customer_name ?? ""}
                  onChange={(event) => setNameInput(event.target.value)}
                />
              )}
            </Field>
          </section>

          <section className="space-y-3">
            <h2 className="flex items-center gap-2 font-bold">
              <IconPin className="text-brand-fg size-4.5" />
              آدرس تحویل
            </h2>

            {data.addresses.length === 0 ? (
              <Alert tone="info">
                آدرسی ثبت نکرده‌اید.{" "}
                <Link href="/account/addresses" className="font-medium underline">
                  افزودن آدرس
                </Link>
              </Alert>
            ) : (
              /*
                گروه رادیویی واقعی و نه چند دکمه با aria-pressed:
                انتخاب یکی از چند، معنای رادیو است و صفحه‌خوان همین را
                می‌خواند — «۲ از ۳» را خودش می‌گوید.
              */
              <ul role="radiogroup" aria-label="آدرس تحویل" className="space-y-2">
                {data.addresses.map((address) => {
                  const on = chosen === address.id;

                  return (
                    <li key={address.id}>
                      <button
                        type="button"
                        role="radio"
                        aria-checked={on}
                        onClick={() => setAddressId(address.id)}
                        className={cn(
                          "flex w-full items-start gap-3 rounded-3xl border p-4 text-start text-sm transition",
                          on
                            ? "border-brand bg-brand-tint"
                            : "border-line hover:border-brand/40 hover:bg-page-tint",
                        )}
                      >
                        <span
                          className={cn(
                            "mt-0.5 grid size-5 shrink-0 place-items-center rounded-full border-2 transition",
                            on ? "border-brand bg-brand text-white" : "border-line",
                          )}
                          aria-hidden
                        >
                          {on && <IconCheck className="size-3" />}
                        </span>

                        <span className="min-w-0 flex-1">
                          <span className="flex flex-wrap items-center gap-2">
                            <span className="font-medium">
                              {address.province} — {address.city}
                            </span>
                            {address.is_default && (
                              <span className="pill bg-page-tint text-ink-muted">
                                پیش‌فرض
                              </span>
                            )}
                          </span>

                          <span className="text-ink-muted mt-1 block leading-6">
                            {address.address}
                          </span>

                          {address.phone !== null && (
                            <span className="text-ink-muted block" dir="ltr" data-numeric>
                              {address.phone}
                            </span>
                          )}
                        </span>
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

        <aside className="glass-card bg-brand-tint border-brand-line space-y-3 rounded-3xl p-4 lg:sticky lg:top-40">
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
              <dd className="text-brand-fg text-lg font-bold" data-numeric>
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

          {chosen === null && data.addresses.length > 0 && (
            <p className="text-xs text-amber-700 dark:text-amber-400">
              یک آدرس تحویل انتخاب کنید.
            </p>
          )}

          <PaymentInfoCard
            title="نحوه پرداخت پس از ثبت"
            allowedMethods={data.group.allowed_methods}
          />

          {place.isError && <Alert tone="error">{errorMessage(place.error)}</Alert>}

          <Button
            className="h-12 w-full justify-center rounded-2xl"
            loading={place.isPending}
            disabled={blocked}
            onClick={submit}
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
