"use client";

import { useState } from "react";

import { IconPhone } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import { useProfile, useSaveProfile } from "@/lib/api/account";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { cn } from "@/lib/cn";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";

/**
 * پروفایل و اطلاعات فاکتور.
 *
 * **موبایل و گروه خواندنی‌اند.** موبایل شناسه ورود است و عوض کردنش
 * یعنی عوض کردن حساب؛ گروه قیمت را تعیین می‌کند و انتخابش دست فروشنده
 * است. سرور هم همین دو را نمی‌پذیرد، پس اینجا فقط نمایش داده می‌شوند و
 * دکمه بی‌فایده ساخته نمی‌شود.
 *
 * «نام فاکتوری» از «نام» جداست، چون روی فاکتور رسمی باید نام حقوقی
 * بیاید و نه نامی که مشتری خودش را با آن صدا می‌زند (SPEC بخش ۱۶).
 *
 * @see docs/SPEC.md بخش ۱۶ و ۱۸
 */
export default function ProfilePage() {
  const profile = useProfile();
  const save = useSaveProfile();

  if (profile.isLoading) {
    return <LoadingBlock />;
  }

  if (profile.isError || profile.data === undefined) {
    return <Alert tone="error">{errorMessage(profile.error)}</Alert>;
  }

  return <Form initial={profile.data} save={save} />;
}

function Form({
  initial,
  save,
}: {
  initial: {
    name: string | null;
    mobile: string;
    invoice_name: string | null;
    national_id: string | null;
    economic_code: string | null;
  };
  save: ReturnType<typeof useSaveProfile>;
}) {
  const [name, setName] = useState(initial.name ?? "");
  const [invoiceName, setInvoiceName] = useState(initial.invoice_name ?? "");
  const [nationalId, setNationalId] = useState(initial.national_id ?? "");
  const [economicCode, setEconomicCode] = useState(initial.economic_code ?? "");

  const dirty =
    name !== (initial.name ?? "") ||
    invoiceName !== (initial.invoice_name ?? "") ||
    nationalId !== (initial.national_id ?? "") ||
    economicCode !== (initial.economic_code ?? "");

  // فیلد ۴۸ پیکسلی روی گوشی (۱۶ پیکسل فونت هم از globals.css می‌آید).
  const input = cn(inputClass, "h-12 rounded-2xl px-4 lg:h-auto lg:rounded-xl lg:px-3");

  const submit = () =>
    save.mutate({
      name,
      invoice_name: invoiceName === "" ? null : invoiceName,
      national_id: nationalId === "" ? null : nationalId,
      economic_code: economicCode === "" ? null : economicCode,
    });

  return (
    <form
      className="max-w-xl space-y-4"
      onSubmit={(event) => {
        event.preventDefault();
        if (dirty && !save.isPending) submit();
      }}
    >
      {/* موبایل: یک ردیف فقط‌خواندنی با قفل، نه فیلدی که خاکستری شده. */}
      <section className="bg-surface ring-line/70 flex items-center gap-3 rounded-3xl p-4 ring-1">
        <span className="bg-brand-tint text-brand-fg grid size-11 shrink-0 place-items-center rounded-2xl">
          <IconPhone className="size-5" />
        </span>
        <div className="min-w-0 flex-1">
          <p className="text-ink-muted text-xs">شمارهٔ موبایل (شناسه ورود)</p>
          <p className="text-base font-bold" dir="ltr" data-numeric>
            {toPersianDigits(initial.mobile)}
          </p>
        </div>
        <span className="bg-page-tint text-ink-muted rounded-full px-2.5 py-1 text-[11px]">
          ثابت
        </span>
      </section>
      <p className="text-ink-muted -mt-1 px-1 text-xs leading-6">
        برای تغییر شماره با ما تماس بگیرید؛ شماره، شناسهٔ ورود شماست.
      </p>

      <section className="bg-surface ring-line/70 space-y-4 rounded-3xl p-4 ring-1 sm:p-5">
        <h2 className="font-bold">نام شما</h2>

        <Field label="نام" required error={fieldError(save.error, "name")}>
          {(props) => (
            <input
              {...props}
              className={input}
              autoComplete="name"
              enterKeyHint="next"
              value={name}
              onChange={(event) => setName(event.target.value)}
            />
          )}
        </Field>
      </section>

      <section className="bg-surface ring-line/70 space-y-4 rounded-3xl p-4 ring-1 sm:p-5">
        <div>
          <h2 className="font-bold">اطلاعات فاکتور</h2>
          <p className="text-ink-muted mt-0.5 text-xs leading-6">
            اختیاری؛ فقط برای فاکتور رسمی (حقوقی) لازم است.
          </p>
        </div>

        <Field
          label="نام فاکتوری"
          hint="خالی یعنی روی فاکتور همان نام بالا می‌آید."
          error={fieldError(save.error, "invoice_name")}
        >
          {(props) => (
            <input
              {...props}
              className={input}
              enterKeyHint="next"
              value={invoiceName}
              onChange={(event) => setInvoiceName(event.target.value)}
            />
          )}
        </Field>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="شناسه ملی" error={fieldError(save.error, "national_id")}>
            {(props) => (
              <input
                {...props}
                className={input}
                dir="ltr"
                inputMode="numeric"
                enterKeyHint="next"
                value={nationalId}
                onChange={(event) => setNationalId(toEnglishDigits(event.target.value))}
              />
            )}
          </Field>

          <Field label="کد اقتصادی" error={fieldError(save.error, "economic_code")}>
            {(props) => (
              <input
                {...props}
                className={input}
                dir="ltr"
                inputMode="numeric"
                enterKeyHint="done"
                value={economicCode}
                onChange={(event) => setEconomicCode(toEnglishDigits(event.target.value))}
              />
            )}
          </Field>
        </div>
      </section>

      {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}
      {save.isSuccess && !save.isPending && !dirty && (
        <Alert tone="success">ذخیره شد.</Alert>
      )}

      <Button
        type="submit"
        className="h-12 w-full rounded-2xl text-base lg:h-11 lg:w-auto lg:px-8 lg:text-sm"
        loading={save.isPending}
        disabled={!dirty}
      >
        ذخیره تغییرات
      </Button>
    </form>
  );
}
