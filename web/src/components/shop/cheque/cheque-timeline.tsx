"use client";

import { useCallback, useRef, useState } from "react";

import { cn } from "@/lib/cn";
import { dueLabel, type ScheduledCheque } from "@/lib/cheque-math";
import { toPersianDigits } from "@/lib/format";

/**
 * خط زمانی چک‌ها: هر چک یک دایره روی محور روزها (بزرگی = سهم مبلغ)، رأس
 * فعلی یک دایرهٔ تپنده، تاریخ تسویه یک خط، و «پنجرهٔ مجاز» چک بعدی یک نوار
 * سبز که با هر تغییر با انیمیشن باز و بسته می‌شود.
 *
 * محور راست‌به‌چپ است، مثل نمودار سبد.
 */
export function ChequeTimeline({
  cheques,
  termDays,
  maxDays,
  weighted,
  window,
  className,
}: {
  cheques: (ScheduledCheque & { label: string })[];
  termDays: number;
  maxDays: number;
  weighted: number | null;
  window: { from: number; to: number } | null;
  className?: string;
}) {
  const [width, setWidth] = useState(0);
  const observer = useRef<ResizeObserver | null>(null);
  const ref = useCallback((element: HTMLDivElement | null) => {
    observer.current?.disconnect();
    if (element === null) return;
    observer.current = new ResizeObserver(([entry]) => {
      if (entry !== undefined) setWidth(entry.contentRect.width);
    });
    observer.current.observe(element);
  }, []);

  // تاریخ تسویه بالای محور، رأس زیر آن: دو برچسب هیچ‌وقت روی هم نمی‌افتند.
  const height = 124;
  const pad = 22;
  const axisY = 52;
  const plotW = Math.max(1, width - pad * 2);
  const x = (day: number) =>
    pad + plotW - (Math.max(0, Math.min(maxDays, day)) / Math.max(1, maxDays)) * plotW;

  const total = cheques.reduce((t, c) => t + c.amount, 0) || 1;
  const late = weighted !== null && weighted > termDays + 1e-9;

  const tickEvery = maxDays <= 60 ? 10 : maxDays <= 120 ? 30 : 60;
  const ticks: number[] = [];
  for (let d = 0; d <= maxDays; d += tickEvery) ticks.push(d);

  return (
    <div ref={ref} className={cn("relative w-full", className)} style={{ height }}>
      {width > 0 && (
        <svg
          style={{ direction: "ltr" }}
          width="100%"
          height={height}
          className="overflow-visible"
          aria-hidden
        >
          {window && window.to >= window.from && (
            <rect
              x={x(window.to)}
              y={axisY - 26}
              width={Math.max(3, x(window.from) - x(window.to))}
              height={36}
              rx={12}
              className="fill-emerald-500/12 stroke-emerald-500/50 transition-all duration-500 ease-out"
              strokeDasharray="4 4"
            />
          )}

          <line
            x1={pad}
            x2={pad + plotW}
            y1={axisY}
            y2={axisY}
            stroke="var(--line)"
            strokeWidth={2}
            strokeLinecap="round"
          />

          {ticks.map((d) => (
            <g key={d} className="text-[10px]">
              <line x1={x(d)} x2={x(d)} y1={axisY} y2={axisY + 4} stroke="var(--line)" />
              <text
                x={x(d)}
                y={axisY + 17}
                textAnchor="middle"
                className="fill-ink-muted"
              >
                {d === 0 ? "امروز" : toPersianDigits(d)}
              </text>
            </g>
          ))}

          {/* تاریخ تسویه */}
          <g>
            <line
              x1={x(termDays)}
              x2={x(termDays)}
              y1={axisY - 30}
              y2={axisY - 8}
              stroke="var(--brand)"
              strokeDasharray="3 4"
            />
            <text
              x={Math.max(56, Math.min(width - 56, x(termDays)))}
              y={axisY - 37}
              textAnchor="middle"
              className="fill-brand text-[10px] font-bold"
            >
              تاریخ تسویه: {dueLabel(termDays)}
            </text>
          </g>

          {/* چک‌ها */}
          {cheques.map((cheque, index) => {
            const r = 6 + Math.sqrt(cheque.amount / total) * 10;
            return (
              <g
                key={index}
                className="cheque-pop"
                style={{ animationDelay: `${index * 60}ms` }}
              >
                <circle
                  cx={x(cheque.day)}
                  cy={axisY}
                  r={r}
                  className="fill-brand/85 stroke-surface transition-all duration-500 ease-out"
                  strokeWidth={3}
                />
                <text
                  x={x(cheque.day)}
                  y={axisY + 4}
                  textAnchor="middle"
                  className="fill-white text-[10px] font-bold"
                >
                  {cheque.label}
                </text>
              </g>
            );
          })}

          {/* رأس */}
          {weighted !== null && (
            <g
              style={{
                transform: `translateX(${x(weighted)}px)`,
                transition: "transform 0.5s cubic-bezier(0.22,1,0.36,1)",
              }}
            >
              <line
                y1={axisY + 6}
                y2={axisY + 30}
                stroke="currentColor"
                strokeDasharray="2 3"
                className={late ? "text-rose-500" : "text-emerald-500"}
              />
              <circle
                r={14}
                cy={axisY + 38}
                className={cn(
                  "cheque-ripple",
                  late ? "fill-rose-500" : "fill-emerald-500",
                )}
              />
              <circle
                r={7}
                cy={axisY + 38}
                className={cn(
                  "stroke-surface",
                  late ? "fill-rose-500" : "fill-emerald-500",
                )}
                strokeWidth={3}
              />
              <text
                y={axisY + 62}
                textAnchor="middle"
                className={cn(
                  "text-[10px] font-bold",
                  late ? "fill-rose-600" : "fill-emerald-700",
                )}
              >
                رأس {toPersianDigits(Math.round(weighted * 10) / 10)}
              </text>
            </g>
          )}
        </svg>
      )}

      {window && (
        <p className="text-ink-muted absolute top-0 left-0 text-[10px]">
          چک بعدی تا {dueLabel(window.to)}
        </p>
      )}
    </div>
  );
}
