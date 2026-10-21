"use client";

import { useEffect, useRef } from "react";

import { ChequeTimeline } from "@/components/shop/cheque/cheque-timeline";
import { RollingNumber } from "@/components/shop/cheque/rolling-number";
import { Field, inputClass } from "@/components/ui/field";
import { JalaliDatePicker } from "@/components/ui/jalali-date-picker";
import { Money } from "@/components/ui/money";
import { MoneyInput } from "@/components/ui/money-input";
import {
  addDaysIso,
  daysBetween,
  dueLabel,
  durationLabel,
  nextWindow,
  tehranToday,
  weightedDay,
} from "@/lib/cheque-math";
import { cn } from "@/lib/cn";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";
import {
  formatJalaliIso,
  gregorianToJalali,
  jalaliIsoToGregorianIso,
} from "@/lib/jalali";
import { useFileUrl } from "@/lib/use-file-url";

export const IRAN_BANKS = [
  "ملی",
  "ملت",
  "صادرات",
  "تجارت",
  "سپه",
  "رفاه",
  "مسکن",
  "کشاورزی",
  "پاسارگاد",
  "پارسیان",
  "سامان",
  "اقتصاد نوین",
  "سینا",
  "شهر",
  "دی",
  "آینده",
  "کارآفرین",
  "سرمایه",
  "خاورمیانه",
  "رسالت",
  "توسعه تعاون",
  "توسعه صادرات",
  "صنعت و معدن",
  "پست بانک",
  "گردشگری",
  "ایران زمین",
  "قرض‌الحسنه مهر ایران",
];

export interface ChequeDraft {
  key: string;
  amount: number | null;
  /** روز از امروز */
  day: number;
  sayad: string;
  bank: string;
  number: string;
  image: File | null;
  /**
   * مشتری مبلغ یا تاریخ این چک را خودش زده؛ سیستم دیگر به آن دست نمی‌زند.
   * چک خودکار باقی‌مانده را پر می‌کند (`rebalance`).
   */
  manual: boolean;
}

let seq = 0;
export function newDraft(amount: number | null, day: number): ChequeDraft {
  seq += 1;
  return {
    key: `c${seq}-${Date.now()}`,
    amount,
    day,
    sayad: "",
    bank: "",
    number: "",
    image: null,
    manual: false,
  };
}

/*
 | چک‌های خودکار، دور چک‌های دستی:
 |
 |   • مبلغ: باقی‌مانده (سهم چکی منهای چک‌های دستی) بین چک‌های خودکار مساوی
 |     تقسیم می‌شود؛ گرد به هزار تومان و باقیِ گرد کردن روی اولین چک خودکار.
 |   • تاریخ: روی تاریخ تسویه. اگر چک‌های دستی رأس را از تاریخ تسویه رد کنند،
 |     همهٔ چک‌های خودکار به اندازهٔ لازم جلو کشیده می‌شوند.
 |
 | جای دیرتر شدن (وقتی چک دستی زودتر است) خودکار پر نمی‌شود؛ زیر چک آخر
 | پیشنهاد داده می‌شود و مشتری خودش انتخاب می‌کند.
 */
export function rebalance(
  drafts: ChequeDraft[],
  portion: number,
  term: number,
  singleMax: number,
): ChequeDraft[] {
  const autos = drafts.filter((d) => !d.manual);
  if (autos.length === 0) return drafts;

  const manualSum = drafts.reduce((t, d) => (d.manual ? t + (d.amount ?? 0) : t), 0);
  const remaining = Math.max(0, portion - manualSum);
  const each = Math.floor(remaining / autos.length / 10_000) * 10_000;
  const first = remaining - each * (autos.length - 1);

  const base = Math.min(term, singleMax);
  const manualMoneyDays = drafts.reduce(
    (t, d) => (d.manual ? t + (d.amount ?? 0) * d.day : t),
    0,
  );
  // روزی که اگر همهٔ چک‌های خودکار رویش باشند، رأس از تاریخ تسویه رد نشود.
  const room =
    remaining > 0 ? Math.floor((portion * term - manualMoneyDays) / remaining) : base;
  const day = Math.max(0, Math.min(base, room));

  let index = 0;
  return drafts.map((d) => {
    if (d.manual) return d;
    const amount = index === 0 ? first : each;
    index += 1;
    return { ...d, amount, day };
  });
}

/** چک‌های پیش‌ساخته: n چک با مبلغ برابر، با فاصلهٔ متقارن دور تاریخ تسویه. */
export function presetCheques(
  count: number,
  portion: number,
  term: number,
  singleMax: number,
): ChequeDraft[] {
  /*
   | همهٔ چک‌ها روی **همان تاریخ تسویه** و با مبلغ برابر: پیش‌فرض ذهنی مشتری این
   | است که همه تا همان تاریخ تسویه می‌شود. اگر بعداً یکی را زودتر بزند، جای
   | دیرتر شدنِ چک آخر باز می‌شود و زیر همان چک نشان داده می‌شود.
   | باقیِ گرد کردن (به هزار تومان) روی چک اول می‌نشیند.
   */
  const day = Math.min(term, singleMax);
  const n = Math.max(1, count);
  const each = Math.floor(portion / n / 10_000) * 10_000;

  return Array.from({ length: n }, (_, i) =>
    newDraft(n === 1 ? portion : i === 0 ? portion - each * (n - 1) : each, day),
  );
}

/** تعداد را عوض می‌کند و داده‌ی چک‌های موجود (صیادی، بانک، دستی‌ها) را نگه می‌دارد. */
export function resizeCheques(
  drafts: ChequeDraft[],
  count: number,
  portion: number,
  term: number,
  singleMax: number,
): ChequeDraft[] {
  const n = Math.max(1, count);
  const kept = drafts.slice(0, n);
  const day = Math.min(term, singleMax);
  while (kept.length < n) kept.push(newDraft(0, day));

  return rebalance(kept, portion, term, singleMax);
}

function dayToJalali(day: number): string {
  const [y, m, d] = addDaysIso(tehranToday(), day).split("-").map(Number);
  return formatJalaliIso(gregorianToJalali(y, m, d));
}

export function draftDueDate(day: number): string {
  return addDaysIso(tehranToday(), day);
}

/**
 * ثبت چک‌ها در صفحهٔ پرداخت.
 *
 *   • بالا: مبلغ چکی، نوار «چقدر پوشش داده شده» و خط زمانی رأس.
 *   • میان‌برها: یک چک، دو چک، سه چک.
 *   • هر چک یک کارت شبیه برگهٔ چک: مبلغ، تاریخ، صیادی، بانک، عکس.
 *   • بعد از هر چک، پیشنهاد چک بعدی: «X تومان، تا تاریخ Y» با یک دکمه.
 *
 * قاعده‌ها همان سرور است (`SubmitCheques`)؛ سرور دوباره می‌سنجد.
 */
export function ChequeBuilder({
  portion,
  termDays,
  singleMaxDays,
  maxCount,
  minAmount,
  drafts,
  onChange,
  serverError,
}: {
  portion: number;
  termDays: number;
  singleMaxDays: number;
  maxCount: number;
  minAmount: number;
  drafts: ChequeDraft[];
  onChange: (drafts: ChequeDraft[]) => void;
  serverError?: (field: string) => string | undefined;
}) {
  const filled = drafts.filter((d) => (d.amount ?? 0) > 0);
  const scheduled = filled.map((d) => ({ amount: d.amount ?? 0, day: d.day }));
  const sum = scheduled.reduce((t, c) => t + c.amount, 0);
  const weighted = scheduled.length > 0 ? weightedDay(scheduled) : null;
  const window = nextWindow(portion, termDays, scheduled, singleMaxDays);
  const late = sum === portion && weighted !== null && weighted > termDays + 1e-9;
  const over = sum > portion;
  const canAdd = maxCount === 0 || drafts.length < maxCount;

  // مبلغ یا تاریخ تسویه عوض شد: چک‌های خودکار دوباره چیده می‌شوند.
  const previous = useRef(`${portion}|${termDays}`);
  useEffect(() => {
    const signature = `${portion}|${termDays}`;
    if (previous.current === signature) return;
    previous.current = signature;
    onChange(rebalance(drafts, portion, termDays, singleMaxDays));
  }, [portion, termDays, singleMaxDays, drafts, onChange]);

  const autoDay = Math.min(termDays, singleMaxDays);

  /*
   | دیرترین روزِ یک چک، با ثابت ماندن بقیه: «پول × روز» همه از «مبلغ × روز
   | قرار» بیشتر نشود و از سقف تک‌چک هم رد نشود. فقط وقتی جمع مبلغ‌ها کامل
   | است معنا دارد.
   */
  const latestFor = (index: number): number | null => {
    const target = drafts[index];
    const amount = target?.amount ?? 0;
    if (amount <= 0 || sum !== portion) return null;

    const others = drafts.reduce(
      (total, d, i) => (i === index ? total : total + (d.amount ?? 0) * d.day),
      0,
    );
    return Math.min(singleMaxDays, Math.floor((portion * termDays - others) / amount));
  };

  const apply = (next: ChequeDraft[]) =>
    onChange(rebalance(next, portion, termDays, singleMaxDays));

  // دست زدن به مبلغ یا تاریخ، چک را «دستی» می‌کند و بقیه خودشان را تنظیم می‌کنند.
  const update = (key: string, patch: Partial<ChequeDraft>) => {
    const touchesPlan = "amount" in patch || "day" in patch;
    const next = drafts.map((d) =>
      d.key === key ? { ...d, ...patch, manual: d.manual || touchesPlan } : d,
    );
    if (touchesPlan) apply(next);
    else onChange(next);
  };

  const setManual = (key: string, manual: boolean) =>
    apply(drafts.map((d) => (d.key === key ? { ...d, manual } : d)));

  const remove = (key: string) => apply(drafts.filter((d) => d.key !== key));

  const reset = () => apply(drafts.map((d) => ({ ...d, manual: false })));
  const hasManual = drafts.some((d) => d.manual);

  const addRemaining = () => {
    if (window === null || !canAdd) return;
    // چک تازه روی تاریخ تسویه می‌نشیند؛ اگر جا برای دیرتر هست، زیرش گفته می‌شود.
    apply([
      ...drafts,
      newDraft(window.remaining, Math.max(0, Math.min(termDays, window.latestDay))),
    ]);
  };

  // تعداد چک‌ها: بی‌سقف، مگر تنظیمات سقف گذاشته باشد. ۲۴ فقط حد دکمه است.
  const countLimit = maxCount > 0 ? maxCount : 24;
  const setCount = (n: number) =>
    onChange(
      resizeCheques(
        drafts,
        Math.max(1, Math.min(countLimit, n)),
        portion,
        termDays,
        singleMaxDays,
      ),
    );

  return (
    <div className="space-y-4">
      {/* سرصفحه */}
      <div className="cheque-panel ring-brand-line/60 rounded-3xl p-4 ring-1 sm:p-5">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <p className="text-brand-deep text-xs font-semibold">چک‌های شما</p>
            <h2 className="mt-0.5 text-lg font-black">
              جمع چک‌ها <Money rial={portion} />
            </h2>
            <p className="text-ink-muted mt-1 text-xs leading-6">
              هر تعداد چک بدهید؛ رأس آن‌ها (میانگین تاریخ به نسبت مبلغ) باید تا{" "}
              <b className="text-ink">{dueLabel(termDays, true)}</b> باشد. چک زودتر، جا
              برای چک دیرتر باز می‌کند.
            </p>
          </div>

          <div className="text-end">
            <p className="text-ink-muted text-[11px]">ثبت‌شده</p>
            <RollingNumber
              value={Math.round(sum / 10)}
              suffix="تومان"
              className={cn(
                "text-2xl font-black",
                over ? "text-rose-600" : "text-brand-deep",
              )}
            />
          </div>
        </div>

        <div className="bg-surface/70 mt-3 h-2.5 overflow-hidden rounded-full">
          <div
            className={cn(
              "h-full rounded-full transition-[width] duration-700 ease-out",
              over ? "bg-rose-500" : sum === portion ? "bg-emerald-500" : "bg-brand",
            )}
            style={{ width: `${Math.min(100, (sum / Math.max(1, portion)) * 100)}%` }}
          />
        </div>

        <ChequeTimeline
          className="mt-4"
          cheques={scheduled.map((c, i) => ({ ...c, label: toPersianDigits(i + 1) }))}
          termDays={termDays}
          maxDays={Math.max(singleMaxDays, termDays)}
          weighted={weighted}
          window={
            window && window.latestDay >= 0 ? { from: 0, to: window.latestDay } : null
          }
        />

        <div className="mt-3 flex flex-wrap items-center gap-3">
          <span className="text-ink-muted text-xs">
            تعداد چک‌ها (مبلغ مساوی، همه تا تاریخ تسویه):
          </span>
          <div className="bg-surface/85 ring-line flex items-center gap-1 rounded-full p-1 ring-1">
            <button
              type="button"
              aria-label="یک چک کمتر"
              disabled={drafts.length <= 1}
              onClick={() => setCount(drafts.length - 1)}
              className="hover:bg-brand-tint grid size-8 place-items-center rounded-full text-lg leading-none transition active:scale-90 disabled:opacity-35"
            >
              −
            </button>
            <span
              key={drafts.length}
              className="cheque-pop w-14 text-center text-sm font-black"
            >
              {toPersianDigits(drafts.length)} چک
            </span>
            <button
              type="button"
              aria-label="یک چک بیشتر"
              disabled={drafts.length >= countLimit}
              onClick={() => setCount(drafts.length + 1)}
              className="hover:bg-brand-tint grid size-8 place-items-center rounded-full text-lg leading-none transition active:scale-90 disabled:opacity-35"
            >
              +
            </button>
          </div>
          {hasManual && (
            <button
              type="button"
              onClick={reset}
              className="text-brand-deep hover:bg-brand-tint rounded-full px-3 py-1 text-xs font-semibold transition active:scale-95"
            >
              ↺ چیدن دوباره (همه خودکار)
            </button>
          )}
          {maxCount > 0 && (
            <span className="text-ink-muted text-[11px]">
              حداکثر {toPersianDigits(maxCount)} چک
            </span>
          )}
        </div>
      </div>

      {/* کارت چک‌ها */}
      <ol className="space-y-3">
        {drafts.map((draft, index) => (
          <ChequeCard
            key={draft.key}
            index={index}
            draft={draft}
            singleMaxDays={singleMaxDays}
            minAmount={minAmount}
            canRemove={drafts.length > 1}
            onChange={(patch) => update(draft.key, patch)}
            onRemove={() => remove(draft.key)}
            serverError={(field) => serverError?.(`cheques.${index}.${field}`)}
            latestDay={index === drafts.length - 1 ? latestFor(index) : null}
            pulledEarlier={!draft.manual && draft.day < autoDay}
            onToggleManual={() => setManual(draft.key, !draft.manual)}
          />
        ))}
      </ol>

      {/* وضعیت و چک بعدی */}
      {over ? (
        <Hint tone="error">
          جمع چک‌ها <Money rial={sum - portion} /> بیشتر از مبلغ چکی است.
        </Hint>
      ) : late ? (
        <Hint tone="error">
          رأس چک‌ها {toPersianDigits(Math.round((weighted ?? 0) * 10) / 10)} روز شده؛
          حداکثر {toPersianDigits(termDays)} روز است. تاریخ یکی را جلوتر بیاورید یا مبلغ
          چک زودتر را بیشتر کنید.
        </Hint>
      ) : window !== null ? (
        <div className="cheque-pop flex flex-wrap items-center gap-3 rounded-3xl border border-dashed border-emerald-500/50 bg-emerald-500/8 p-4">
          <div className="min-w-0 flex-1 text-sm">
            <p className="font-bold">چک بعدی</p>
            {window.latestDay < 0 ? (
              <p className="text-xs text-rose-600">
                با این تاریخ‌ها جا برای باقی‌مانده نمی‌ماند؛ تاریخ چک‌ها را جلوتر بیاورید.
              </p>
            ) : (
              <p className="text-ink-muted text-xs leading-6">
                <b className="text-ink">
                  <Money rial={window.remaining} />
                </b>{" "}
                مانده؛ اگر در یک چک بدهید، تا{" "}
                <b className="text-emerald-700">{dueLabel(window.latestDay, true)}</b> (
                {durationLabel(window.latestDay)}).
              </p>
            )}
          </div>
          {window.latestDay >= 0 && canAdd && (
            <button
              type="button"
              onClick={addRemaining}
              className="btn-brand rounded-2xl px-4 py-2 text-sm font-bold active:scale-[0.98]"
            >
              + افزودن همین چک
            </button>
          )}
        </div>
      ) : (
        <Hint tone="ok">جمع چک‌ها کامل است و رأس در محدوده است.</Hint>
      )}
    </div>
  );
}

function Hint({ tone, children }: { tone: "ok" | "error"; children: React.ReactNode }) {
  return (
    <p
      className={cn(
        "cheque-pop rounded-2xl px-4 py-3 text-sm",
        tone === "ok"
          ? "bg-emerald-500/10 text-emerald-800"
          : "bg-rose-500/10 text-rose-700",
      )}
    >
      {tone === "ok" ? "✓ " : ""}
      {children}
    </p>
  );
}

/** زیر تاریخ چک آخر: تا کجا می‌شود دیرترش کرد. */
function LatestHint({
  day,
  latest,
  onPick,
}: {
  day: number;
  latest: number;
  onPick: () => void;
}) {
  if (latest > day) {
    return (
      <p
        key={latest}
        className="cheque-pop flex flex-wrap items-center gap-x-2 gap-y-1 rounded-xl bg-emerald-500/10 px-3 py-2 text-xs text-emerald-800"
      >
        <span>
          چون چک‌های قبلی زودترند، این چک تا <b>{dueLabel(latest, true)}</b> (
          {durationLabel(latest)}) هم می‌شود.
        </span>
        <button
          type="button"
          onClick={onPick}
          className="rounded-full bg-emerald-600 px-2.5 py-0.5 font-semibold text-white active:scale-95"
        >
          همین تاریخ
        </button>
      </p>
    );
  }

  if (latest < day) {
    return (
      <p
        key={latest}
        className="cheque-pop flex flex-wrap items-center gap-x-2 gap-y-1 rounded-xl bg-rose-500/10 px-3 py-2 text-xs text-rose-700"
      >
        <span>
          با تاریخ چک‌های قبلی، این چک حداکثر تا{" "}
          <b>{latest < 0 ? "امروز" : dueLabel(latest, true)}</b> می‌شود.
        </span>
        {latest >= 0 && (
          <button
            type="button"
            onClick={onPick}
            className="rounded-full bg-rose-600 px-2.5 py-0.5 font-semibold text-white active:scale-95"
          >
            اصلاح تاریخ
          </button>
        )}
      </p>
    );
  }

  return <p className="text-ink-muted px-1 text-[11px]">دیرترین تاریخ مجاز همین است.</p>;
}

function ChequeCard({
  index,
  draft,
  singleMaxDays,
  minAmount,
  canRemove,
  onChange,
  onRemove,
  serverError,
  latestDay,
  pulledEarlier,
  onToggleManual,
}: {
  index: number;
  draft: ChequeDraft;
  singleMaxDays: number;
  minAmount: number;
  canRemove: boolean;
  onChange: (patch: Partial<ChequeDraft>) => void;
  onRemove: () => void;
  serverError: (field: string) => string | undefined;
  /** دیرترین روز مجاز این چک با تاریخ بقیه؛ null یعنی نشان نده. */
  latestDay: number | null;
  /** چک خودکار جلوتر از تاریخ تسویه کشیده شده تا رأس درست بماند. */
  pulledEarlier: boolean;
  onToggleManual: () => void;
}) {
  const preview = useFileUrl(draft.image);
  const sayadDigits = draft.sayad.length;
  const tooLate = draft.day > singleMaxDays;
  const tooSmall = minAmount > 0 && draft.amount !== null && draft.amount < minAmount;

  return (
    <li
      className="cheque-pop bg-surface shadow-soft ring-line relative overflow-hidden rounded-3xl p-4 ring-1 sm:p-5"
      style={{ animationDelay: `${index * 70}ms` }}
    >
      {/* نوار کناری و ته‌نقش برگهٔ چک */}
      <span aria-hidden className="bg-brand absolute inset-y-0 right-0 w-1.5" />
      <span
        aria-hidden
        className="pointer-events-none absolute inset-0 opacity-[0.05]"
        style={{
          backgroundImage:
            "repeating-linear-gradient(135deg, var(--brand) 0 1px, transparent 1px 9px)",
        }}
      />

      <div className="relative flex items-center gap-2">
        <span className="bg-brand grid size-8 place-items-center rounded-xl text-sm font-black text-white">
          {toPersianDigits(index + 1)}
        </span>
        <span className="font-bold">چک {toPersianDigits(index + 1)}</span>
        <span className="text-ink-muted text-xs">
          ، {draft.day === 0 ? "امروز" : `${durationLabel(draft.day)} دیگر`}
        </span>
        <button
          type="button"
          onClick={onToggleManual}
          title={
            draft.manual
              ? "برای اینکه سیستم دوباره مبلغ و تاریخ این چک را تنظیم کند، بزنید."
              : "مبلغ و تاریخ این چک را سیستم تنظیم می‌کند؛ با تغییرش دستی می‌شود."
          }
          className={cn(
            "rounded-full px-2.5 py-0.5 text-[11px] font-semibold transition active:scale-95",
            draft.manual
              ? "bg-amber-500/15 text-amber-800 hover:bg-amber-500/25"
              : "bg-brand-tint text-brand-deep hover:bg-brand-tint/70",
          )}
        >
          {draft.manual ? "📌 دستی" : "✦ خودکار"}
        </button>
        {canRemove && (
          <button
            type="button"
            onClick={onRemove}
            className="text-ink-muted ms-auto rounded-full px-2 py-1 text-xs hover:bg-rose-500/10 hover:text-rose-600"
          >
            حذف
          </button>
        )}
      </div>

      <div className="relative mt-4 grid gap-3 sm:grid-cols-2">
        <Field
          label="مبلغ"
          required
          error={
            serverError("amount_rial") ??
            (tooSmall ? "از حداقل مبلغ هر چک کمتر است." : undefined)
          }
        >
          {(props) => (
            <MoneyInput
              {...props}
              valueRial={draft.amount}
              onChangeRial={(amount) => onChange({ amount })}
            />
          )}
        </Field>

        <Field
          label="تاریخ سررسید"
          required
          error={
            serverError("due_date") ??
            (tooLate ? `حداکثر ${toPersianDigits(singleMaxDays)} روز بعد.` : undefined)
          }
        >
          {(props) => (
            <div className="space-y-1.5">
              <JalaliDatePicker
                {...props}
                value={dayToJalali(draft.day)}
                onChange={(value) => {
                  const gregorian = jalaliIsoToGregorianIso(value);
                  if (gregorian !== null)
                    onChange({ day: daysBetween(tehranToday(), gregorian) });
                }}
              />
              {pulledEarlier && (
                <p className="cheque-pop rounded-xl bg-sky-500/10 px-3 py-2 text-xs text-sky-800">
                  تاریخ این چک خودکار جلو آمد تا رأس از تاریخ تسویه رد نشود.
                </p>
              )}
              {latestDay !== null && (
                <LatestHint
                  day={draft.day}
                  latest={latestDay}
                  onPick={() => onChange({ day: Math.max(0, latestDay) })}
                />
              )}
            </div>
          )}
        </Field>

        <Field label="شناسهٔ صیادی (۱۶ رقم)" required error={serverError("sayad_id")}>
          {(props) => (
            <div className="relative">
              <input
                {...props}
                dir="ltr"
                inputMode="numeric"
                maxLength={16}
                className={cn(inputClass, "pl-14 tracking-[0.2em]")}
                placeholder="۰۰۰۰۰۰۰۰۰۰۰۰۰۰۰۰"
                value={toPersianDigits(draft.sayad)}
                onChange={(event) =>
                  onChange({
                    sayad: toEnglishDigits(event.target.value)
                      .replace(/\D/g, "")
                      .slice(0, 16),
                  })
                }
              />
              <span
                className={cn(
                  "absolute inset-y-0 left-3 my-auto h-fit text-[11px] font-bold",
                  sayadDigits === 16 ? "text-emerald-600" : "text-ink-muted",
                )}
              >
                {toPersianDigits(sayadDigits)}/۱۶
              </span>
            </div>
          )}
        </Field>

        <Field label="بانک" required error={serverError("bank")}>
          {(props) => (
            <select
              {...props}
              className={inputClass}
              value={draft.bank}
              onChange={(event) => onChange({ bank: event.target.value })}
            >
              <option value="">انتخاب بانک</option>
              {IRAN_BANKS.map((bank) => (
                <option key={bank} value={bank}>
                  {bank}
                </option>
              ))}
            </select>
          )}
        </Field>

        <Field label="شمارهٔ سریال چک" hint="اختیاری" error={serverError("number")}>
          {(props) => (
            <input
              {...props}
              dir="ltr"
              className={inputClass}
              maxLength={32}
              value={draft.number}
              onChange={(event) =>
                onChange({ number: toEnglishDigits(event.target.value) })
              }
            />
          )}
        </Field>

        <Field
          label="عکس چک"
          required
          hint="از روی چک، طوری که مبلغ، تاریخ و شناسهٔ صیاد خوانا باشد."
          error={serverError("image")}
        >
          {(props) => (
            <label
              className={cn(
                inputClass,
                "flex cursor-pointer items-center gap-3 overflow-hidden",
              )}
            >
              {preview ? (
                // eslint-disable-next-line @next/next/no-img-element
                <img src={preview} alt="" className="size-8 rounded-md object-cover" />
              ) : (
                <span className="bg-brand-tint text-brand-deep grid size-8 place-items-center rounded-md text-lg">
                  +
                </span>
              )}
              <span className="text-ink-muted truncate text-xs">
                {draft.image ? draft.image.name : "انتخاب عکس"}
              </span>
              <input
                id={props.id}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                className="sr-only"
                onChange={(event) => onChange({ image: event.target.files?.[0] ?? null })}
              />
            </label>
          )}
        </Field>
      </div>
    </li>
  );
}
