/**
 * اندازهٔ ثابت بنرها.
 *
 * هر تصویری که آپلود شود، در ابزار برش به همین نسبت بریده می‌شود و
 * سایت هم بنر را در قابی با همین نسبت نشان می‌دهد؛ پس همهٔ اسلایدها
 * هم‌قدند و صفحه با عوض شدن اسلاید بالا و پایین نمی‌رود.
 *
 * دسکتاپ ۴ به ۱ است — دو‌سوم ارتفاع بنر قبلی (۸ به ۳). گوشی ۲ به ۱
 * می‌ماند: نسبت باریک‌تر روی عرض ۳۶۰ پیکسل، نواری بی‌جان می‌شد.
 */
export const BANNER_SIZES = {
  desktop: { width: 2400, height: 600 },
  mobile: { width: 1200, height: 600 },
} as const;

export type BannerKind = keyof typeof BANNER_SIZES;

export function bannerAspect(kind: BannerKind): number {
  const size = BANNER_SIZES[kind];
  return size.width / size.height;
}
