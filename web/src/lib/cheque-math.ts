/**
 * حساب چک در مرورگر — خط به خط همان سرور.
 *
 * نمودار حین کشیدن ده‌ها بار در ثانیه قیمت می‌خواهد؛ درخواست به سرور برای
 * هر جابه‌جایی نه سریع است نه لازم. سرور نقطه‌های طرح و قیمت نقدِ پایه را
 * می‌دهد و این فایل همان فرمول‌ها را دارد:
 *
 *   • `percentAt`  ← `ChequePlan::percentAt`
 *   • `unitPrice`  ← `ChequePlan::unitPrice`
 *   • `chosenTotals` ← `ChequeQuote::settle`
 *   • `coverageFor`, `nextWindow` ← `ChequeTerms`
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

export function coverageFor(availableLimitRial: number, fullTotalRial: number): number {
  if (fullTotalRial <= 0 || availableLimitRial >= fullTotalRial) return 1;
  return Math.max(0, availableLimitRial / fullTotalRial);
}

/** یک ردیف سبد برای `chosenTotals`: ردیف نقدی فقط مبلغش، ردیف چکی طرح و روزش. */
export interface ChosenLine {
  /** مبلغ ردیف نقدی (قیمت سرور) */
  grossRial: number;
  cheque: {
    days: number;
    cashUnitRial: number;
    points: ChequePoint[];
    baseQty: number;
  } | null;
}

export interface ChosenTotals {
  totalRial: number;
  /** جمع چکی با سود کامل (+ ارسال اگر ردیف نقدی نباشد) */
  fullChequeRial: number;
  chequeRial: number;
  cashRial: number;
  /** سودِ بخشی که بالای سقف بود و نقد شد */
  waivedRial: number;
  /** رأس؛ null بی ردیف چکی */
  termDays: number | null;
}

/** مبلغ یک ردیف چکی در روز خودش (همان `ResolvePrice` سرور). */
export function chequeLineRial(
  line: NonNullable<ChosenLine["cheque"]>,
  coverage = 1,
  days = line.days,
): number {
  return (
    unitPrice(line.cashUnitRial, percentAt(line.points, days) * coverage) * line.baseQty
  );
}

/**
 * جمع سبدی که هر ردیفش نقدی یا چکیِ خودش است.
 *
 * بالای سقف اعتبار به یک نسبت از همهٔ ردیف‌های چکی نقد می‌شود و آن بخش سود
 * ندارد؛ رأس میانگین وزنیِ روز ردیف‌های چکی است، رو به پایین.
 *
 * @param limitRial سقف اعتبار باقی‌مانده؛ null یعنی نامعلوم (مهمان)
 */
export function chosenTotals(
  lines: ChosenLine[],
  shippingRial: number,
  limitRial: number | null,
): ChosenTotals {
  const cheques = lines.flatMap((line) => (line.cheque === null ? [] : [line.cheque]));
  const cashRial = lines.reduce(
    (total, line) => total + (line.cheque === null ? line.grossRial : 0),
    0,
  );
  const hasCash = cheques.length !== lines.length;
  const shipInCheque = hasCash ? 0 : shippingRial;

  const sum = (coverage: number) =>
    cheques.reduce((total, line) => total + chequeLineRial(line, coverage), 0);

  const full = cheques.length === 0 ? 0 : sum(1) + shipInCheque;
  const coverage = limitRial === null ? 1 : coverageFor(limitRial, full);
  const chequeLines = coverage < 1 ? sum(coverage) : full - shipInCheque;
  const base = cheques.length === 0 ? 0 : chequeLines + shipInCheque;
  const total = cashRial + chequeLines + shippingRial;
  const portion = limitRial === null ? base : Math.min(base, limitRial);

  let weighted = 0;
  for (const line of cheques) weighted += chequeLineRial(line, coverage) * line.days;

  return {
    totalRial: total,
    fullChequeRial: full,
    chequeRial: portion,
    cashRial: total - portion,
    waivedRial: full - base,
    termDays: chequeLines > 0 ? Math.floor(weighted / chequeLines) : null,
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
