import { PanelPlaceholder } from "@/components/ui/panel-placeholder";

export default function Page() {
  return (
    <PanelPlaceholder
      title="فروشگاه"
      description="صفحه اصلی: بنر، دسته‌ها، جشنواره (در صورت وجود کالا)، جدیدترین‌ها و پکیج‌ها. مهمان قیمت پایه را می‌بیند و تکی می‌خرد."
      items={[
        "فهرست دسته با فیلتر مشخصات",
        "صفحه محصول و صفحه پکیج با ظرفیت «فقط N عدد باقی مانده»",
        "جستجو با یکسان‌سازی «ی/ي» و «ک/ك» و اعداد فارسی و انگلیسی",
        "سبد خرید، پرداخت، ورود و ثبت‌نام",
      ]}
      reference="SPEC بخش ۱۸ — DECISIONS تصمیم ۶"
    />
  );
}
