"use client";

import { useState } from "react";

import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * نمودارهای SVG سبک داشبورد. رنگ‌ها از توکن‌های `--viz-*` می‌آیند
 * (روشن/تیره در globals.css) و متن همیشه با رنگ متن می‌ماند.
 */

export const VIZ = ["var(--viz-1)", "var(--viz-2)", "var(--viz-3)", "var(--viz-4)"];

export interface Point {
  label: string;
  value: number;
}

/** خط نرم با منحنی‌های بزیهٔ درجه سه به‌جای شکستگی تیز بین نقطه‌ها. */
function smoothPath(xs: number[], ys: number[]): string {
  if (xs.length === 0) return "";
  if (xs.length < 3)
    return xs.map((x, i) => `${i === 0 ? "M" : "L"}${x},${ys[i]}`).join(" ");

  let d = `M${xs[0]},${ys[0]}`;
  for (let i = 0; i < xs.length - 1; i++) {
    const x0 = xs[i - 1] ?? xs[i];
    const y0 = ys[i - 1] ?? ys[i];
    const x1 = xs[i];
    const y1 = ys[i];
    const x2 = xs[i + 1];
    const y2 = ys[i + 1];
    const x3 = xs[i + 2] ?? x2;
    const y3 = ys[i + 2] ?? y2;
    const c1x = x1 + (x2 - x0) / 6;
    const c1y = y1 + (y2 - y0) / 6;
    const c2x = x2 - (x3 - x1) / 6;
    const c2y = y2 - (y3 - y1) / 6;
    d += ` C${c1x},${c1y} ${c2x},${c2y} ${x2},${y2}`;
  }
  return d;
}

function Tip({ text, x, y }: { text: string; x: number; y: number }) {
  return (
    <div
      className="pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-full rounded-lg bg-black/80 px-2 py-1 text-xs whitespace-nowrap text-white"
      style={{ left: `${x}%`, top: `${y}%` }}
      role="status"
    >
      {text}
    </div>
  );
}

/** نمودار ناحیه‌ای/خطی با خط راهنما و تولتیپ. */
export function AreaChart({
  points,
  format,
  label,
  color = VIZ[0],
}: {
  points: Point[];
  format: (value: number) => string;
  label: string;
  color?: string;
}) {
  const [hover, setHover] = useState<number | null>(null);
  const W = 300;
  const H = 120;
  const pad = 6;
  const max = Math.max(1, ...points.map((p) => p.value));
  const step = points.length > 1 ? (W - pad * 2) / (points.length - 1) : 0;
  // محور افقی راست‌به‌چپ: قدیمی‌ترین نقطه سمت راست (points از قدیم به جدید).
  const xs = points.map((_, i) => W - pad - i * step);
  const ys = points.map((p) => H - pad - (p.value / max) * (H - pad * 2));
  const line = smoothPath(xs, ys);
  const area = points.length
    ? `${line} L${xs[xs.length - 1]},${H - pad} L${xs[0]},${H - pad} Z`
    : "";

  return (
    <div className="relative" dir="ltr">
      <svg
        viewBox={`0 0 ${W} ${H}`}
        className="h-36 w-full"
        role="img"
        aria-label={label}
        onMouseLeave={() => setHover(null)}
        preserveAspectRatio="none"
      >
        <title>{label}</title>
        {[0.25, 0.5, 0.75].map((f) => (
          <line
            key={f}
            x1={0}
            x2={W}
            y1={H - pad - f * (H - pad * 2)}
            y2={H - pad - f * (H - pad * 2)}
            stroke="var(--viz-grid)"
            strokeWidth={1}
            vectorEffect="non-scaling-stroke"
          />
        ))}
        <path d={area} fill={color} opacity={0.15} />
        <path
          d={line}
          fill="none"
          stroke={color}
          strokeWidth={2}
          strokeLinejoin="round"
          vectorEffect="non-scaling-stroke"
        />
        {hover !== null && (
          <line
            x1={xs[hover]}
            x2={xs[hover]}
            y1={0}
            y2={H}
            stroke="var(--viz-grid)"
            vectorEffect="non-scaling-stroke"
          />
        )}
        {points.map((_, i) => (
          <rect
            key={i}
            x={xs[i] - Math.max(step, 6) / 2}
            y={0}
            width={Math.max(step, 6)}
            height={H}
            fill="transparent"
            onMouseEnter={() => setHover(i)}
            onTouchStart={() => setHover(i)}
          />
        ))}
      </svg>
      {hover !== null && (
        <>
          <Tip
            text={`${toPersianDigits(points[hover].label)} · ${format(points[hover].value)}`}
            x={(xs[hover] / W) * 100}
            y={(ys[hover] / H) * 100}
          />
          <span
            className="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-[var(--admin-canvas-2)]"
            style={{
              left: `${(xs[hover] / W) * 100}%`,
              top: `${(ys[hover] / H) * 100}%`,
              background: color,
            }}
          />
        </>
      )}
    </div>
  );
}

/** میله‌های افقی با برچسب و مقدار. */
export function HBars({
  rows,
  format,
  color = VIZ[0],
  label,
}: {
  rows: Point[];
  format: (value: number) => string;
  color?: string;
  label: string;
}) {
  const max = Math.max(1, ...rows.map((r) => r.value));

  return (
    <ul className="space-y-2.5" aria-label={label}>
      {rows.map((row) => (
        <li key={row.label} title={`${row.label}: ${format(row.value)}`}>
          <div className="flex items-baseline justify-between gap-2 text-xs">
            <span className="min-w-0 truncate">{row.label}</span>
            <span className="text-ink-muted shrink-0" data-numeric>
              {format(row.value)}
            </span>
          </div>
          <div className="mt-1 h-2 rounded-full bg-[var(--viz-grid)]">
            <div
              className="h-full rounded-full"
              style={{
                width: `${Math.max(2, (row.value / max) * 100)}%`,
                background: color,
              }}
            />
          </div>
        </li>
      ))}
    </ul>
  );
}

/** دونات با راهنمای کنار آن. */
export function Donut({
  parts,
  format,
  label,
}: {
  parts: Point[];
  format: (value: number) => string;
  label: string;
}) {
  const [hover, setHover] = useState<number | null>(null);
  const total = parts.reduce((s, p) => s + p.value, 0);
  const R = 40;
  const C = 2 * Math.PI * R;
  const lens = parts.map((p) => (total === 0 ? 0 : (p.value / total) * C));
  const offsets = lens.map((_, i) => lens.slice(0, i).reduce((a, b) => a + b, 0));

  return (
    <div className="flex items-center gap-4">
      <svg
        viewBox="0 0 100 100"
        className="size-28 shrink-0 -rotate-90"
        role="img"
        aria-label={label}
      >
        <title>{label}</title>
        {parts.map((p, i) => {
          const len = lens[i];
          return (
            <circle
              key={p.label}
              cx={50}
              cy={50}
              r={R}
              fill="none"
              stroke={VIZ[i % VIZ.length]}
              strokeWidth={hover === i ? 16 : 14}
              strokeDasharray={`${Math.max(0, len - 2)} ${C}`}
              strokeDashoffset={-offsets[i]}
              onMouseEnter={() => setHover(i)}
              onMouseLeave={() => setHover(null)}
            />
          );
        })}
      </svg>
      <ul className="min-w-0 flex-1 space-y-1.5 text-xs">
        {parts.map((p, i) => (
          <li
            key={p.label}
            className={cn("flex items-center gap-2", hover === i && "font-medium")}
          >
            <span
              className="size-2.5 shrink-0 rounded-full"
              style={{ background: VIZ[i % VIZ.length] }}
              aria-hidden
            />
            <span className="min-w-0 flex-1 truncate">{p.label}</span>
            <span className="text-ink-muted" data-numeric>
              {format(p.value)}
            </span>
          </li>
        ))}
      </ul>
    </div>
  );
}

/** ستون‌های ریز (اسپارک‌بار) برای روند کوتاه. */
export function Sparkline({
  values,
  color = VIZ[2],
  label,
}: {
  values: number[];
  color?: string;
  label: string;
}) {
  const max = Math.max(1, ...values);

  return (
    <svg
      viewBox={`0 0 ${values.length * 6} 24`}
      className="h-8 w-full"
      role="img"
      aria-label={label}
      preserveAspectRatio="none"
    >
      <title>{label}</title>
      {values.map((v, i) => {
        const h = Math.max(1, (v / max) * 22);
        return (
          <rect
            key={i}
            x={i * 6 + 1}
            y={24 - h}
            width={4}
            height={h}
            rx={1.5}
            fill={color}
          />
        );
      })}
    </svg>
  );
}

/** قاب مشترک: عنوان، خلاصه و وضعیت‌های بارگذاری/خالی/خطا. */
export function ChartCard({
  title,
  summary,
  loading,
  error,
  empty,
  children,
  className,
}: {
  title: string;
  summary?: React.ReactNode;
  loading: boolean;
  error: boolean;
  empty: boolean;
  children: React.ReactNode;
  className?: string;
}) {
  return (
    <section className={cn("admin-card viz-root flex flex-col p-4", className)}>
      <header className="mb-3 flex items-baseline justify-between gap-2">
        <h3 className="text-sm font-bold">{title}</h3>
        {summary !== undefined && (
          <span className="text-ink-muted text-xs" data-numeric>
            {summary}
          </span>
        )}
      </header>

      {loading ? (
        <div className="skeleton h-32 rounded-xl" aria-hidden />
      ) : error ? (
        <p className="text-ink-muted py-8 text-center text-xs">
          دریافت اطلاعات ممکن نشد.
        </p>
      ) : empty ? (
        <p className="text-ink-muted py-8 text-center text-xs">
          داده‌ای برای نمایش نیست.
        </p>
      ) : (
        children
      )}
    </section>
  );
}
