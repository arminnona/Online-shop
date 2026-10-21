"use client";

import { useId, useMemo, useState } from "react";

import { RollingNumber } from "@/components/shop/cheque/rolling-number";
import { cn } from "@/lib/cn";
import { formatToman, toPersianDigits } from "@/lib/format";

type Facet = { min: number; max: number; buckets: number[] };

/**
 * بازهٔ قیمت با **هیستوگرام**: ستون‌ها پخش واقعی قیمت کالاها را نشان می‌دهند
 * و دو دستگیره زیرشان بازه را می‌گیرند. ستون‌های داخل بازه رنگ تم می‌گیرند و
 * بیرونی‌ها کم‌رنگ می‌شوند، پس پیش از رها کردن دستگیره معلوم است چه مقدار از
 * کالاها می‌مانند.
 *
 *   • **راست‌به‌چپ**: ارزان سمت راست، گران سمت چپ (هم‌جهت با متن).
 *   • کشیدن فقط روی صفحه اثر دارد؛ **رها کردن** فیلتر را می‌فرستد، نه هر
 *     پیکسل حرکت (یک درخواست به‌جای صد).
 *   • دستگیره‌ها کنترل بومی‌اند، پس لمس روی همهٔ گوشی‌ها و کیبورد هم کار می‌کند.
 *   • دستگیره‌ای که به لبه برسد یعنی «بی‌مرز»: فیلتر آن طرف برداشته می‌شود.
 *
 * هیستوگرام را سرور **بدون فیلتر قیمت** ساخته است، پس با جابه‌جا کردن بازه
 * خودش عوض نمی‌شود.
 */
export function PriceRange({
  facet,
  min,
  max,
  onChange,
}: {
  facet: Facet;
  min?: number;
  max?: number;
  onChange: (min: number | undefined, max: number | undefined) => void;
}) {
  const [draft, setDraft] = useState<[number, number] | null>(null);

  // مقدار کشیده‌شده تا وقتی آدرس (و پس از آن min/max) به‌روز نشده می‌ماند. اگر همان
  // لحظهٔ رها کردن پاک می‌شد، دستگیره یک لحظه به مقدار قبلی آدرس برمی‌گشت و بعد
  // دوباره به جای تازه می‌پرید. با رسیدن مقدار تازه (یا عوض شدن پخش قیمت)، پاک می‌شود.
  const source = `${min}|${max}|${facet.min}|${facet.max}`;
  const [seen, setSeen] = useState(source);
  if (source !== seen) {
    setSeen(source);
    setDraft(null);
  }

  const span = Math.max(1, facet.max - facet.min);
  const step = niceStep(span / 200);
  const clamp = (value: number) => Math.min(facet.max, Math.max(facet.min, value));

  const [lo, hi] = draft ?? [clamp(min ?? facet.min), clamp(max ?? facet.max)];
  const pct = (value: number) => ((value - facet.min) / span) * 100;

  const { area, ridge } = useMemo(() => curve(facet.buckets), [facet.buckets]);
  const uid = useId().replace(/[^a-zA-Z0-9_-]/g, "");
  const width = span / facet.buckets.length;
  const inRange = (index: number) => {
    const from = facet.min + index * width;
    return from + width >= lo && from <= hi;
  };
  const total = facet.buckets.reduce((sum, count) => sum + count, 0);
  const shown = facet.buckets.reduce(
    (sum, count, index) => sum + (inRange(index) ? count : 0),
    0,
  );
  const narrowed = lo > facet.min || hi < facet.max;

  const commit = () => {
    if (draft === null) return;
    const [nextLo, nextHi] = draft;
    onChange(
      nextLo <= facet.min ? undefined : nextLo,
      nextHi >= facet.max ? undefined : nextHi,
    );
  };

  /** حرکت یک دستگیره؛ از دیگری رد نمی‌شود. */
  const slide = (thumb: 0 | 1, raw: number) => {
    const value = clamp(raw);
    setDraft(thumb === 0 ? [Math.min(value, hi), hi] : [lo, Math.max(value, lo)]);
  };

  if (facet.max <= facet.min) {
    return (
      <p className="text-ink-muted text-xs">
        همهٔ کالاها <b className="text-ink">{formatToman(facet.min)}</b>
      </p>
    );
  }

  return (
    <div className="space-y-3">
      {/*
        منحنی پخش قیمت: ستون‌های هیستوگرام نرم شده‌اند (گاوسی) تا به‌جای میله‌های
        تیز یک «کوه» پیوسته دیده شود. لایهٔ کم‌رنگ کل پخش است و لایهٔ رنگی همان
        تکهٔ داخل بازهٔ انتخابی (برش با clipPath).
      */}
      <div aria-hidden className="px-3">
        <svg
          viewBox="0 0 100 100"
          preserveAspectRatio="none"
          className="curve-rise block h-16 w-full overflow-visible"
        >
          <defs>
            <linearGradient id={`${uid}-fill`} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="var(--brand)" stopOpacity="0.85" />
              <stop offset="100%" stopColor="var(--brand)" stopOpacity="0.25" />
            </linearGradient>
            <clipPath id={`${uid}-clip`}>
              {/* راست‌به‌چپ: ارزان سمت راست، پس x از ۱۰۰ کم می‌شود. */}
              <rect
                x={100 - pct(hi)}
                y={0}
                width={Math.max(0, pct(hi) - pct(lo))}
                height={100}
              />
            </clipPath>
          </defs>

          <path d={area} fill="var(--brand)" fillOpacity={0.12} />
          <path d={area} fill={`url(#${uid}-fill)`} clipPath={`url(#${uid}-clip)`} />
          <path
            d={ridge}
            fill="none"
            stroke="var(--brand)"
            strokeOpacity={0.55}
            strokeWidth={1.5}
            vectorEffect="non-scaling-stroke"
          />
        </svg>
      </div>

      {/*
        نوار و دو دستگیره. دستگیره‌ها **کنترل بومی** `input[type=range]` هستند که
        روی هم افتاده‌اند (فقط دستگیره‌شان لمس می‌گیرد، نه نوارشان): روی Safari
        آیفون، دستگیرهٔ دست‌ساز با رویدادهای pointer داخل برگهٔ پایین (که اسکرول
        صفحه را قفل می‌کند) لمس را از دست می‌داد. ظاهر از `.range-dual` می‌آید.

        دستگیره‌ها مرکزشان ۱۲ پیکسل از دو لبه فاصله دارد، پس نوار رنگی و منحنی
        بالا هم همان‌قدر تو رفته‌اند تا روی هم بنشینند.
      */}
      <div className="relative h-7 select-none">
        <span className="bg-line absolute inset-x-3 top-1/2 h-1 -translate-y-1/2 rounded-full" />
        <span
          className="bg-brand absolute top-1/2 h-1 -translate-y-1/2 rounded-full"
          style={{
            insetInlineStart: `calc(12px + (100% - 24px) * ${pct(lo) / 100})`,
            width: `calc((100% - 24px) * ${(pct(hi) - pct(lo)) / 100})`,
          }}
        />

        {([lo, hi] as const).map((value, thumb) => (
          <input
            key={thumb}
            type="range"
            dir="rtl"
            min={facet.min}
            max={facet.max}
            step={step}
            value={value}
            aria-label={thumb === 0 ? "کمترین قیمت" : "بیشترین قیمت"}
            aria-valuetext={formatToman(value)}
            onChange={(event) => slide(thumb as 0 | 1, Number(event.target.value))}
            onPointerUp={commit}
            onTouchEnd={commit}
            onKeyUp={commit}
            onBlur={commit}
            // دستگیرهٔ پایین وقتی به سقف رسیده باید رو باشد، وگرنه زیر دیگری گیر می‌کند.
            className={cn(
              "range-dual",
              thumb === 0 && lo > facet.min + span / 2 && "z-10",
            )}
          />
        ))}
      </div>

      <div className="flex items-stretch gap-2">
        <Readout label="از" rial={lo} active={lo > facet.min} still={draft !== null} />
        <Readout label="تا" rial={hi} active={hi < facet.max} still={draft !== null} />
      </div>

      <p className="text-ink-muted text-[11px]" aria-live="polite">
        {narrowed ? (
          <>
            حدود <b className="text-brand-fg">{toPersianDigits(shown)}</b> از{" "}
            {toPersianDigits(total)} کالا در این بازه
          </>
        ) : (
          <>پخش قیمت {toPersianDigits(total)} کالا</>
        )}
      </p>
    </div>
  );
}

function Readout({
  label,
  rial,
  active,
  still,
}: {
  label: string;
  rial: number;
  active: boolean;
  still: boolean;
}) {
  return (
    <div
      className={cn(
        "flex-1 rounded-2xl px-3 py-2 ring-1 transition-colors duration-300",
        active ? "bg-brand-tint ring-brand/30" : "bg-page-tint/60 ring-line/60",
      )}
    >
      <span className="text-ink-muted block text-[10px]">{label}</span>
      <RollingNumber
        value={Math.round(rial / 10)}
        suffix="تومان"
        still={still}
        className={cn("text-sm font-bold", active ? "text-brand-fg" : "text-ink")}
      />
    </div>
  );
}

/** گام گرد: ۱، ۲ یا ۵ ضرب در توانی از ده (به ریال)، دست‌کم ۱۰ هزار ریال. */
function niceStep(raw: number): number {
  const base = Math.max(10_000, raw);
  const power = 10 ** Math.floor(Math.log10(base));
  const unit = base / power;

  return (unit <= 1 ? 1 : unit <= 2 ? 2 : unit <= 5 ? 5 : 10) * power;
}

/**
 * منحنی نرم از ستون‌ها: هموارسازی گاوسی، بعد خم Catmull-Rom به Bézier.
 * خروجی در مختصات ۰ تا ۱۰۰؛ ستون اول (ارزان‌ترین) سمت راست.
 */
function curve(buckets: number[]): { area: string; ridge: string } {
  const n = buckets.length;
  const sigma = Math.max(1.8, n / 12);
  const smooth = buckets.map((_, j) =>
    buckets.reduce(
      (sum, count, i) => sum + count * Math.exp(-((i - j) ** 2) / (2 * sigma * sigma)),
      0,
    ),
  );
  const top = Math.max(1e-9, ...smooth);

  const points = smooth.map((value, j) => ({
    x: 100 - ((j + 0.5) / n) * 100,
    y: 100 - (value / top) * 90,
  }));
  // دو سر منحنی روی کف می‌نشینند تا سطح بسته شود.
  const all = [{ x: 100, y: 100 }, ...points, { x: 0, y: 100 }];

  let ridge = `M${all[0].x.toFixed(2)},${all[0].y.toFixed(2)}`;
  for (let i = 0; i < all.length - 1; i++) {
    const p0 = all[Math.max(0, i - 1)];
    const p1 = all[i];
    const p2 = all[i + 1];
    const p3 = all[Math.min(all.length - 1, i + 2)];
    const c1 = { x: p1.x + (p2.x - p0.x) / 6, y: p1.y + (p2.y - p0.y) / 6 };
    const c2 = { x: p2.x - (p3.x - p1.x) / 6, y: p2.y - (p3.y - p1.y) / 6 };
    ridge += ` C${c1.x.toFixed(2)},${Math.min(100, c1.y).toFixed(2)} ${c2.x.toFixed(2)},${Math.min(100, c2.y).toFixed(2)} ${p2.x.toFixed(2)},${p2.y.toFixed(2)}`;
  }

  return { area: `${ridge} Z`, ridge };
}
