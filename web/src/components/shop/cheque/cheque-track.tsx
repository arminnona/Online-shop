"use client";

import {
  useCallback,
  useRef,
  useState,
  type KeyboardEvent,
  type PointerEvent,
} from "react";

import { cn } from "@/lib/cn";
import { dueLabel, durationLabel, snapDay } from "@/lib/cheque-math";
import { toPersianDigits } from "@/lib/format";

/**
 * نوار خطیِ مدت چکِ یک ردیف سبد؛ نسخهٔ جمع‌وجورِ نمودار صفحهٔ کالا.
 *
 * سبد چند کالا دارد و یک نمودار بزرگ برای هر کدام شلوغ می‌شد؛ اینجا فقط یک
 * خط است با همان دایرهٔ کشیدنی، همان «چشمک» و همان ایستگاه‌های گام. راست
 * «امروز» است و چپ سقف مدت کالا (راست‌به‌چپ، هم‌جهت با متن).
 *
 * `onChange` با هر جابه‌جایی صدا زده می‌شود (برای عدد زنده)؛ ذخیره با
 * صدا زننده است.
 */
export function ChequeTrack({
  maxDays,
  step = 1,
  value,
  onChange,
  disabled = false,
  className,
}: {
  maxDays: number;
  step?: number;
  value: number;
  onChange: (day: number) => void;
  disabled?: boolean;
  className?: string;
}) {
  const [width, setWidth] = useState(0);
  const [dragging, setDragging] = useState(false);
  const observer = useRef<ResizeObserver | null>(null);
  const lastDay = useRef(value);

  const ref = useCallback((element: HTMLDivElement | null) => {
    observer.current?.disconnect();
    if (element === null) return;
    const measure = () => setWidth(element.clientWidth);
    measure();
    observer.current = new ResizeObserver(measure);
    observer.current.observe(element);
  }, []);

  const height = 34;
  const pad = 12;
  const lineY = 14;
  const plotW = Math.max(1, width - pad * 2);
  const max = Math.max(1, maxDays);
  // کمترین روز چک یک گام است؛ روز صفر نقد است و با کلید «نقدی» انتخاب می‌شود.
  const min = Math.min(Math.max(1, step), max);

  const x = (day: number) => pad + plotW - (day / max) * plotW;

  const snap = (raw: number) => Math.max(min, snapDay(raw, step, max));

  const commit = (day: number) => {
    if (disabled || day === lastDay.current) return;
    lastDay.current = day;
    if (typeof navigator !== "undefined" && "vibrate" in navigator)
      navigator.vibrate?.(6);
    onChange(day);
  };

  const dayFromPointer = (event: PointerEvent<SVGSVGElement>) => {
    const rect = event.currentTarget.getBoundingClientRect();
    const fromRight = rect.right - pad - event.clientX;
    return snap((fromRight / plotW) * max);
  };

  const onPointerDown = (event: PointerEvent<SVGSVGElement>) => {
    if (disabled) return;
    event.currentTarget.setPointerCapture(event.pointerId);
    setDragging(true);
    commit(dayFromPointer(event));
  };

  const onKeyDown = (event: KeyboardEvent<SVGSVGElement>) => {
    if (disabled) return;
    const s = Math.max(1, step);
    const moves: Record<string, number> = {
      ArrowLeft: s,
      ArrowUp: s,
      ArrowRight: -s,
      ArrowDown: -s,
      PageUp: s * 5,
      PageDown: -s * 5,
    };
    if (event.key in moves) {
      event.preventDefault();
      commit(snap(value + moves[event.key]));
    } else if (event.key === "Home") {
      event.preventDefault();
      commit(min);
    } else if (event.key === "End") {
      event.preventDefault();
      commit(max);
    }
  };

  const stops: number[] = [];
  if (step > 1) {
    for (let day = step; day < max; day += step) stops.push(day);
  }

  const knobX = x(value);

  return (
    <div
      ref={ref}
      className={cn("relative w-full select-none", className)}
      style={{ height }}
    >
      <svg
        width="100%"
        height={height}
        style={{ direction: "ltr" }}
        role="slider"
        tabIndex={disabled ? -1 : 0}
        aria-label="مدت چک این کالا"
        aria-valuemin={min}
        aria-valuemax={max}
        aria-valuenow={value}
        aria-valuetext={`${durationLabel(value)}، سررسید ${dueLabel(value)}`}
        aria-disabled={disabled}
        onPointerDown={onPointerDown}
        onPointerMove={(event) => dragging && commit(dayFromPointer(event))}
        onPointerUp={() => setDragging(false)}
        onPointerCancel={() => setDragging(false)}
        onKeyDown={onKeyDown}
        className={cn(
          "focus-visible:ring-brand-ring block touch-pan-y overflow-visible rounded-full outline-none focus-visible:ring-2",
          disabled ? "opacity-60" : dragging ? "cursor-grabbing" : "cursor-grab",
        )}
      >
        {width > 0 && (
          <>
            {/* کل بازه، کم‌رنگ */}
            <line
              x1={x(max)}
              x2={x(0)}
              y1={lineY}
              y2={lineY}
              stroke="var(--line)"
              strokeWidth={4}
              strokeLinecap="round"
            />
            {/* تا روز انتخاب‌شده، پررنگ */}
            <line
              x1={knobX}
              x2={x(0)}
              y1={lineY}
              y2={lineY}
              stroke="var(--brand)"
              strokeWidth={4}
              strokeLinecap="round"
              className="transition-[x1] duration-150"
            />

            {stops.map((day) => (
              <circle
                key={day}
                cx={x(day)}
                cy={lineY}
                r={2}
                className={day <= value ? "fill-white/80" : "fill-ink-muted/40"}
              />
            ))}

            <text
              x={x(0)}
              y={lineY + 17}
              textAnchor="end"
              className="fill-ink-muted text-[9px]"
            >
              امروز
            </text>
            <text
              x={x(max)}
              y={lineY + 17}
              textAnchor="start"
              className="fill-ink-muted text-[9px]"
            >
              {toPersianDigits(max)} روز
            </text>

            <g transform={`translate(${knobX} ${lineY})`}>
              {!disabled && (
                <circle r={6} fill="var(--brand)" className="cheque-ripple" />
              )}
              <circle
                r={dragging ? 9 : 7.5}
                fill="#fff"
                stroke="var(--brand)"
                strokeWidth={3}
                className="cheque-wink transition-[r] duration-200"
                style={{
                  filter:
                    "drop-shadow(0 3px 8px color-mix(in oklab, var(--brand) 40%, transparent))",
                }}
              />
              <circle
                r={dragging ? 4 : 3}
                fill="var(--brand)"
                className="transition-[r] duration-200"
              />
            </g>
          </>
        )}
      </svg>
    </div>
  );
}
