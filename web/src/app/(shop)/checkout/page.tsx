"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useRef, useState } from "react";

import {
  ChequeBuilder,
  draftDueDate,
  presetCheques,
  type ChequeDraft,
} from "@/components/shop/cheque/cheque-builder";
import { dueLabel, durationLabel, weightedDay } from "@/lib/cheque-math";

import { AddressForm } from "@/components/shop/address-form";
import { IconCheck, IconPin } from "@/components/shop/icons";
import { Steps } from "@/components/shop/steps";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { ApiError, fieldError } from "@/lib/api/errors";
import { useCart, useCheckout, usePlaceOrder } from "@/lib/api/cart";
import { errorMessage } from "@/lib/api/errors";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";
import { uuid } from "@/lib/uuid";
import { isValidBuyerId, type BuyerIdType } from "@/lib/iran-id";

import { Money } from "@/components/ui/money";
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
  const cart = useCart();
  const place = usePlaceOrder();

  const [addressId, setAddressId] = useState<number | null>(null);
  // پنجرهٔ «آدرس تازه» همین‌جا، بی بیرون رفتن از پرداخت.
  const [addingAddress, setAddingAddress] = useState(false);
  const [note, setNote] = useState("");
  const [nameInput, setNameInput] = useState<string | null>(null);
  // کد ملی یا اقتصادی: اجباری و روی فاکتور می‌آید؛ اگر قبلاً ثبت شده، پیش‌پر است.
  const [idTypeInput, setIdTypeInput] = useState<BuyerIdType | null>(null);
  const [idInput, setIdInput] = useState<string | null>(null);
  // مرحلهٔ ۲: اطلاعات و آدرس. مرحلهٔ ۳: روش پرداخت و چک. (۱ سبد است و ۴ صفحهٔ سفارش.)
  const [step, setStep] = useState<2 | 3>(2);

  // نقدی یا چکی، سهم چک و رأس همه از انتخاب ردیف‌های سبد می‌آیند (سرور).
  const quote = info.data?.cheque ?? null;
  const termDays = quote?.term_days ?? 0;
  const [drafts, setDrafts] = useState<ChequeDraft[] | null>(null);
  const defaultPortion = quote?.cheque_portion_rial ?? 0;
  const defaultSingleMax = quote?.single_max_days ?? termDays;
  // چک پیش‌فرض یک بار برای هر مبلغ و روز ساخته می‌شود تا کلیدش ثابت بماند.
  const defaultCheques = useMemo(
    () =>
      defaultPortion > 0
        ? presetCheques(1, defaultPortion, termDays, defaultSingleMax)
        : [],
    [defaultPortion, termDays, defaultSingleMax],
  );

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
          <Link href="/login?next=/cart">ورود</Link>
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

  const downgraded = (cart.data?.lines ?? []).filter(
    (line) => line.cheque_notice !== null,
  );
  const chosen = addressId ?? data.addresses.find((one) => one.is_default)?.id ?? null;
  const customerName = (nameInput ?? data.customer_name ?? "").trim();
  const nameInvalid = customerName.length < 3;

  const savedId = data.buyer_id;
  const idType: BuyerIdType =
    idTypeInput ??
    (savedId?.national_id || !savedId?.economic_code ? "national" : "economic");
  const idValue = toEnglishDigits(
    idInput ??
      (idType === "national"
        ? (savedId?.national_id ?? "")
        : (savedId?.economic_code ?? "")),
  ).replace(/\D/g, "");
  const idInvalid = !isValidBuyerId(idType, idValue);

  // سهم چکی را **سیستم** تعیین می‌کند: ردیف‌های چکی، و اگر از سقف اعتبار
  // بیشتر باشند، بالای سقف به یک نسبت از همه نقد می‌شود. مشتری انتخابی ندارد.
  const cheque = data.cheque ?? null;
  const isCheque = cheque !== null && cheque.has_cheque && cheque.cheque_portion_rial > 0;
  const orderTotal = cheque?.total_rial ?? data.totals.total_rial;
  const chequePortion = cheque?.cheque_portion_rial ?? 0;
  const cashPortion = cheque?.cash_portion_rial ?? 0;
  const chequeOnly = isCheque && cashPortion === 0;
  const singleMax = cheque?.single_max_days ?? termDays;

  const chequeList = drafts ?? defaultCheques;
  const scheduled = chequeList.map((d) => ({ amount: d.amount ?? 0, day: d.day }));
  const chequesSum = scheduled.reduce((t, c) => t + c.amount, 0);
  const chequesReady =
    !isCheque ||
    (chequesSum === chequePortion &&
      weightedDay(scheduled) <= termDays + 1e-9 &&
      chequeList.every(
        (d) =>
          (d.amount ?? 0) > 0 &&
          d.day >= 0 &&
          d.day <= singleMax &&
          d.sayad.length === 16 &&
          d.bank !== "" &&
          d.image !== null,
      ));

  // مرحلهٔ اطلاعات کامل است؟ بدون آن، «ادامه» باز نمی‌شود.
  const infoBlocked = chosen === null || nameInvalid || idInvalid;

  const blocked =
    data.blocked_lines.length > 0 ||
    data.totals.below_minimum ||
    infoBlocked ||
    (isCheque && chequePortion < 1) ||
    !chequesReady;

  const signature = `${chosen}|${note}|${customerName}|${idType}:${idValue}|${data.totals.total_rial}|${data.totals.base_unit_count}|${data.blocked_lines.length}|${orderTotal}|${isCheque ? `${chequePortion}|${termDays}|${chequeList.map((d) => `${d.amount}@${d.day}#${d.sayad}`).join(",")}` : 0}`;

  const submit = () => {
    if (keyRef.current === null || keyRef.current.signature !== signature) {
      keyRef.current = { key: uuid(), signature };
    }

    place.mutate(
      {
        addressId: chosen,
        note,
        customerName,
        buyerIdType: idType,
        buyerId: idValue,
        idempotencyKey: keyRef.current.key,
        cheques: isCheque
          ? chequeList.map((d) => ({
              amount_rial: d.amount ?? 0,
              due_date: draftDueDate(d.day),
              sayad_id: d.sayad,
              bank: d.bank,
              number: d.number,
              image: d.image,
            }))
          : [],
      },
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
      <Steps current={step} />

      <h1 className="text-2xl font-bold">
        {step === 2 ? "اطلاعات و آدرس" : "چک و تسویه"}
      </h1>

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

      {/* ردیفی که چکی انتخاب شده ولی برای این حساب نقدی حساب شد: پیش از پرداخت گفته شود. */}
      {downgraded.length > 0 && (
        <Alert tone="warning">
          <p className="font-medium">
            این کالاها چکی انتخاب شده بودند ولی نقدی حساب شدند:
          </p>
          <ul className="mt-1 list-inside list-disc">
            {downgraded.map((line) => (
              <li key={line.id}>
                {line.name} — {line.cheque_notice}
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
          حداقل مبلغ سفارش <Money rial={data.totals.min_total_rial} /> است.
        </Alert>
      )}

      <div className="grid gap-6 lg:grid-cols-[1fr_20rem] lg:items-start">
        <div className="space-y-6">
          {step === 2 && (
            <>
              <section className="space-y-2">
                <Field
                  label="نام و نام خانوادگی گیرنده/خریدار"
                  required
                  error={
                    fieldError(place.error, "customer_name") ??
                    (nameInput !== null && nameInvalid
                      ? "نام باید حداقل ۳ نویسه باشد."
                      : undefined)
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

                <div className="space-y-2">
                  <div
                    role="radiogroup"
                    aria-label="نوع شناسهٔ خریدار"
                    className="border-line inline-flex rounded-2xl border p-0.5"
                  >
                    {(
                      [
                        ["national", "کد ملی"],
                        ["economic", "کد اقتصادی"],
                      ] as const
                    ).map(([value, label]) => (
                      <button
                        key={value}
                        type="button"
                        role="radio"
                        aria-checked={idType === value}
                        onClick={() => {
                          setIdTypeInput(value);
                          setIdInput(null);
                        }}
                        className={cn(
                          "rounded-xl px-4 py-1.5 text-sm transition",
                          idType === value
                            ? "bg-brand text-white"
                            : "text-ink-muted hover:bg-page-tint",
                        )}
                      >
                        {label}
                      </button>
                    ))}
                  </div>

                  <Field
                    label={idType === "national" ? "کد ملی خریدار" : "کد اقتصادی خریدار"}
                    required
                    hint="روی فاکتور شما چاپ می‌شود."
                    error={
                      fieldError(place.error, "buyer_id") ??
                      (idInput !== null && idInvalid
                        ? idType === "national"
                          ? "کد ملی معتبر نیست؛ ۱۰ رقم را درست وارد کنید."
                          : "کد اقتصادی معتبر نیست؛ ۱۱ تا ۱۴ رقم را وارد کنید."
                        : undefined)
                    }
                  >
                    {(props) => (
                      <input
                        {...props}
                        className={inputClass}
                        dir="ltr"
                        inputMode="numeric"
                        maxLength={idType === "national" ? 10 : 14}
                        value={idValue}
                        onChange={(event) =>
                          setIdInput(
                            toEnglishDigits(event.target.value).replace(/\D/g, ""),
                          )
                        }
                      />
                    )}
                  </Field>
                </div>
              </section>

              <section className="space-y-3">
                <h2 className="flex items-center gap-2 font-bold">
                  <IconPin className="text-brand-fg size-4.5" />
                  آدرس تحویل
                </h2>

                {data.addresses.length === 0 ? (
                  <Alert tone="info">
                    آدرسی ثبت نکرده‌اید؛ یک آدرس تحویل اضافه کنید.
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
                                <span
                                  className="text-ink-muted block"
                                  dir="ltr"
                                  data-numeric
                                >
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

                <button
                  type="button"
                  onClick={() => setAddingAddress(true)}
                  className="border-line text-brand-deep hover:border-brand/50 hover:bg-brand-tint flex w-full items-center justify-center gap-2 rounded-3xl border-2 border-dashed p-3.5 text-sm font-semibold transition"
                >
                  <span className="text-lg leading-none">+</span>
                  آدرس جدید
                </button>

                {addingAddress && (
                  <AddressForm
                    address={null}
                    onClose={() => setAddingAddress(false)}
                    // آدرس تازه برای همین سفارش انتخاب می‌شود.
                    onSaved={(savedId) => setAddressId(savedId)}
                  />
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

              <Button
                className="h-12 w-full justify-center rounded-2xl text-base"
                disabled={infoBlocked}
                onClick={() => {
                  setStep(3);
                  window.scrollTo({ top: 0, behavior: "smooth" });
                }}
              >
                ادامه
              </Button>

              {infoBlocked && (
                <p className="text-ink-muted -mt-3 text-center text-xs">
                  نام، کد ملی یا اقتصادی و آدرس تحویل را کامل کنید.
                </p>
              )}
            </>
          )}

          {step === 3 && (
            <>
              {!isCheque ? (
                <Alert tone="info">
                  پرداخت این سفارش نقدی است. بعد از ثبت، در صفحهٔ سفارش فیش پرداخت را ثبت
                  می‌کنید.
                </Alert>
              ) : (
                <section className="space-y-3">
                  {isCheque && (
                    <>
                      <div className="glass-card flex flex-wrap items-center gap-3 rounded-3xl p-4 text-sm">
                        <span className="bg-brand inline-block size-2 animate-pulse rounded-full" />
                        <span className="text-ink-muted">رأس چک‌ها:</span>
                        <b>{dueLabel(termDays, true)}</b>
                        <span className="text-ink-muted text-xs">
                          ({durationLabel(termDays)})
                        </span>
                        <Link
                          href="/cart"
                          className="text-brand-deep text-xs font-semibold underline"
                        >
                          تغییر تاریخ کالاها
                        </Link>
                        {!chequeOnly && (
                          <span className="ms-auto text-xs">
                            سهم نقد: <Money rial={cashPortion} />
                          </span>
                        )}
                      </div>

                      <ChequeBuilder
                        portion={chequePortion}
                        termDays={termDays}
                        singleMaxDays={singleMax}
                        maxCount={cheque?.max_count ?? 0}
                        minAmount={cheque?.min_amount_rial ?? 0}
                        drafts={chequeList}
                        onChange={setDrafts}
                        serverError={(field) => fieldError(place.error, field)}
                      />
                    </>
                  )}
                </section>
              )}

              <Button
                variant="secondary"
                className="h-11 w-full justify-center rounded-2xl"
                onClick={() => {
                  setStep(2);
                  window.scrollTo({ top: 0, behavior: "smooth" });
                }}
              >
                بازگشت به اطلاعات
              </Button>
            </>
          )}
        </div>

        <aside className="glass-card bg-brand-tint border-brand-line space-y-3 rounded-3xl p-4 lg:sticky lg:top-40">
          <h2 className="font-bold">جمع سفارش</h2>

          <dl className="space-y-2 text-sm">
            {/* ردیف‌های زیر با قیمت نقدی‌اند؛ در حالت چکی فقط جمع چکی می‌آید. */}
            {!isCheque && (
              <>
                <Row label="کالاها (بدون مالیات)" rial={data.totals.items_net_rial} />
                <Row
                  label={`مالیات (${toPersianDigits(data.totals.vat_rate_bp / 100)}٪)`}
                  rial={data.totals.vat_rial}
                />
                <Row label="ارسال" rial={data.totals.shipping_rial} />
              </>
            )}

            <div
              className={cn(
                "flex items-baseline justify-between",
                !isCheque && "border-line border-t pt-2",
              )}
            >
              <dt className="font-medium">{isCheque ? "جمع سفارش" : "قابل پرداخت"}</dt>
              <dd className="text-brand-fg text-lg font-bold" data-numeric>
                <Money rial={orderTotal} />
              </dd>
            </div>

            {isCheque && (
              <>
                <Row label="با چک" rial={chequePortion} />
                {cashPortion > 0 && <Row label="نقدی" rial={cashPortion} />}
              </>
            )}
          </dl>

          {step === 3 && (
            <>
              {chosen === null && data.addresses.length > 0 && (
                <p className="text-xs text-amber-700 dark:text-amber-400">
                  یک آدرس تحویل انتخاب کنید.
                </p>
              )}

              {isCheque && !chequesReady && (
                <p className="text-xs text-amber-700">
                  چک‌ها را کامل کنید: جمع برابر مبلغ چکی، رأس در محدوده، صیادی ۱۶ رقمی،
                  بانک و عکس هر چک.
                </p>
              )}

              {place.isError && (
                <Alert tone="error">{placeErrorMessage(place.error)}</Alert>
              )}

              <Button
                className="h-12 w-full justify-center rounded-2xl"
                loading={place.isPending}
                disabled={blocked}
                onClick={submit}
              >
                ثبت سفارش
              </Button>

              <p className="text-ink-muted text-xs leading-6">
                موجودی از همان لحظه ثبت برای شما رزرو می‌شود.
              </p>
            </>
          )}
        </aside>
      </div>
    </div>
  );
}

/** خطاهای خرید اعتباری را روشن‌تر از متن عمومی نشان می‌دهد. */
function placeErrorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.code === "CHEQUE_PRICE_MISSING") {
      const items = Array.isArray(error.meta.items) ? error.meta.items.map(String) : [];

      return items.length > 0
        ? `این کالاها قیمت چکی ندارند: ${items.join("، ")}. آن‌ها را از سبد حذف کنید یا نقدی بخرید.`
        : "برخی کالاهای سبد قیمت چکی ندارند.";
    }

    if (error.code === "CHEQUE_NOT_ALLOWED") {
      return error.message !== "" ? error.message : "خرید اعتباری برای شما ممکن نیست.";
    }
  }

  return errorMessage(error);
}

function Row({ label, rial }: { label: string; rial: number }) {
  return (
    <div className="flex items-baseline justify-between gap-2">
      <dt className="text-ink-muted">{label}</dt>
      <dd data-numeric>
        <Money rial={rial} />
      </dd>
    </div>
  );
}
