"use client";

import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Money } from "@/components/ui/money";
import { MoneyInput } from "@/components/ui/money-input";
import type { DeskPaymentDraft } from "@/lib/api/order-desk";
import { cn } from "@/lib/cn";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";

const METHODS: { value: DeskPaymentDraft["method"]; label: string }[] = [
  { value: "receipt", label: "فیش بانکی" },
  { value: "card_transfer", label: "کارت‌به‌کارت" },
  { value: "credit", label: "اعتبار مشتری" },
];

let seq = 0;
export function newPayment(
  amount: number | null,
  method: DeskPaymentDraft["method"] = "receipt",
): DeskPaymentDraft {
  seq += 1;

  return {
    key: `p${seq}-${Date.now()}`,
    method,
    amount_rial: amount,
    reference: "",
    card_last4: "",
    image: null,
  };
}

/** مشکل یک پرداخت (برای قفل کردن «ادامه» و پیام کنار فیلد)؛ null یعنی درست است. */
export function paymentProblem(
  draft: DeskPaymentDraft,
  creditAvailableRial: number,
): string | null {
  if (draft.amount_rial === null || draft.amount_rial < 1) return "مبلغ را وارد کنید.";
  if (draft.method === "card_transfer" && draft.card_last4.length !== 4) {
    return "چهار رقم آخر کارت را وارد کنید.";
  }
  if (draft.method === "credit" && draft.amount_rial > creditAvailableRial) {
    return "بیشتر از اعتبار مشتری است.";
  }

  return null;
}

/**
 * پرداخت نقدیِ همراه ثبت سفارش: فیش، کارت‌به‌کارت یا اعتبار مشتری.
 *
 * اختیاری است؛ خالی گذاشتنش یعنی پرداخت بعداً از صفحهٔ سفارش ثبت می‌شود. هر
 * پرداخت «در انتظار بررسی» ثبت می‌شود و حسابدار تأییدش می‌کند (اعتبار فوری
 * تأیید می‌شود). سقف‌ها (بدهی، سهم نقدی) را سرور می‌سنجد.
 */
export function CashPayments({
  cashRial,
  creditAvailableRial,
  drafts,
  onChange,
}: {
  cashRial: number;
  creditAvailableRial: number;
  drafts: DeskPaymentDraft[];
  onChange: (drafts: DeskPaymentDraft[]) => void;
}) {
  const paid = drafts.reduce((sum, draft) => sum + (draft.amount_rial ?? 0), 0);
  const remaining = cashRial - paid;
  const over = paid > cashRial;
  const pct = cashRial > 0 ? Math.min(100, (paid / cashRial) * 100) : 0;

  const patch = (key: string, change: Partial<DeskPaymentDraft>) =>
    onChange(
      drafts.map((draft) => (draft.key === key ? { ...draft, ...change } : draft)),
    );

  return (
    <div className="space-y-4">
      <div className="bg-page-tint space-y-2 rounded-2xl p-4">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <p className="text-ink-muted text-xs">مبلغ نقدی سفارش</p>
            <p className="text-2xl font-black">
              <Money rial={cashRial} />
            </p>
          </div>
          <div className="text-end">
            <p className="text-ink-muted text-xs">
              {over ? "بیشتر از مبلغ" : "مانده برای ثبت"}
            </p>
            <p
              className={cn(
                "text-lg font-bold",
                over && "text-red-600 dark:text-red-400",
                !over && remaining === 0 && paid > 0 && "text-emerald-600",
              )}
            >
              <Money rial={Math.abs(remaining)} />
            </p>
          </div>
        </div>

        <div className="bg-surface h-2.5 overflow-hidden rounded-full">
          <div
            className={cn(
              "h-full rounded-full transition-[width] duration-500",
              over ? "bg-red-500" : paid === cashRial ? "bg-emerald-500" : "bg-brand",
            )}
            style={{ width: `${pct}%` }}
          />
        </div>
      </div>

      {drafts.length === 0 && (
        <p className="text-ink-muted rounded-xl border border-dashed p-4 text-center text-sm">
          هنوز پرداختی وارد نشده. اگر فیش دارید اضافه کنید؛ وگرنه «ادامه» را بزنید و بعداً
          از صفحهٔ سفارش ثبت کنید.
        </p>
      )}

      <ol className="space-y-3">
        {drafts.map((draft, index) => {
          const problem = paymentProblem(draft, creditAvailableRial);

          return (
            <li
              key={draft.key}
              className="border-line space-y-3 rounded-2xl border p-3 sm:p-4"
            >
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-sm font-bold">
                  پرداخت {toPersianDigits(index + 1)}
                </span>
                <button
                  type="button"
                  onClick={() => onChange(drafts.filter((one) => one.key !== draft.key))}
                  className="text-ink-muted rounded-full px-2 py-1 text-xs hover:bg-rose-500/10 hover:text-rose-600"
                >
                  حذف
                </button>
              </div>

              <div
                className="flex flex-wrap gap-2"
                role="radiogroup"
                aria-label="روش پرداخت"
              >
                {METHODS.map((method) => {
                  const active = draft.method === method.value;

                  return (
                    <button
                      key={method.value}
                      type="button"
                      role="radio"
                      aria-checked={active}
                      disabled={method.value === "credit" && creditAvailableRial <= 0}
                      onClick={() => patch(draft.key, { method: method.value })}
                      className={cn(
                        "rounded-full border px-3 py-1.5 text-sm transition disabled:cursor-not-allowed disabled:opacity-40",
                        active
                          ? "border-brand bg-brand text-white"
                          : "border-line hover:bg-page-tint",
                      )}
                    >
                      {method.label}
                      {method.value === "credit" && creditAvailableRial > 0 && (
                        <span className="ms-1 text-[11px] opacity-80">
                          (<Money rial={creditAvailableRial} />)
                        </span>
                      )}
                    </button>
                  );
                })}
              </div>

              <div className="grid gap-3 sm:grid-cols-2">
                <Field
                  label="مبلغ"
                  required
                  error={
                    draft.amount_rial !== null && problem?.includes("اعتبار")
                      ? problem
                      : undefined
                  }
                >
                  {(props) => (
                    <MoneyInput
                      {...props}
                      valueRial={draft.amount_rial}
                      onChangeRial={(amount_rial) => patch(draft.key, { amount_rial })}
                    />
                  )}
                </Field>

                {draft.method === "card_transfer" && (
                  <Field label="چهار رقم آخر کارت" required>
                    {(props) => (
                      <input
                        {...props}
                        value={draft.card_last4}
                        onChange={(event) =>
                          patch(draft.key, {
                            card_last4: toEnglishDigits(event.target.value)
                              .replace(/\D/g, "")
                              .slice(0, 4),
                          })
                        }
                        inputMode="numeric"
                        dir="ltr"
                        className={inputClass}
                      />
                    )}
                  </Field>
                )}

                {draft.method !== "credit" && (
                  <>
                    <Field label="شمارهٔ پیگیری (اختیاری)">
                      {(props) => (
                        <input
                          {...props}
                          value={draft.reference}
                          onChange={(event) =>
                            patch(draft.key, { reference: event.target.value })
                          }
                          maxLength={64}
                          dir="ltr"
                          className={inputClass}
                        />
                      )}
                    </Field>

                    <Field label="عکس فیش (اختیاری)">
                      {(props) => (
                        <input
                          {...props}
                          type="file"
                          accept="image/jpeg,image/png,image/webp"
                          onChange={(event) =>
                            patch(draft.key, { image: event.target.files?.[0] ?? null })
                          }
                          className={`${inputClass} file:me-3 file:border-0 file:bg-transparent`}
                        />
                      )}
                    </Field>
                  </>
                )}
              </div>

              {draft.method === "credit" && (
                <p className="text-ink-muted text-xs">
                  اعتبار همان لحظه از حساب مشتری کم و پرداخت تأیید می‌شود.
                </p>
              )}
            </li>
          );
        })}
      </ol>

      <Button
        variant="secondary"
        onClick={() =>
          onChange([...drafts, newPayment(remaining > 0 ? remaining : null)])
        }
      >
        + افزودن فیش یا پرداخت
      </Button>
    </div>
  );
}
