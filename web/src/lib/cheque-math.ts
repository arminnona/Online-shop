/**
 * حساب چک در مرورگر — خط به خط همان سرور.
 *
 * نمودار حین کشیدن ده‌ها بار در ثانیه قیمت می‌خواهد؛ درخواست به سرور برای
 * هر جابه‌جایی نه سریع است نه لازم. سرور نقطه‌های طرح و قیمت نقدِ پایه را
 * می‌دهد و این فایل همان فرمول‌ها را دارد:
 *
 *   • `percentAt`  ← `ChequePlan::percentAt`
 *   • `unitPrice`  ← `ChequePlan::unitPrice`
 *   • `ceiling`, `lineDays`, `coverage`, `nextWindow` ← `ChequeTerms`
 *
 * ثبت سفارش دوباره روی سرور حساب می‌شود؛ عدد اینجا فقط برای نمایش است.
 *
 * @see api/app/Domain/Pricing/ChequePlan.php
 * @see api/app/Domain/Ordering/ChequeTerms.php
 */

export interface ChequePoint {
  day: number;
  percent: number;
}

/** سقف مدت طرح: روزِ آخرین نقطه. */
export function planMaxDays(points: ChequePoint[]): number {
  return points.length === 0 ? 0 : points[points.length - 1].day;
}

/** درصد افزوده در یک روز؛ بین دو نقطه روزشمار. */
export function percentAt(points: ChequePoint[], day: number): number {
  if (points.length === 0) return 0;

  const clamped = Math.max(0, Math.min(planMaxDays(points), day));
  let previousDay = 0;
  let previousPercent = 0;

  for (const point of points) {
    if (clamped <= point.day) {
      const span = point.day - previousDay;
      return span <= 0
        ? point.percent
        : previousPercent +
            ((point.percent - previousPercent) * (clamped - previousDay)) / span;
    }
    previousDay = point.day;
    previousPercent = point.percent;
  }

  return previousPercent;
}

/** PHP round: نیمه، دور از صفر. برای عدد مثبت همان Math.round است. */
function phpRound(value: number): number {
  return Math.sign(value) * Math.round(Math.abs(value));
}

export function unitPrice(cashUnitRial: number, percent: number, coverage = 1): number {
  return phpRound(cashUnitRial * (1 + (percent * coverage) / 100));
}

export interface ChequeLine {
  id: number | string;
  name: string;
  baseQty: number;
  cashUnitRial: number;
  points: ChequePoint[];
}

/** سقف روز سبد: میانگین وزنیِ سقف کالاها بر اساس مبلغ نقد، رو به پایین. */
export function cartCeiling(lines: ChequeLine[]): number {
  let weight = 0;
  let weighted = 0;

  for (const line of lines) {
    const amount = line.cashUnitRial * line.baseQty;
    weight += amount;
    weighted += amount * planMaxDays(line.points);
  }

  return weight <= 0 ? 0 : Math.floor(weighted / weight);
}

export const CHEQUE_STEPS = [1, 10, 15, 30] as const;

/** روز مجاز: مضرب گام تا سقف، یا خود سقف (همان `ChequePlan::allowsDay`). */
export function allowsDay(day: number, step: number, limit: number): boolean {
  if (day < 0 || day > limit) return false;
  return day === limit || day % Math.max(1, step) === 0;
}

/** نزدیک‌ترین روز مجاز (همان `ChequePlan::snap`). */
export function snapDay(day: number, step: number, limit: number): number {
  const d = Math.max(0, Math.min(limit, day));
  const s = Math.max(1, step);
  const stepped = Math.min(limit, phpRound(d / s) * s);
  return Math.abs(limit - d) < Math.abs(stepped - d) ? limit : stepped;
}

/** نام گام: «روزانه»، «۱۰ روزه»، «ماهانه». */
export function stepLabel(step: number): string {
  if (step <= 1) return "روزانه";
  if (step === 30) return "ماهانه";
  return `${step.toLocaleString("fa-IR")} روزه`;
}

/** روزی که یک ردیف با سقف `cap` در تاریخ تسویه `day` حساب می‌شود. */
export function lineDays(cap: number, day: number, ceiling: number): number {
  if (ceiling <= 0 || day <= 0) return 0;
  return Math.max(0, Math.min(cap, phpRound((cap * day) / ceiling)));
}

export function coverageFor(availableLimitRial: number, fullTotalRial: number): number {
  if (fullTotalRial <= 0 || availableLimitRial >= fullTotalRial) return 1;
  return Math.max(0, availableLimitRial / fullTotalRial);
}

export interface CartQuoteAtDay {
  day: number;
  /** مبلغ کل سفارش (کالا + ارسال) */
  totalRial: number;
  /** سهم چک */
  chequeRial: number;
  /** سهم نقد (وقتی سقف اعتبار کل سفارش را نپوشاند) */
  cashRial: number;
  /** سود چک نسبت به نقد */
  extraRial: number;
  lines: {
    id: number | string;
    name: string;
    days: number;
    percent: number;
    grossRial: number;
  }[];
}

/**
 * جمع سبد در یک روز.
 *
 * @param limitRial سقف اعتبار چکی باقی‌مانده؛ null یعنی بی‌سقف (فقط نمایش)
 */
export function cartAtDay(
  lines: ChequeLine[],
  day: number,
  shippingRial: number,
  limitRial: number | null = null,
): CartQuoteAtDay {
  const ceiling = cartCeiling(lines);
  const d = Math.max(0, Math.min(ceiling, day));

  const priced = (coverage: number) =>
    lines.map((line) => {
      const days = lineDays(planMaxDays(line.points), d, ceiling);
      const percent = percentAt(line.points, days) * coverage;
      return {
        id: line.id,
        name: line.name,
        days,
        percent,
        grossRial: unitPrice(line.cashUnitRial, percent) * line.baseQty,
      };
    });

  const sum = (rows: { grossRial: number }[]) =>
    rows.reduce((total, row) => total + row.grossRial, 0) + shippingRial;

  let rows = priced(1);
  let total = sum(rows);
  const coverage = limitRial === null ? 1 : coverageFor(limitRial, total);

  if (coverage < 1) {
    rows = priced(coverage);
    total = sum(rows);
  }

  const cash =
    lines.reduce((t, line) => t + line.cashUnitRial * line.baseQty, 0) + shippingRial;
  const cheque = limitRial === null ? total : Math.min(total, limitRial);

  return {
    day: d,
    totalRial: total,
    chequeRial: cheque,
    cashRial: total - cheque,
    extraRial: total - cash,
    lines: rows,
  };
}

export interface ScheduledCheque {
  amount: number;
  day: number;
}

export function weightedDay(cheques: ScheduledCheque[]): number {
  const amount = cheques.reduce((t, c) => t + c.amount, 0);
  if (amount <= 0) return 0;
  return cheques.reduce((t, c) => t + c.amount * c.day, 0) / amount;
}

/** پنجرهٔ چک بعدی: باقی‌مانده و دیرترین روز اگر همه در یک چک بیاید. */
export function nextWindow(
  portionRial: number,
  termDays: number,
  cheques: ScheduledCheque[],
  singleMaxDays: number,
): { remaining: number; latestDay: number } | null {
  const used = cheques.reduce((t, c) => t + c.amount, 0);
  const usedMoneyDays = cheques.reduce((t, c) => t + c.amount * c.day, 0);
  const remaining = portionRial - used;
  if (remaining <= 0) return null;

  const latest = Math.floor((portionRial * termDays - usedMoneyDays) / remaining);
  return { remaining, latestDay: Math.min(singleMaxDays, latest) };
}

// ─── تاریخ ────────────────────────────────────────────────────────────

const DAY_MS = 86_400_000;

/** امروز به وقت تهران، به‌صورت "YYYY-MM-DD" میلادی. */
export function tehranToday(): string {
  const parts = new Intl.DateTimeFormat("en-CA", {
    timeZone: "Asia/Tehran",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date());
  return parts;
}

/** "YYYY-MM-DD" میلادی + n روز. */
export function addDaysIso(iso: string, days: number): string {
  const [y, m, d] = iso.split("-").map(Number);
  const date = new Date(Date.UTC(y, m - 1, d) + days * DAY_MS);
  return date.toISOString().slice(0, 10);
}

/** فاصلهٔ روز بین دو تاریخ "YYYY-MM-DD". */
export function daysBetween(fromIso: string, toIso: string): number {
  const [fy, fm, fd] = fromIso.split("-").map(Number);
  const [ty, tm, td] = toIso.split("-").map(Number);
  return Math.round((Date.UTC(ty, tm - 1, td) - Date.UTC(fy, fm - 1, fd)) / DAY_MS);
}

/** «۲۴ آذر» برای n روز بعد از امروز. */
export function dueLabel(days: number, withYear = false): string {
  const iso = addDaysIso(tehranToday(), days);
  return new Intl.DateTimeFormat("fa-IR-u-ca-persian", {
    timeZone: "UTC",
    day: "numeric",
    month: "long",
    ...(withYear ? { year: "numeric" } : {}),
  }).format(new Date(`${iso}T12:00:00Z`));
}

/** متن مدت: «۴۵ روز» یا «۲ ماه». */
export function durationLabel(days: number): string {
  const persian = (n: number) => n.toLocaleString("fa-IR");
  if (days === 0) return "نقد";
  if (days % 30 === 0) return `${persian(days / 30)} ماه`;
  return `${persian(days)} روز`;
}

/** درصد با یک رقم اعشار فارسی: 4.5 → «۴٫۵٪» */
export function formatPercent(percent: number): string {
  const rounded = Math.round(percent * 10) / 10;
  const text = Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(1);
  return `${text.replace(/\d/g, (d) => "۰۱۲۳۴۵۶۷۸۹"[Number(d)]).replace(".", "٫")}٪`;
}
