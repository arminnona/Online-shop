"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import { useProfile, useSaveProfile } from "@/lib/api/account";
import { errorMessage, fieldError } from "@/lib/api/errors";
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
    group_name: string;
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

  return (
    <div className="max-w-xl space-y-5">
      <section className="glass-card space-y-4 rounded-3xl p-5">
        <h2 className="font-bold">حساب</h2>

        <dl className="grid grid-cols-2 gap-3 text-sm">
          <div>
            <dt className="text-ink-muted text-xs">موبایل</dt>
            <dd dir="ltr" data-numeric>
              {toPersianDigits(initial.mobile)}
            </dd>
          </div>
          <div>
            <dt className="text-ink-muted text-xs">گروه مشتری</dt>
            <dd>{initial.group_name}</dd>
          </div>
        </dl>

        <p className="text-ink-muted text-xs leading-6">
          موبایل شناسه ورود شماست و گروه مشتری را فروشنده تعیین می‌کند؛ برای تغییرشان با
          ما تماس بگیرید.
        </p>
      </section>

      <section className="glass-card space-y-4 rounded-3xl p-5">
        <h2 className="font-bold">نام و اطلاعات فاکتور</h2>

        {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}
        {save.isSuccess && !save.isPending && <Alert tone="success">ذخیره شد.</Alert>}

        <Field label="نام" required error={fieldError(save.error, "name")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={name}
              onChange={(event) => setName(event.target.value)}
            />
          )}
        </Field>

        <Field
          label="نام فاکتوری"
          hint="نامی که روی فاکتور رسمی می‌آید؛ خالی یعنی همان نام بالا."
          error={fieldError(save.error, "invoice_name")}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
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
                className={inputClass}
                dir="ltr"
                inputMode="numeric"
                value={nationalId}
                onChange={(event) => setNationalId(toEnglishDigits(event.target.value))}
              />
            )}
          </Field>

          <Field label="کد اقتصادی" error={fieldError(save.error, "economic_code")}>
            {(props) => (
              <input
                {...props}
                className={inputClass}
                dir="ltr"
                inputMode="numeric"
                value={economicCode}
                onChange={(event) => setEconomicCode(toEnglishDigits(event.target.value))}
              />
            )}
          </Field>
        </div>

        <Button
          className="h-11 rounded-2xl"
          loading={save.isPending}
          onClick={() =>
            save.mutate({
              name,
              invoice_name: invoiceName === "" ? null : invoiceName,
              national_id: nationalId === "" ? null : nationalId,
              economic_code: economicCode === "" ? null : economicCode,
            })
          }
        >
          ذخیره
        </Button>
      </section>
    </div>
  );
}
