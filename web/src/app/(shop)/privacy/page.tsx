import { InfoPage, infoPageMetadata } from "@/components/shop/info-page";

// هر درخواست از API (که خودش ۶۰ ثانیه کش دارد)؛ پیش‌ساخت هنگام build، وقتی
// API در دسترس نیست، «پیدا نشد» را ثابت می‌کرد.
export const dynamic = "force-dynamic";

export const generateMetadata = () => infoPageMetadata("privacy");

export default function Page() {
  return <InfoPage slug="privacy" />;
}
