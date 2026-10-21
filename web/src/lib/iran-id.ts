/**
 * کد ملی و کد اقتصادی خریدار — همان قاعده‌های بک‌اند (`App/Support/IranId`)؛
 * اینجا فقط برای پیام زودهنگام کنار فیلد است و سرور دوباره می‌سنجد.
 */

/** کد ملی ۱۰ رقمی با رقم کنترل. */
export function isNationalCode(code: string): boolean {
  if (!/^\d{10}$/.test(code) || /^(\d)\1{9}$/.test(code)) return false;

  let sum = 0;
  for (let i = 0; i < 9; i += 1) sum += Number(code[i]) * (10 - i);

  const rest = sum % 11;
  const check = Number(code[9]);

  return rest < 2 ? check === rest : check === 11 - rest;
}

/** کد اقتصادی: ۱۱ تا ۱۴ رقم. */
export function isEconomicCode(code: string): boolean {
  return /^\d{11,14}$/.test(code);
}

export type BuyerIdType = "national" | "economic";

export function isValidBuyerId(type: BuyerIdType, code: string): boolean {
  return type === "national" ? isNationalCode(code) : isEconomicCode(code);
}
