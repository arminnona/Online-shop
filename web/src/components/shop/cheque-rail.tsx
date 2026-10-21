import Link from "next/link";

import { IconWallet } from "@/components/shop/icons";
import { RailPanel, RailTile } from "@/components/shop/rail-panel";
import { type ShopCard } from "@/lib/api/shop";
import { toPersianDigits } from "@/lib/format";

/**
 * سه حالتِ بیننده.
 *
 * یک پرچم «می‌بیند / نمی‌بیند» کافی نبود، چون **کار بعدیِ کاربر** در هر
 * سه فرق دارد: مهمان باید وارد شود، واردشدهٔ بدون اجازه باید شرایط را
 * بخواند، و واردشدهٔ مجاز قیمت را می‌بیند.
 */
export type ChequeView = "guest" | "not-allowed" | "allowed";

export function chequeView(signedIn: boolean, canSeePrices: boolean): ChequeView {
  if (canSeePrices) return "allowed";

  return signedIn ? "not-allowed" : "guest";
}

/**
 * نوار «خرید اعتباری».
 *
 * **فهرست را همه می‌بینند، قیمت را نه.** این نوار قبلاً برای مهمان
 * اصلاً ساخته نمی‌شد؛ حالا ساخته می‌شود چون کار بازاریابی هم می‌کند —
 * مهمانی که می‌بیند چه کالاهایی چکی‌اند، دلیلی برای ثبت‌نام دارد. عددِ
 * قیمت را خودِ سرور از پاسخ بیرون می‌کشد، پس پنهان‌کاریِ فرانت نیست.
 *
 * **اینجا فقط قیمت چکی نوشته می‌شود.** نه قیمت نقدی، نه مدت چک، نه
 * درصد تخفیف — این نوار یک **ویترین** است و نه فهرست تصمیم‌گیری. جزئیات
 * یک کلیک آن‌طرف‌تر در صفحه کالاست؛ چپاندنشان در کاشی‌ای به این کوچکی،
 * هر سه را ناخوانا می‌کرد.
 */
export function ChequeRail({
  items,
  total,
  view,
}: {
  items: ShopCard[];
  total: number;
  view: ChequeView;
}) {
  return (
    <RailPanel
      title="خرید اعتباری"
      icon={<IconWallet className="size-7 shrink-0 sm:size-9" />}
      href={view === "allowed" && total > 0 ? "/cheque" : undefined}
      footer={<ChequeCallToAction view={view} />}
    >
      {items.map((item) => (
        <ChequeTile key={`${item.type}-${item.id}`} item={item} view={view} inRail />
      ))}
    </RailPanel>
  );
}

/**
 * دعوت به کار بعدی.
 *
 * برای واردشدهٔ بدون اجازه، **دکمه غیرفعال می‌ماند و حذف نمی‌شود**: دکمهٔ
 * نبوده یعنی «این امکان وجود ندارد»، ولی دکمهٔ خاموش با یک لینک زیرش
 * یعنی «وجود دارد، شرایطش را ببین». دومی همان چیزی است که مشتری را به
 * خرید بعدی می‌رساند.
 */
function ChequeCallToAction({ view }: { view: ChequeView }) {
  if (view === "allowed") return null;

  if (view === "guest") {
    return (
      <Link
        href="/login?next=%2Fcheque"
        className="text-brand inline-flex shrink-0 items-center justify-center rounded-full bg-white px-3.5 py-1.5 text-xs font-bold transition hover:opacity-90 max-sm:w-full max-sm:rounded-2xl max-sm:py-3 max-sm:text-sm"
      >
        ورود برای دیدن قیمت‌ها
      </Link>
    );
  }

  return (
    <span className="flex flex-col items-center gap-1.5 max-sm:flex-row max-sm:justify-between">
      <span
        aria-disabled
        className="cursor-not-allowed rounded-full bg-white/15 px-3.5 py-1.5 text-xs font-bold text-white/60"
      >
        خرید اعتباری غیرفعال
      </span>

      <Link
        href="/cheque/terms"
        className="text-xs font-medium text-white/85 underline underline-offset-4 transition hover:text-white"
      >
        شرایط خرید اعتباری
      </Link>
    </span>
  );
}

/**
 * کاشی کالای چکی.
 *
 * هم در نوار صفحه اصلی و هم در شبکهٔ صفحهٔ `/cheque`. وقتی قیمت در پاسخ
 * نیست، جای عدد خالی نمی‌ماند: نوشته می‌شود چرا نیست و چه باید کرد.
 */
export function ChequeTile({
  item,
  view,
  inRail = false,
}: {
  item: ShopCard;
  view: ChequeView;
  inRail?: boolean;
}) {
  return (
    <RailTile
      item={item}
      price={
        view === "allowed"
          ? (item.cheque_price?.one_month_rial ??
            item.cheque_price?.unit_price_rial ??
            null)
          : null
      }
      caption={
        (item.cheque_price?.one_month_days ?? 30) >= 30
          ? "قیمت چکی یک‌ماهه"
          : `قیمت چکی ${toPersianDigits(item.cheque_price?.one_month_days ?? 0)} روزه`
      }
      priceNotice={
        view === "guest" ? "برای دیدن قیمت وارد شوید" : "قیمت چکی برای حساب شما فعال نیست"
      }
      /*
        مهمان به صفحهٔ ورود می‌رود و نه به صفحهٔ کالا: چیزی که او را به
        این کاشی کشانده قیمت چکی است، و آن قیمت پشت ورود است. فرستادنش
        به صفحهٔ کالا یعنی یک کلیک دیگر تا همان نتیجه.
      */
      href={view === "guest" ? "/login?next=%2Fcheque" : undefined}
      inRail={inRail}
    />
  );
}
