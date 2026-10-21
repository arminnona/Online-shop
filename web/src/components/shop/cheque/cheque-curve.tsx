"use client";

import {
  useCallback,
  useId,
  useMemo,
  useRef,
  useState,
  type KeyboardEvent,
  type PointerEvent,
} from "react";

import { cn } from "@/lib/cn";
import { dueLabel, durationLabel } from "@/lib/cheque-math";
import { formatToman, toPersianDigits } from "@/lib/format";

export interface CurveMarker {
  day: number;
  label: string;
  tone?: "brand" | "ok" | "muted";
}

/**
 * نمودار خطیِ «مدت چک ← قیمت»، با دایره‌ای که با انگشت یا موس کشیده می‌شود.
 *
 *   • محور روزها **راست‌به‌چپ** است، هم‌جهت با متن: «نقد» سمت راست.
 *   • خط از کف کشیده می‌شود، زیرش رنگ‌مایهٔ برند پر می‌شود و دایره با یک
 *     «چشمک» ظاهر می‌شود و دو موج محو می‌زند تا معلوم باشد کشیدنی است.
 *   • دایره روی گام‌ها (`step`) قفل می‌شود؛ روی اندروید یک لرزش کوتاه.
 *   • کف و سقف قیمت دو خط‌چین افقی‌اند.
 *   • بعد از `limitDay` (سقف سبد) قفل و هاشور است.
 *   • `window` بازهٔ مجاز را سبز می‌کند (صفحهٔ چک‌ها: پنجرهٔ چک بعدی).
 *   • با کیبورد هم کار می‌کند (کلیدهای جهت، Home و End).
 *
 * اندازه با ResizeObserver خوانده می‌شود و مختصات به پیکسل واقعی است، نه
 * viewBox کشیده: متن‌ها کج و کشیده نمی‌شوند.
 */
export function ChequeCurve({
  maxDays,
  limitDay,
  value,
  onChange,
  priceAt,
  step = 1,
  markers = [],
  window,
  height = 230,
  showBubble = true,
  showRange = true,
  className,
  ariaLabel = "مدت چک",
}: {
  maxDays: number;
  limitDay?: number;
  value: number;
  onChange?: (day: number) => void;
  priceAt: (day: number) => number;
  step?: number;
  markers?: CurveMarker[];
  window?: { from: number; to: number } | null;
  height?: number;
  showBubble?: boolean;
  /** کف و سقف قیمت زیر نمودار */
  showRange?: boolean;
  className?: string;
  ariaLabel?: string;
}) {
  const id = useId().replace(/:/g, "");
  const [width, setWidth] = useState(0);
  const [dragging, setDragging] = useState(false);
  const observer = useRef<ResizeObserver | null>(null);
  const lastDay = useRef(value);

  // عرض از **div بیرونی** خوانده می‌شود، نه از خود svg: روی Safari آیفون،
  // ResizeObserver برای ریشهٔ svg عرضی بسیار کوچک می‌داد و نمودار به
  // یک ستون باریک فشرده می‌شد. div یک عنصر HTML معمولی است و clientWidth
  // آن همه‌جا درست است.
  const ref = useCallback((element: HTMLDivElement | null) => {
    observer.current?.disconnect();
    if (element === null) return;
    const measure = () => setWidth(element.clientWidth);
    measure();
    observer.current = new ResizeObserver(measure);
    observer.current.observe(element);
  }, []);

  const limit = Math.max(0, Math.min(maxDays, limitDay ?? maxDays));
  const interactive = onChange !== undefined && limit > 0;

  const pad = { left: 34, right: 30, top: showBubble ? 58 : 18, bottom: 30 };
  const plotW = Math.max(1, width - pad.left - pad.right);
  const plotH = Math.max(1, height - pad.top - pad.bottom);

  const samples = useMemo(() => {
    const count = Math.max(1, maxDays);
    const list: { day: number; price: number }[] = [];
    for (let day = 0; day <= count; day++) list.push({ day, price: priceAt(day) });
    return list;
  }, [maxDays, priceAt]);

  const floor = samples[0]?.price ?? 0;
  const top = samples[Math.min(samples.length - 1, limit)]?.price ?? floor;
  const peak = samples[samples.length - 1]?.price ?? floor;
  const span = Math.max(1, peak - floor);

  // راست‌به‌چپ: روز صفر سمت راست.
  const x = (day: number) => pad.left + plotW - (day / Math.max(1, maxDays)) * plotW;
  const y = (price: number) =>
    pad.top + plotH - ((price - floor) / span) * plotH * 0.86 - plotH * 0.06;

  const line = samples
    .map(
      (s, i) => `${i === 0 ? "M" : "L"}${x(s.day).toFixed(1)},${y(s.price).toFixed(1)}`,
    )
    .join(" ");
  const area = `${line} L${x(maxDays).toFixed(1)},${pad.top + plotH} L${x(0).toFixed(1)},${pad.top + plotH} Z`;

  const snap = (raw: number) => {
    const clamped = Math.max(0, Math.min(limit, raw));
    const stepped = Math.round(clamped / step) * step;
    const candidates = [Math.min(stepped, limit), limit];
    return candidates.reduce((best, c) =>
      Math.abs(c - clamped) < Math.abs(best - clamped) ? c : best,
    );
  };

  const commit = (day: number) => {
    if (!interactive || day === lastDay.current) return;
    lastDay.current = day;
    if (typeof navigator !== "undefined" && "vibrate" in navigator)
      navigator.vibrate?.(6);
    onChange?.(day);
  };

  const dayFromPointer = (event: PointerEvent<SVGSVGElement>) => {
    const rect = event.currentTarget.getBoundingClientRect();
    const fromRight = rect.right - pad.right - event.clientX;
    return snap((fromRight / plotW) * maxDays);
  };

  const onPointerDown = (event: PointerEvent<SVGSVGElement>) => {
    if (!interactive) return;
    event.currentTarget.setPointerCapture(event.pointerId);
    setDragging(true);
    commit(dayFromPointer(event));
  };

  const onPointerMove = (event: PointerEvent<SVGSVGElement>) => {
    if (!dragging) return;
    commit(dayFromPointer(event));
  };

  const onKeyDown = (event: KeyboardEvent<SVGSVGElement>) => {
    if (!interactive) return;
    // راست‌به‌چپ: جهت چپ یعنی روز بیشتر.
    const moves: Record<string, number> = {
      ArrowLeft: step,
      ArrowUp: step,
      ArrowRight: -step,
      ArrowDown: -step,
      PageUp: step * 5,
      PageDown: -step * 5,
    };
    if (event.key in moves) {
      event.preventDefault();
      commit(snap(value + moves[event.key]));
    } else if (event.key === "Home") {
      event.preventDefault();
      commit(0);
    } else if (event.key === "End") {
      event.preventDefault();
      commit(limit);
    }
  };

  // با گام بزرگ‌تر از روز، برچسب‌ها روی گام‌ها می‌نشینند.
  const baseTick = maxDays <= 45 ? 5 : maxDays <= 90 ? 15 : maxDays <= 180 ? 30 : 60;
  const tickEvery =
    step > 1 ? step * Math.max(1, Math.ceil(maxDays / step / 8)) : baseTick;
  const stops: number[] = [];
  if (step > 1) {
    for (let day = step; day < limit; day += step) stops.push(day);
    stops.push(limit);
  }
  const ticks: number[] = [];
  for (let day = 0; day <= maxDays; day += tickEvery) ticks.push(day);
  if (ticks[ticks.length - 1] !== maxDays) ticks.push(maxDays);

  const knobX = x(value);
  const knobY = y(priceAt(value));
  const bubbleW = 132;
  const bubbleX = Math.max(4, Math.min(width - bubbleW - 4, knobX - bubbleW / 2));

  return (
    <div
      ref={ref}
      className={cn("relative w-full select-none", showRange && "mb-5", className)}
      style={{ height }}
    >
      <svg
        width="100%"
        height={height}
        style={{ direction: "ltr" }}
        role={interactive ? "slider" : "img"}
        tabIndex={interactive ? 0 : undefined}
        aria-label={ariaLabel}
        aria-valuemin={interactive ? 0 : undefined}
        aria-valuemax={interactive ? limit : undefined}
        aria-valuenow={interactive ? value : undefined}
        aria-valuetext={`${durationLabel(value)}، ${formatToman(priceAt(value))}`}
        onPointerDown={onPointerDown}
        onPointerMove={onPointerMove}
        onPointerUp={() => setDragging(false)}
        onPointerCancel={() => setDragging(false)}
        onKeyDown={onKeyDown}
        className={cn(
          "focus-visible:ring-brand-ring block touch-pan-y overflow-visible rounded-2xl outline-none focus-visible:ring-2",
          interactive && (dragging ? "cursor-grabbing" : "cursor-grab"),
        )}
      >
        <defs>
          <linearGradient id={`fill-${id}`} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor="var(--brand)" stopOpacity="0.32" />
            <stop offset="100%" stopColor="var(--brand)" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={`stroke-${id}`} x1="1" y1="0" x2="0" y2="0">
            <stop offset="0%" stopColor="var(--brand-soft, var(--brand))" />
            <stop offset="100%" stopColor="var(--brand-deep, var(--brand))" />
          </linearGradient>
          <pattern
            id={`hatch-${id}`}
            width="7"
            height="7"
            patternUnits="userSpaceOnUse"
            patternTransform="rotate(45)"
          >
            <line
              x1="0"
              y1="0"
              x2="0"
              y2="7"
              stroke="var(--ink-muted)"
              strokeOpacity="0.22"
              strokeWidth="2"
            />
          </pattern>
          <clipPath id={`upto-${id}`}>
            <rect
              x={x(value)}
              y={0}
              width={Math.max(0, x(0) - x(value) + 1)}
              height={height}
            />
          </clipPath>
        </defs>

        {width > 0 && (
          <>
            {/* پنجرهٔ مجاز */}
            {window && window.to >= window.from && (
              <rect
                x={x(Math.min(window.to, maxDays))}
                y={pad.top - 8}
                width={Math.max(
                  2,
                  x(Math.max(0, window.from)) - x(Math.min(window.to, maxDays)),
                )}
                height={plotH + 8}
                rx={10}
                className="fill-emerald-500/10 stroke-emerald-500/40 transition-all duration-500"
                strokeDasharray="4 4"
              />
            )}

            {/* کف و سقف */}
            <g className="text-[10px]">
              <line
                x1={pad.left}
                x2={pad.left + plotW}
                y1={y(floor)}
                y2={y(floor)}
                stroke="var(--line)"
                strokeDasharray="3 5"
              />
              <line
                x1={pad.left}
                x2={pad.left + plotW}
                y1={y(top)}
                y2={y(top)}
                stroke="var(--brand)"
                strokeOpacity="0.35"
                strokeDasharray="3 5"
              />
            </g>

            {/* سطح زیر خط و خط */}
            <path d={area} fill={`url(#fill-${id})`} className="cheque-area" />
            <path
              d={line}
              fill="none"
              stroke={`url(#stroke-${id})`}
              strokeWidth={3}
              strokeLinecap="round"
              strokeLinejoin="round"
              pathLength={1}
              className="cheque-draw"
            />
            {/* بخش انتخاب‌شده پررنگ‌تر */}
            <path
              d={line}
              fill="none"
              stroke="var(--brand)"
              strokeWidth={5}
              strokeLinecap="round"
              strokeLinejoin="round"
              clipPath={`url(#upto-${id})`}
              className="cheque-area"
            />

            {/* بیرون از سقف سبد */}
            {limit < maxDays && (
              <g>
                <rect
                  x={x(maxDays)}
                  y={pad.top - 8}
                  width={x(limit) - x(maxDays)}
                  height={plotH + 8}
                  fill={`url(#hatch-${id})`}
                  rx={10}
                />
                <text
                  x={(x(limit) + x(maxDays)) / 2}
                  y={pad.top + 10}
                  textAnchor="middle"
                  className="fill-ink-muted text-[10px]"
                >
                  بیشتر از سقف
                </text>
              </g>
            )}

            {/* محور روزها */}
            <g className="text-[10px]">
              <line
                x1={pad.left}
                x2={pad.left + plotW}
                y1={pad.top + plotH}
                y2={pad.top + plotH}
                stroke="var(--line)"
              />
              {ticks.map((day) => (
                <g key={day}>
                  <line
                    x1={x(day)}
                    x2={x(day)}
                    y1={pad.top + plotH}
                    y2={pad.top + plotH + 4}
                    stroke="var(--line)"
                  />
                  <text
                    x={x(day)}
                    y={pad.top + plotH + 18}
                    textAnchor="middle"
                    className={cn(
                      day === value ? "fill-brand font-bold" : "fill-ink-muted",
                    )}
                  >
                    {day === 0
                      ? "نقد"
                      : day === maxDays
                        ? `${toPersianDigits(day)} روز`
                        : toPersianDigits(day)}
                  </text>
                </g>
              ))}
            </g>

            {/* ایستگاه‌های گام: دایره فقط روی این‌ها می‌نشیند */}
            {stops.map((day) => (
              <circle
                key={`stop-${day}`}
                cx={x(day)}
                cy={pad.top + plotH}
                r={day === value ? 5 : 3.5}
                className={cn(
                  "transition-all duration-300",
                  day <= value ? "fill-brand" : "fill-surface stroke-brand/50",
                )}
                strokeWidth={1.5}
              />
            ))}

            {/* نشانه‌ها (چک‌های ثبت‌شده) */}
            {markers.map((marker, index) => (
              <g key={`${marker.day}-${index}`} className="cheque-pop">
                <circle
                  cx={x(Math.min(marker.day, maxDays))}
                  cy={pad.top + plotH}
                  r={6}
                  className={cn(
                    "stroke-surface",
                    marker.tone === "ok"
                      ? "fill-emerald-500"
                      : marker.tone === "muted"
                        ? "fill-ink-muted"
                        : "fill-brand",
                  )}
                  strokeWidth={2}
                />
                <text
                  x={x(Math.min(marker.day, maxDays))}
                  y={pad.top + plotH - 11}
                  textAnchor="middle"
                  className="fill-ink text-[9px] font-semibold"
                >
                  {marker.label}
                </text>
              </g>
            ))}

            {/* راهنمای عمودی و دایره */}
            <line
              x1={knobX}
              x2={knobX}
              y1={knobY}
              y2={pad.top + plotH}
              stroke="var(--brand)"
              strokeOpacity="0.5"
              strokeDasharray="2 4"
            />
            <g transform={`translate(${knobX} ${knobY})`}>
              {interactive && (
                <circle r={9} fill="var(--brand)" className="cheque-ripple" />
              )}
              <circle
                r={dragging ? 12 : 10}
                fill="#fff"
                stroke="var(--brand)"
                strokeWidth={4}
                className="cheque-wink transition-[r] duration-200"
                style={{
                  filter:
                    "drop-shadow(0 4px 10px color-mix(in oklab, var(--brand) 45%, transparent))",
                }}
              />
              {/* نقطهٔ همرنگ تم وسط دایره؛ با کشیدن کمی بزرگ می‌شود. */}
              <circle
                r={dragging ? 5.5 : 4.5}
                fill="var(--brand)"
                className="transition-[r] duration-200"
              />
            </g>
          </>
        )}
      </svg>

      {/* حباب بالای دایره: مدت و سررسید */}
      {width > 0 && showBubble && (
        <div
          className="pointer-events-none absolute top-0 flex flex-col items-center"
          style={{
            left: bubbleX,
            width: bubbleW,
            transform: "translateZ(0)",
            transition: dragging ? "none" : "left 0.25s ease",
          }}
        >
          <div className="bg-ink text-page shadow-lift rounded-xl px-3 py-1.5 text-center">
            <div className="text-[13px] leading-tight font-bold">
              {durationLabel(value)}
            </div>
            <div className="text-[10px] leading-tight opacity-75">
              {value === 0 ? "پرداخت همین امروز" : `سررسید ${dueLabel(value)}`}
            </div>
          </div>
          <span className="border-t-ink -mt-px size-0 border-x-[6px] border-t-[6px] border-x-transparent" />
        </div>
      )}

      {/* کف و سقف قیمت، زیر نمودار تا روی دایره نیفتند */}
      {width > 0 && showRange && (
        <div className="absolute inset-x-0 -bottom-5 flex justify-between gap-2 px-1 text-[10px]">
          <span className="text-ink-muted">
            کف <b className="text-ink">{formatToman(floor)}</b>
          </span>
          <span className="text-brand-deep">
            سقف <b>{formatToman(top)}</b>
          </span>
        </div>
      )}
    </div>
  );
}
