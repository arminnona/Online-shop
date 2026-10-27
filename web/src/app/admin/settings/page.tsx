"use client";

import {
  useState,
  useSyncExternalStore,
  type CSSProperties,
  type ReactNode,
} from "react";
import { PageTextEditor } from "@/components/admin/settings/page-text-editor";
import { createPortal } from "react-dom";

import { BannerManager } from "@/components/admin/settings/banner-manager";
import {
  ChoiceCards,
  NumberControl,
  SettingCard,
  SettingItem,
  TextControl,
  Toggle,
} from "@/components/admin/settings/controls";
import { ThemeColorPicker } from "@/components/admin/theme-color-picker";
import {
  IconBox,
  IconClose,
  IconGrid,
  IconHome,
  IconInfo,
  IconPhone,
  IconReceipt,
  IconSpark,
  IconStar,
  IconTag,
  IconTruck,
  IconWallet,
} from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { formatCardNumber, PAYMENT_METHOD_LABELS } from "@/lib/api/payment-info";
import {
  useDeleteInvoiceStamp,
  useDeletePostLogo,
  useSaveShopSettings,
  useShopSettings,
  useUploadInvoiceStamp,
  useUploadPostLogo,
} from "@/lib/api/pricing";
import { cn } from "@/lib/cn";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";
import { DEFAULT_SHOP_COLOR, HEX_RE, shopPalette } from "@/lib/theme";
import { useHydrated } from "@/lib/use-hydrated";

/**
 * تنظیم‌های سراسری، دسته‌بندی‌شده.
 *
 * **یک نوار زبانهٔ افقی بالای صفحه و یک بخش در هر لحظه**، به جای فهرست بلندی از همهٔ
 * تنظیم‌ها زیر هم. هر بخش کارت‌های خودش را دارد و کنترل‌ها شکل
 * تصمیم‌اند: کلید، کارت انتخاب، عدد با واحد. چند جا پیش‌نمایش زنده
 * هست (هدر فروشگاه، کارت بانکی، امتیاز) تا اثر تنظیم پیش از ذخیره دیده
 * شود.
 *
 * **ذخیره یک‌جاست**: تغییرهای همهٔ بخش‌ها نگه داشته می‌شوند و نوار
 * پایین صفحه، تا وقتی چیزی عوض شده، بالا می‌آید. بنرها و لوگوی پست
 * استثنا هستند و همان لحظه ذخیره می‌شوند — فایل را نمی‌شود در فرم نگه
 * داشت.
 *
 * کلیدی که اینجا تعریف نشده (تنظیم تازهٔ بک‌اند) در بخش «سایر» ظاهر
 * می‌شود تا بی‌صدا گم نشود.
 *
 * @see docs/SPEC.md بخش ۸ — docs/DECISIONS.md تصمیم ۶۷
 */

type SectionId =
  | "brand"
  | "banners"
  | "theme"
  | "orders"
  | "payment"
  | "cheque"
  | "loyalty"
  | "catalog"
  | "post"
  | "invoice"
  | "pages"
  | "other";

const SECTIONS: { id: SectionId; label: string; hint: string; icon: ReactNode }[] = [
  { id: "brand", label: "فروشگاه و برند", hint: "نام، شعار و تماس", icon: <IconHome /> },
  { id: "banners", label: "بنرها", hint: "اسلایدهای صفحهٔ اصلی", icon: <IconGrid /> },
  { id: "theme", label: "رنگ و ظاهر", hint: "تم فروشگاه و پنل", icon: <IconSpark /> },
  {
    id: "orders",
    label: "سفارش و ارسال",
    hint: "حداقل سفارش، ارسال، مالیات",
    icon: <IconTruck />,
  },
  { id: "payment", label: "پرداخت", hint: "کارت، چک و راهنماها", icon: <IconWallet /> },
  { id: "cheque", label: "خرید چکی", hint: "سود، مدت و تأیید چک", icon: <IconReceipt /> },
  { id: "loyalty", label: "باشگاه مشتریان", hint: "امتیاز و جریمه", icon: <IconStar /> },
  { id: "catalog", label: "کالا و انبار", hint: "پیش‌فرض کالای تازه", icon: <IconBox /> },
  { id: "post", label: "برچسب پست", hint: "فرستنده و لوگو", icon: <IconReceipt /> },
  { id: "invoice", label: "فاکتور", hint: "مهر، سایت و توضیحات", icon: <IconReceipt /> },
  { id: "pages", label: "صفحه‌ها", hint: "درباره ما، قوانین، …", icon: <IconInfo /> },
];

/** هر کلید به کدام بخش تعلق دارد. کلیدِ بی‌بخش به «سایر» می‌رود. */
function sectionOf(key: string): SectionId | null {
  if (key.startsWith("brand.")) return "brand";
  if (key.startsWith("theme.")) return "theme";
  if (key.startsWith("payment.")) return "payment";
  if (key.startsWith("loyalty.")) return "loyalty";
  if (key.startsWith("cheque.")) return "cheque";
  if (key.startsWith("post.")) return "post";
  if (key.startsWith("invoice.")) return "invoice";
  if (key.startsWith("pages.")) return "pages";
  if (
    key.startsWith("catalog.") ||
    key.startsWith("inventory.") ||
    key.startsWith("limits.")
  ) {
    return "catalog";
  }
  if (
    key.startsWith("orders.") ||
    key.startsWith("shipping.") ||
    key.startsWith("tax.")
  ) {
    return "orders";
  }
  return null;
}

/** کلیدهایی که فرم ذخیره‌شان نمی‌کند: لوگو با آپلود، و کلید قدیمی رنگ. */
const UNSAVED_KEYS = new Set([
  "post.logo_path",
  "invoice.stamp_path",
  "brand.primary_color",
]);

/* ─── بخش فعال در نشانی صفحه ──────────────────────────────────────── */

const subscribeHash = (callback: () => void) => {
  window.addEventListener("hashchange", callback);
  return () => window.removeEventListener("hashchange", callback);
};

/** بخش فعال در `#` نشانی می‌ماند تا رفرش و دکمهٔ برگشت همان بخش را باز کنند. */
function useSection(): [SectionId, (next: SectionId) => void] {
  const hash = useSyncExternalStore(
    subscribeHash,
    () => window.location.hash.slice(1),
    () => "",
  );
  const valid = [...SECTIONS.map((one) => one.id), "other"].includes(hash);

  return [
    (valid ? hash : "brand") as SectionId,
    (next) => {
      window.history.replaceState(null, "", `#${next}`);
      window.dispatchEvent(new HashChangeEvent("hashchange"));
    },
  ];
}

export default function SettingsPage() {
  const settings = useShopSettings();
  const save = useSaveShopSettings();

  if (settings.isLoading || settings.data === undefined) {
    return (
      <div className="space-y-6">
        <h1 className="text-brand text-2xl font-bold">تنظیمات</h1>
        {settings.isError ? (
          <Alert tone="error">{errorMessage(settings.error)}</Alert>
        ) : (
          <LoadingBlock />
        )}
      </div>
    );
  }

  return <SettingsWorkspace initial={settings.data} save={save} />;
}

/**
 * مقدار اولیه از داده بارگذاری‌شده می‌آید، نه از `useEffect` — همان
 * الگوی فرم‌های دیگر پنل.
 */
function SettingsWorkspace({
  initial,
  save,
}: {
  initial: Record<string, unknown>;
  save: ReturnType<typeof useSaveShopSettings>;
}) {
  const [values, setValues] = useState<Record<string, unknown>>(initial);
  const [section, setSection] = useSection();

  const changedKeys = Object.keys(values).filter(
    (key) => !UNSAVED_KEYS.has(key) && values[key] !== initial[key],
  );
  const dirty = changedKeys.length > 0;
  const changed = (key: string) => values[key] !== initial[key];

  const set = (key: string, next: unknown) =>
    setValues((old) => ({ ...old, [key]: next }));
  const text = (key: string) => String(values[key] ?? "");
  const num = (key: string) =>
    typeof values[key] === "number" ? (values[key] as number) : 0;

  const themeInvalid = ["theme.shop_color", "theme.admin_color"].some((key) => {
    const v = text(key);
    return v !== "" && !HEX_RE.test(v);
  });
  const cardDigits = text("payment.card_number").replace(/\D/g, "");
  const cardInvalid = cardDigits !== "" && cardDigits.length !== 16;

  const otherKeys = Object.keys(values).filter(
    (key) => sectionOf(key) === null && !UNSAVED_KEYS.has(key),
  );
  const sections =
    otherKeys.length > 0
      ? [
          ...SECTIONS,
          {
            id: "other" as const,
            label: "سایر",
            hint: "تنظیم‌های دیگر",
            icon: <IconGrid />,
          },
        ]
      : SECTIONS;

  const dirtySections = new Set(changedKeys.map((key) => sectionOf(key) ?? "other"));

  const item = (
    key: string,
    label: string,
    help: ReactNode,
    control: ReactNode,
    stacked = false,
  ) => (
    <SettingItem label={label} help={help} changed={changed(key)} stacked={stacked}>
      {control}
    </SettingItem>
  );

  return (
    <div className="space-y-6 pb-28">
      <h1 className="sr-only">تنظیمات</h1>

      {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}

      <div className="space-y-5">
        <SectionNav
          sections={sections}
          active={section}
          dirty={dirtySections}
          onPick={setSection}
        />

        <div key={section} className="drop-in min-w-0 space-y-3">
          {section === "brand" && (
            <>
              <BrandPreview
                name={text("brand.name")}
                tagline={text("brand.tagline")}
                phone={text("brand.phone")}
                color={text("theme.shop_color")}
              />

              <SettingCard
                icon={<IconHome />}
                title="هویت فروشگاه"
                description="آنچه مشتری بالای هر صفحه و روی فاکتور می‌بیند."
              >
                {item(
                  "brand.name",
                  "نام فروشگاه",
                  "در هدر سایت، فاکتور و صفحه‌های فروشگاه.",
                  <TextControl
                    label="نام فروشگاه"
                    value={text("brand.name")}
                    maxLength={60}
                    onChange={(v) => set("brand.name", v)}
                  />,
                )}
                {item(
                  "brand.tagline",
                  "شعار",
                  "جملهٔ کوتاه زیر نام فروشگاه.",
                  <TextControl
                    label="شعار"
                    value={text("brand.tagline")}
                    maxLength={120}
                    onChange={(v) => set("brand.tagline", v)}
                  />,
                )}
              </SettingCard>

              <SettingCard
                icon={<IconPhone />}
                title="تماس و اطلاعات رسمی"
                description="روی فاکتور چاپ می‌شوند؛ تلفن در سایت هم دکمهٔ تماس می‌شود."
              >
                {item(
                  "brand.phone",
                  "تلفن",
                  undefined,
                  <TextControl
                    label="تلفن"
                    dir="ltr"
                    value={text("brand.phone")}
                    onChange={(v) => set("brand.phone", v)}
                  />,
                )}
                {item(
                  "brand.email",
                  "ایمیل",
                  "در صفحهٔ «تماس با ما».",
                  <TextControl
                    label="ایمیل"
                    dir="ltr"
                    placeholder="info@example.com"
                    value={text("brand.email")}
                    onChange={(v) => set("brand.email", v)}
                  />,
                )}
                {item(
                  "brand.address",
                  "آدرس",
                  undefined,
                  <TextControl
                    label="آدرس"
                    long
                    value={text("brand.address")}
                    onChange={(v) => set("brand.address", v)}
                  />,
                )}
                {item(
                  "brand.postal_code",
                  "کد پستی",
                  "روی فاکتور کنار آدرس چاپ می‌شود.",
                  <TextControl
                    label="کد پستی"
                    dir="ltr"
                    value={text("brand.postal_code")}
                    onChange={(v) => set("brand.postal_code", v)}
                  />,
                )}
                {item(
                  "brand.website",
                  "آدرس سایت",
                  "روی فاکتور چاپ می‌شود؛ خالی باشد آدرس خود سامانه می‌آید.",
                  <TextControl
                    label="آدرس سایت"
                    dir="ltr"
                    placeholder="www.example.com"
                    value={text("brand.website")}
                    onChange={(v) => set("brand.website", v)}
                  />,
                )}
                {item(
                  "brand.national_id",
                  "شناسه ملی شرکت",
                  undefined,
                  <TextControl
                    label="شناسه ملی شرکت"
                    dir="ltr"
                    value={text("brand.national_id")}
                    onChange={(v) => set("brand.national_id", v)}
                  />,
                )}
                {item(
                  "brand.economic_code",
                  "کد اقتصادی",
                  undefined,
                  <TextControl
                    label="کد اقتصادی"
                    dir="ltr"
                    value={text("brand.economic_code")}
                    onChange={(v) => set("brand.economic_code", v)}
                  />,
                )}
              </SettingCard>
            </>
          )}

          {section === "banners" && <BannerManager />}

          {section === "theme" && (
            <SettingCard
              icon={<IconSpark />}
              title="رنگ تم"
              description="رنگ پایه را انتخاب کنید؛ سایه‌ها، گرادیان‌ها و دکمه‌ها خودکار از آن ساخته می‌شوند. خالی یعنی پیش‌فرض."
            >
              <div className="space-y-3 p-4">
                <ThemeColorPicker
                  label="رنگ تم فروشگاه"
                  kind="shop"
                  value={text("theme.shop_color")}
                  onChange={(next) => set("theme.shop_color", next)}
                />
                <ThemeColorPicker
                  label="رنگ تم پنل ادمین"
                  kind="admin"
                  value={text("theme.admin_color")}
                  onChange={(next) => set("theme.admin_color", next)}
                />
              </div>
            </SettingCard>
          )}

          {section === "orders" && (
            <>
              <SettingCard
                icon={<IconTruck />}
                title="سفارش"
                description="قاعده‌هایی که هنگام ثبت سفارش بررسی می‌شوند."
              >
                {item(
                  "orders.min_total_rial",
                  "حداقل مبلغ سفارش",
                  "سفارش کمتر از این مبلغ ثبت نمی‌شود. صفر یعنی بدون حداقل.",
                  <NumberControl
                    label="حداقل مبلغ سفارش"
                    value={num("orders.min_total_rial")}
                    scale={10}
                    step={100_000}
                    unit="تومان"
                    money
                    onChange={(v) => set("orders.min_total_rial", v)}
                  />,
                )}
                {item(
                  "orders.auto_cancel_hours",
                  "لغو خودکار سفارش پرداخت‌نشده",
                  "اگر سفارش بعد از مهلت پرداخت به‌علاوهٔ این چند ساعت هنوز پرداختی نداشته باشد، لغو و موجودی آزاد می‌شود. صفر یعنی خاموش.",
                  <NumberControl
                    label="لغو خودکار"
                    value={num("orders.auto_cancel_hours")}
                    step={6}
                    unit="ساعت"
                    onChange={(v) => set("orders.auto_cancel_hours", v)}
                  />,
                )}
              </SettingCard>

              <SettingCard icon={<IconReceipt />} title="ارسال و مالیات">
                {item(
                  "shipping.flat_rial",
                  "هزینهٔ ثابت ارسال",
                  "به هر سفارش اضافه می‌شود. صفر یعنی ارسال رایگان.",
                  <NumberControl
                    label="هزینهٔ ارسال"
                    value={num("shipping.flat_rial")}
                    scale={10}
                    step={10_000}
                    unit="تومان"
                    money
                    onChange={(v) => set("shipping.flat_rial", v)}
                  />,
                )}
                {item(
                  "tax.vat_rate_bp",
                  "مالیات بر ارزش افزوده",
                  "روی کالاهای غیرمعاف حساب و در فاکتور نوشته می‌شود.",
                  <NumberControl
                    label="نرخ مالیات"
                    value={num("tax.vat_rate_bp")}
                    scale={100}
                    unit="درصد"
                    onChange={(v) => set("tax.vat_rate_bp", v)}
                  />,
                )}
              </SettingCard>
            </>
          )}

          {section === "payment" && (
            <>
              <CardPreview digits={cardDigits} holder={text("payment.card_holder")} />

              <SettingCard
                icon={<IconWallet />}
                title="کارت به کارت"
                description="در صفحهٔ پرداخت و صفحهٔ سفارش به مشتری نشان داده می‌شود."
              >
                {item(
                  "payment.card_number",
                  "شمارهٔ کارت",
                  cardInvalid ? (
                    <span className="text-red-600">شمارهٔ کارت باید ۱۶ رقم باشد.</span>
                  ) : (
                    "۱۶ رقم؛ با یا بی خط تیره."
                  ),
                  <TextControl
                    label="شمارهٔ کارت"
                    dir="ltr"
                    placeholder="0000-0000-0000-0000"
                    value={formatCardNumber(toEnglishDigits(text("payment.card_number")))}
                    onChange={(v) =>
                      set(
                        "payment.card_number",
                        toEnglishDigits(v).replace(/\D/g, "").slice(0, 16),
                      )
                    }
                  />,
                )}
                {item(
                  "payment.card_holder",
                  "نام صاحب کارت",
                  undefined,
                  <TextControl
                    label="نام صاحب کارت"
                    value={text("payment.card_holder")}
                    onChange={(v) => set("payment.card_holder", v)}
                  />,
                )}
                {item(
                  "payment.receipt_note",
                  "توضیح فیش",
                  "زیر شمارهٔ کارت، برای مشتری.",
                  <TextControl
                    label="توضیح فیش"
                    long
                    value={text("payment.receipt_note")}
                    onChange={(v) => set("payment.receipt_note", v)}
                  />,
                )}
              </SettingCard>

              <SettingCard
                icon={<IconWallet />}
                title="حساب بانکی (واریز)"
                description="روی پیش‌فاکتور کنار شمارهٔ کارت چاپ می‌شود، تا مشتری بتواند به حساب واریز کند."
              >
                {item(
                  "payment.bank_name",
                  "نام بانک",
                  undefined,
                  <TextControl
                    label="نام بانک"
                    value={text("payment.bank_name")}
                    onChange={(v) => set("payment.bank_name", v)}
                  />,
                )}
                {item(
                  "payment.account_number",
                  "شمارهٔ حساب",
                  "عدد، با یا بی نقطه و خط تیره.",
                  <TextControl
                    label="شمارهٔ حساب"
                    dir="ltr"
                    value={text("payment.account_number")}
                    onChange={(v) => set("payment.account_number", v)}
                  />,
                )}
                {item(
                  "payment.sheba",
                  "شمارهٔ شبا",
                  "IR و ۲۴ رقم.",
                  <TextControl
                    label="شمارهٔ شبا"
                    dir="ltr"
                    placeholder="IR000000000000000000000000"
                    value={text("payment.sheba")}
                    onChange={(v) => set("payment.sheba", v)}
                  />,
                )}
              </SettingCard>

              <SettingCard icon={<IconReceipt />} title="چک">
                {item(
                  "payment.cheque_payee",
                  "چک به نام",
                  undefined,
                  <TextControl
                    label="چک به نام"
                    value={text("payment.cheque_payee")}
                    onChange={(v) => set("payment.cheque_payee", v)}
                  />,
                )}
                {item(
                  "payment.cheque_note",
                  "توضیح چک",
                  undefined,
                  <TextControl
                    label="توضیح چک"
                    value={text("payment.cheque_note")}
                    onChange={(v) => set("payment.cheque_note", v)}
                  />,
                )}
              </SettingCard>

              <SettingCard
                icon={<IconGrid />}
                title="راهنمای هر روش پرداخت"
                description="متنی که کنار هر روش در صفحهٔ پرداخت نوشته می‌شود."
              >
                {Object.entries(PAYMENT_METHOD_LABELS).map(([method, label]) => {
                  const key = `payment.instructions.${method}`;

                  return (
                    <SettingItem key={key} label={label} changed={changed(key)} stacked>
                      <TextControl
                        label={`راهنمای ${label}`}
                        long
                        value={text(key)}
                        onChange={(v) => set(key, v)}
                      />
                    </SettingItem>
                  );
                })}
              </SettingCard>
            </>
          )}

          {section === "cheque" && (
            <>
              <ChequeDefaultPreview
                monthlyBp={num("cheque.default_monthly_bp")}
                maxDays={num("cheque.default_max_days")}
              />

              <SettingCard
                icon={<IconReceipt />}
                title="طرح پیش‌فرض"
                description="کالا و پکیجی که «پیش‌فرض» انتخاب کرده‌اند با همین حساب قیمت می‌خورند. تغییرش روی همه با هم اثر دارد؛ سفارش‌های ثبت‌شده عوض نمی‌شوند."
              >
                {item(
                  "cheque.default_monthly_bp",
                  "سود ماهانه",
                  "روزشمار حساب می‌شود: ۳٪ ماهانه یعنی ۰٫۱٪ برای هر روز.",
                  <NumberControl
                    label="سود ماهانه"
                    value={num("cheque.default_monthly_bp")}
                    scale={100}
                    step={0.5}
                    unit="٪ در ماه"
                    onChange={(v) => set("cheque.default_monthly_bp", v)}
                  />,
                )}
                {item(
                  "cheque.default_step",
                  "گام انتخاب مدت",
                  "برای کالایی که گام خودش را ندارد. مشتری مدت را روی این گام‌ها انتخاب می‌کند؛ سقف همیشه قابل انتخاب است.",
                  <ChoiceCards
                    label="گام انتخاب مدت"
                    columns={4}
                    value={
                      String(num("cheque.default_step") || 1) as "1" | "10" | "15" | "30"
                    }
                    onChange={(v) => set("cheque.default_step", Number(v))}
                    choices={[
                      { value: "1", label: "روزانه", hint: "هر روزی" },
                      { value: "10", label: "۱۰ روزه", hint: "۱۰، ۲۰، ۳۰…" },
                      { value: "15", label: "۱۵ روزه", hint: "۱۵، ۳۰، ۴۵…" },
                      { value: "30", label: "ماهانه", hint: "۳۰، ۶۰، ۹۰…" },
                    ]}
                  />,
                )}
                {item(
                  "cheque.default_max_days",
                  "سقف مدت",
                  "بیشترین مدتی که چک این کالاها می‌تواند داشته باشد.",
                  <NumberControl
                    label="سقف مدت"
                    value={num("cheque.default_max_days")}
                    step={15}
                    unit="روز"
                    onChange={(v) =>
                      set("cheque.default_max_days", Math.max(1, Math.min(365, v)))
                    }
                  />,
                )}
              </SettingCard>

              <SettingCard
                icon={<IconWallet />}
                title="ثبت چک‌ها"
                description="مشتری در صفحهٔ پرداخت هر تعداد چک می‌دهد؛ رأس آن‌ها از تاریخ تسویه سبد دیرتر نمی‌شود."
              >
                {item(
                  "cheque.single_max_mode",
                  "دورترین چک",
                  "حتی با رأس درست، هیچ چکی از این دیرتر نمی‌شود.",
                  <ChoiceCards
                    label="دورترین چک"
                    value={text("cheque.single_max_mode") === "fixed" ? "fixed" : "cart"}
                    onChange={(v) => set("cheque.single_max_mode", v)}
                    choices={[
                      {
                        value: "cart",
                        label: "بلندترین سقف کالاهای سبد",
                        hint: "مثلاً اگر سقف یکی ۶۰ روز است، دورترین چک ۶۰ روز.",
                      },
                      {
                        value: "fixed",
                        label: "یک عدد ثابت",
                        hint: "عدد زیر، برای همهٔ سبدها.",
                      },
                    ]}
                  />,
                )}
                {text("cheque.single_max_mode") === "fixed" &&
                  item(
                    "cheque.single_max_days",
                    "حداکثر روز هر چک",
                    "از امروز شمرده می‌شود.",
                    <NumberControl
                      label="حداکثر روز"
                      value={num("cheque.single_max_days")}
                      step={15}
                      unit="روز"
                      onChange={(v) =>
                        set("cheque.single_max_days", Math.max(1, Math.min(365, v)))
                      }
                    />,
                  )}
                {item(
                  "cheque.due_soon_days",
                  "کار باز شدن چک",
                  "چک نقدنشده از چند روز مانده به سررسید در «کار باز روی میز» داشبورد شمرده شود. چکِ سررسیدگذشته همیشه شمرده می‌شود.",
                  <NumberControl
                    label="روز مانده به سررسید"
                    value={num("cheque.due_soon_days")}
                    unit="روز"
                    onChange={(v) =>
                      set("cheque.due_soon_days", Math.max(0, Math.min(90, v)))
                    }
                  />,
                )}
                {item(
                  "cheque.max_count",
                  "حداکثر تعداد چک",
                  "صفر یعنی بدون محدودیت.",
                  <NumberControl
                    label="حداکثر تعداد"
                    value={num("cheque.max_count")}
                    unit="چک"
                    onChange={(v) => set("cheque.max_count", v)}
                  />,
                )}
                {item(
                  "cheque.min_amount_rial",
                  "حداقل مبلغ هر چک",
                  "صفر یعنی بدون محدودیت.",
                  <NumberControl
                    label="حداقل مبلغ"
                    value={num("cheque.min_amount_rial")}
                    scale={10}
                    step={1_000_000}
                    unit="تومان"
                    money
                    onChange={(v) => set("cheque.min_amount_rial", v)}
                  />,
                )}
              </SettingCard>

              <SettingCard
                icon={<IconStar />}
                title="نمایش قیمت چکی"
                description="قیمت چکی در فهرست‌ها، «لیست کالا» و صفحهٔ کالا. این تنظیم فقط دیدن قیمت را عوض می‌کند؛ خرید چکی همیشه فقط برای مشتریِ مجاز (گروه دارای چک و بدون چک برگشتی) فعال است."
              >
                {item(
                  "cheque.price_visibility",
                  "چه کسی قیمت چکی را ببیند",
                  "نشان «چک» روی کالاها در هر حالت برای همه می‌آید.",
                  <ChoiceCards
                    label="نمایش قیمت چکی"
                    columns={3}
                    value={
                      (["public", "login", "eligible"].includes(
                        text("cheque.price_visibility"),
                      )
                        ? text("cheque.price_visibility")
                        : "public") as "public" | "login" | "eligible"
                    }
                    onChange={(v) => set("cheque.price_visibility", v)}
                    choices={[
                      { value: "public", label: "همه", hint: "حتی مهمان (پیشنهادی)" },
                      {
                        value: "login",
                        label: "هر مشتری واردشده",
                        hint: "مهمان نمی‌بیند",
                      },
                      {
                        value: "eligible",
                        label: "فقط مجاز به خرید چکی",
                        hint: "محدودترین",
                      },
                    ]}
                  />,
                )}
              </SettingCard>

              <SettingCard
                icon={<IconStar />}
                title="تأیید چک"
                description="هر چک سه مرحله دارد: تأیید مبلغ و تاریخ، تأیید صیادی (دسترسی جدای «تأیید صیادی چک»)، و دریافت اصل چک. نام تأییدکنندهٔ هر مرحله ثبت می‌شود."
              >
                {item(
                  "cheque.approve_at",
                  "سفارش از کی وارد مراحل پردازش شود",
                  "چک از این مرحله «پرداخت تأییدشده» حساب می‌شود.",
                  <ChoiceCards
                    label="مرحلهٔ تأیید"
                    columns={3}
                    value={
                      (["terms", "sayad", "received"].includes(text("cheque.approve_at"))
                        ? text("cheque.approve_at")
                        : "sayad") as "terms" | "sayad" | "received"
                    }
                    onChange={(v) => set("cheque.approve_at", v)}
                    choices={[
                      { value: "terms", label: "تأیید مبلغ و تاریخ", hint: "سریع‌ترین" },
                      { value: "sayad", label: "تأیید صیادی", hint: "پیشنهادی" },
                      { value: "received", label: "دریافت اصل چک", hint: "محتاط‌ترین" },
                    ]}
                  />,
                )}
              </SettingCard>
            </>
          )}

          {section === "loyalty" && (
            <>
              <LoyaltyPreview
                perMillion={num("loyalty.points_per_million_rial")}
                penalty={num("loyalty.penalty_points_per_day")}
              />

              <SettingCard
                icon={<IconStar />}
                title="امتیاز خرید"
                description="امتیاز سطح مشتری و سقف خرید چکی‌اش را تعیین می‌کند."
              >
                {item(
                  "loyalty.points_per_million_rial",
                  "امتیاز هر یک میلیون ریال خرید",
                  "بعد از تسویهٔ کامل سفارش داده می‌شود؛ کسرش گرد به پایین. صفر یعنی امتیازدهی خاموش.",
                  <NumberControl
                    label="امتیاز هر میلیون ریال"
                    value={num("loyalty.points_per_million_rial")}
                    unit="امتیاز"
                    onChange={(v) => set("loyalty.points_per_million_rial", v)}
                  />,
                )}
                {item(
                  "loyalty.penalty_points_per_day",
                  "جریمهٔ روزانهٔ چک برگشتی",
                  "از روز برگشت چک تا تسویهٔ بدهی، هر روز این‌قدر امتیاز کم می‌شود. صفر یعنی خاموش.",
                  <NumberControl
                    label="جریمهٔ روزانه"
                    value={num("loyalty.penalty_points_per_day")}
                    unit="امتیاز در روز"
                    onChange={(v) => set("loyalty.penalty_points_per_day", v)}
                  />,
                )}
              </SettingCard>
            </>
          )}

          {section === "catalog" && (
            <>
              <SettingCard
                icon={<IconBox />}
                title="کالای تازه"
                description="کالایی که از این به بعد ساخته شود این مقدارها را می‌گیرد؛ هر کالا را بعداً جدا هم می‌شود عوض کرد."
              >
                {item(
                  "catalog.default_out_of_stock_behavior",
                  "وقتی موجودی تمام شد",
                  undefined,
                  <ChoiceCards
                    label="رفتار در ناموجودی"
                    value={text("catalog.default_out_of_stock_behavior")}
                    onChange={(v) => set("catalog.default_out_of_stock_behavior", v)}
                    choices={[
                      {
                        value: "show_label",
                        label: "با برچسب «ناموجود» بماند",
                        hint: "مشتری کالا را می‌بیند ولی نمی‌تواند بخرد.",
                        icon: <IconTag />,
                      },
                      {
                        value: "hide",
                        label: "از فروشگاه پنهان شود",
                        hint: "تا موجودی برگردد، در فهرست‌ها نیست.",
                        icon: <IconClose />,
                      },
                    ]}
                  />,
                  true,
                )}
                {item(
                  "catalog.default_low_stock_threshold",
                  "آستانهٔ هشدار کمبود",
                  "موجودی که از این کمتر شود، در داشبورد هشدار می‌گیرد. صفر یعنی بی‌هشدار.",
                  <NumberControl
                    label="آستانهٔ کمبود"
                    value={num("catalog.default_low_stock_threshold")}
                    unit="عدد"
                    onChange={(v) => set("catalog.default_low_stock_threshold", v)}
                  />,
                )}
              </SettingCard>

              <SettingCard
                icon={<IconGrid />}
                title="انبار و سهمیه"
                description="موجودی چند مالک و سقف خرید ماهانه."
              >
                {item(
                  "inventory.default_allocation_strategy",
                  "روش کسر موجودی بین مالک‌ها",
                  "کالای تازه همین روش را می‌گیرد؛ روش هر کالا از ویرایش گروهی محصول‌ها عوض می‌شود.",
                  <ChoiceCards
                    label="روش کسر موجودی"
                    columns={4}
                    value={text("inventory.default_allocation_strategy")}
                    onChange={(v) => set("inventory.default_allocation_strategy", v)}
                    choices={[
                      {
                        value: "equal_round_robin",
                        label: "مساوی با چرخش",
                        hint: "به نوبت از هر مالک",
                      },
                      {
                        value: "proportional_to_stock",
                        label: "به نسبت موجودی",
                        hint: "هر کس بیشتر دارد، بیشتر",
                      },
                      { value: "priority", label: "اولویت‌دار", hint: "اول مالک اول" },
                      {
                        value: "first_in_first_out",
                        label: "اول‌ورود (FIFO)",
                        hint: "قدیمی‌ترین ورودی اول",
                      },
                    ]}
                  />,
                  true,
                )}
                {item(
                  "limits.count_package_components",
                  "اجزای پکیج در سقف خرید شمرده شوند",
                  "روشن: خرید یک پکیج، سهمیهٔ ماهانهٔ محصولات داخلش را هم مصرف می‌کند.",
                  <Toggle
                    label="شمردن اجزای پکیج"
                    checked={values["limits.count_package_components"] === true}
                    onChange={(v) => set("limits.count_package_components", v)}
                  />,
                )}
              </SettingCard>
            </>
          )}

          {section === "post" && (
            <>
              <PostLogoCard path={String(initial["post.logo_path"] ?? "")} />

              <SettingCard
                icon={<IconReceipt />}
                title="فرستنده روی برچسب"
                description="روی برچسب «خروجی پست» چاپ می‌شوند. نام، آدرس و تلفنِ خالی، مقدار «فروشگاه و برند» را می‌گیرند؛ روش حمل و نقلِ خالی یعنی «پست»."
              >
                {(
                  [
                    ["post.sender_name", "نام فرستنده", false, "rtl"],
                    ["post.sender_address", "آدرس فرستنده", true, "rtl"],
                    ["post.sender_phone", "تلفن فرستنده", false, "ltr"],
                    ["post.sender_postal_code", "کد پستی", false, "ltr"],
                    ["post.sender_national_id", "کد ملی فرستنده", false, "ltr"],
                    ["post.sender_website", "وب‌سایت", false, "ltr"],
                    ["post.shipping_method", "روش حمل و نقل", false, "rtl"],
                  ] as const
                ).map(([key, label, long, dir]) =>
                  item(
                    key,
                    label,
                    undefined,
                    <TextControl
                      label={label}
                      long={long}
                      dir={dir}
                      value={text(key)}
                      onChange={(v) => set(key, v)}
                    />,
                  ),
                )}
              </SettingCard>
            </>
          )}

          {section === "invoice" && (
            <>
              <ImageUploadCard
                path={String(initial["post.logo_path"] ?? "")}
                title="لوگوی فاکتور"
                description="همان لوگوی برچسب پست است و کنار نام فروشگاه، بالای فاکتور چاپ می‌شود؛ در قاب ۳۸ در ۱۶ میلی‌متر (در خروجی گروهی ۲۶ در ۱۱) و با حفظ نسبت. برای تغییر، از بخش «برچسب پست» لوگو را عوض کنید."
                alt="لوگوی فاکتور"
                emptyLabel="بدون لوگو"
                readOnly
              />

              <StampCard path={String(initial["invoice.stamp_path"] ?? "")} />

              <SettingCard
                icon={<IconReceipt />}
                title="متن پایین فاکتور"
                description="زیر جدول جمع‌ها و بالای محل مهر و امضا چاپ می‌شود؛ مثلاً شرایط مرجوعی و گارانتی."
              >
                {item(
                  "invoice.footer_note",
                  "توضیحات فاکتور",
                  "حداکثر ۵۰۰ نویسه.",
                  <TextControl
                    label="توضیحات فاکتور"
                    long
                    value={text("invoice.footer_note")}
                    onChange={(v) => set("invoice.footer_note", v)}
                  />,
                )}
              </SettingCard>

              <Alert tone="info">
                آدرس سایت و کد پستی در بخش «فروشگاه و برند» و حساب بانکی (شماره حساب و
                شبا) در بخش «پرداخت» وارد می‌شوند؛ هر دو روی فاکتور می‌آیند. اطلاعات واریز
                فقط روی پیش‌فاکتور چاپ می‌شود.
              </Alert>
            </>
          )}

          {section === "pages" && (
            <SettingCard
              icon={<IconInfo />}
              title="صفحه‌های اطلاعاتی"
              description="هر صفحه یک متن نمونه دارد؛ ویرایشش کنید. عکس و عنوان آیکون‌دار با دکمه‌های بالای کادر اضافه می‌شوند. صفحه‌ای که خالی ذخیره شود در سایت نشان داده نمی‌شود."
            >
              {item(
                "pages.about",
                "درباره ما",
                "معرفی فروشگاه.",
                <PageTextEditor
                  label="درباره ما"
                  maxLength={20000}
                  value={text("pages.about")}
                  onChange={(v) => set("pages.about", v)}
                />,
                true,
              )}
              {item(
                "pages.contact",
                "تماس با ما",
                "تلفن، ایمیل و نشانی خودکار می‌آیند؛ اینجا فقط متن اضافه، مثل ساعت کاری.",
                <PageTextEditor
                  label="تماس با ما"
                  maxLength={20000}
                  value={text("pages.contact")}
                  onChange={(v) => set("pages.contact", v)}
                />,
                true,
              )}
              {item(
                "pages.faq",
                "پرسش‌های پرتکرار",
                "هر پرسش یک خط «## پرسش» و جوابش زیر آن.",
                <PageTextEditor
                  label="پرسش‌های پرتکرار"
                  maxLength={20000}
                  accordion
                  value={text("pages.faq")}
                  onChange={(v) => set("pages.faq", v)}
                />,
                true,
              )}
              {item(
                "pages.terms",
                "قوانین و شرایط",
                "شرایط خرید، ارسال و پرداخت.",
                <PageTextEditor
                  label="قوانین و شرایط"
                  maxLength={20000}
                  value={text("pages.terms")}
                  onChange={(v) => set("pages.terms", v)}
                />,
                true,
              )}
              {item(
                "pages.returns",
                "شرایط مرجوعی",
                "مهلت و شرایط برگشت کالا.",
                <PageTextEditor
                  label="شرایط مرجوعی"
                  maxLength={20000}
                  value={text("pages.returns")}
                  onChange={(v) => set("pages.returns", v)}
                />,
                true,
              )}
              {item(
                "pages.privacy",
                "حریم خصوصی",
                "چه اطلاعاتی از مشتری نگه داشته می‌شود و برای چه.",
                <PageTextEditor
                  label="حریم خصوصی"
                  maxLength={20000}
                  value={text("pages.privacy")}
                  onChange={(v) => set("pages.privacy", v)}
                />,
                true,
              )}
            </SettingCard>
          )}

          {section === "other" && (
            <SettingCard
              icon={<IconGrid />}
              title="سایر تنظیم‌ها"
              description="تنظیم‌هایی که هنوز در بخش مشخصی نیستند."
            >
              {otherKeys.map((key) => {
                const value = values[key];

                return item(
                  key,
                  key,
                  undefined,
                  typeof value === "boolean" ? (
                    <Toggle label={key} checked={value} onChange={(v) => set(key, v)} />
                  ) : typeof value === "number" ? (
                    <NumberControl
                      label={key}
                      value={value}
                      onChange={(v) => set(key, v)}
                    />
                  ) : (
                    <TextControl
                      label={key}
                      value={text(key)}
                      onChange={(v) => set(key, v)}
                    />
                  ),
                );
              })}
            </SettingCard>
          )}
        </div>
      </div>

      <SaveBar
        count={changedKeys.length}
        saving={save.isPending}
        saved={save.isSuccess && !dirty}
        blocked={cardInvalid || themeInvalid}
        onReset={() => setValues(initial)}
        onSave={() => save.mutate(withoutUnsaved(values))}
      />
    </div>
  );
}

/* ─── منوی بخش‌ها ────────────────────────────────────────────────── */

/** پیش‌نمایش طرح پیش‌فرض: یک کالای ۱۰ میلیون تومانی در چند مدت. */
function ChequeDefaultPreview({
  monthlyBp,
  maxDays,
}: {
  monthlyBp: number;
  maxDays: number;
}) {
  const cashToman = 10_000_000;
  const days = [30, 60, 90, 120, 180]
    .filter((d) => d < maxDays)
    .concat(maxDays)
    .slice(-4);

  return (
    <div
      className="cheque-panel ring-brand-line/60 grid gap-2 rounded-3xl p-4 ring-1 max-sm:!grid-cols-2"
      style={{ gridTemplateColumns: `repeat(${days.length}, minmax(0, 1fr))` }}
    >
      {days.map((d, index) => {
        const percent = ((monthlyBp / 100) * d) / 30;
        const price = Math.round(cashToman * (1 + percent / 100));
        return (
          <div
            key={d}
            className="cheque-pop bg-surface/80 rounded-2xl p-3 text-center"
            style={{ animationDelay: `${index * 70}ms` }}
          >
            <p className="text-ink-muted text-[11px]">{toPersianDigits(d)} روز</p>
            <p className="text-brand-deep mt-1 text-lg font-black">
              +{toPersianDigits(Math.round(percent * 10) / 10).replace(".", "٫")}٪
            </p>
            <p className="text-ink-muted text-[11px]">
              ۱۰ میلیون ← {toPersianDigits(price.toLocaleString("en-US"))}
            </p>
          </div>
        );
      })}
    </div>
  );
}

function SectionNav({
  sections,
  active,
  dirty,
  onPick,
}: {
  sections: { id: SectionId; label: string; hint: string; icon: ReactNode }[];
  active: SectionId;
  dirty: Set<string>;
  onPick: (id: SectionId) => void;
}) {
  return (
    <nav
      aria-label="بخش‌های تنظیمات"
      className="admin-card no-scrollbar sticky top-2 z-20 flex gap-1 overflow-x-auto p-1.5 shadow-sm"
    >
      {sections.map((one) => {
        const on = one.id === active;

        return (
          <button
            key={one.id}
            type="button"
            aria-current={on ? "page" : undefined}
            onClick={(event) => {
              onPick(one.id);
              // زبانهٔ انتخاب‌شده روی گوشی که فهرست اسکرول می‌خورد، وسط بیاید.
              event.currentTarget.scrollIntoView({
                behavior: "smooth",
                block: "nearest",
                inline: "center",
              });
            }}
            title={one.hint}
            className={cn(
              "group relative flex shrink-0 items-center gap-2 rounded-3xl py-1.5 ps-1.5 pe-3 text-start transition duration-(--motion-hover) xl:flex-1 xl:justify-center",
              on ? "bg-surface shadow-md" : "hover:bg-surface/60",
            )}
          >
            <span
              className={cn(
                "grid size-8 shrink-0 place-items-center rounded-2xl transition duration-(--motion-hover) [&>svg]:size-[1.05rem]",
                on
                  ? "bg-brand scale-105 text-white"
                  : "bg-page-tint text-ink-muted group-hover:text-ink",
              )}
            >
              {one.icon}
            </span>
            <span className="text-[13px] font-medium whitespace-nowrap">{one.label}</span>
            {dirty.has(one.id) && (
              <span
                aria-label="تغییر ذخیره‌نشده"
                className="bg-brand ring-surface absolute start-1.5 top-1.5 size-2.5 rounded-full ring-2"
              />
            )}
          </button>
        );
      })}
    </nav>
  );
}

/* ─── نوار ذخیره ─────────────────────────────────────────────────── */

/**
 * نوار شناور پایین صفحه: فقط وقتی چیزی عوض شده بالا می‌آید، و بعد از
 * ذخیره یک لحظه «ذخیره شد» را نشان می‌دهد و پایین می‌رود.
 */
function SaveBar({
  count,
  saving,
  saved,
  blocked,
  onReset,
  onSave,
}: {
  count: number;
  saving: boolean;
  saved: boolean;
  blocked: boolean;
  onReset: () => void;
  onSave: () => void;
}) {
  const shown = count > 0 || saving;
  const mounted = useHydrated();

  /*
   | با Portal به `body`: قاب محتوای پنل `transform` دارد و `fixed`
   | داخلش نسبت به همان قاب می‌نشیند، نه نمایشگر — نوار ته محتوا گیر
   | می‌کرد و تا اسکرول به پایین دیده نمی‌شد.
   */
  if (!mounted) return null;

  return createPortal(
    <>
      <div
        aria-hidden={!shown}
        className={cn(
          "fixed inset-x-3 bottom-4 z-40 mx-auto max-w-2xl transition duration-(--motion-enter) ease-(--ease-soft) sm:inset-x-6",
          shown
            ? "translate-y-0 opacity-100"
            : "pointer-events-none translate-y-24 opacity-0",
        )}
      >
        <div className="bg-ink flex items-center gap-3 rounded-3xl p-2.5 ps-5 text-white shadow-[0_18px_40px_-12px_rgb(0_0_0/0.55)]">
          <span className="relative flex size-2.5">
            <span className="bg-brand-soft absolute inline-flex size-full animate-ping rounded-full opacity-60" />
            <span className="bg-brand-soft relative inline-flex size-2.5 rounded-full" />
          </span>
          <p className="min-w-0 flex-1 text-sm">
            {toPersianDigits(count)} تغییر ذخیره‌نشده
            {blocked && (
              <span className="mt-0.5 block text-xs text-amber-300">
                یک مقدار نادرست است؛ پیش از ذخیره درستش کنید.
              </span>
            )}
          </p>
          <button
            type="button"
            onClick={onReset}
            disabled={saving}
            className="rounded-2xl px-3 py-2 text-sm text-white/75 transition hover:bg-white/10 hover:text-white"
          >
            لغو تغییرها
          </button>
          {/* روشن، روی نوار تیره؛ دکمهٔ برندی آنجا تیره روی تیره بود. */}
          <Button
            variant="secondary"
            className="text-ink border-transparent font-bold"
            disabled={blocked}
            loading={saving}
            onClick={onSave}
          >
            ذخیرهٔ تغییرها
          </Button>
        </div>
      </div>

      <div
        role="status"
        className={cn(
          "fixed inset-x-0 bottom-6 z-40 flex justify-center transition duration-(--motion-enter) ease-(--ease-soft)",
          saved && !shown
            ? "translate-y-0 opacity-100"
            : "pointer-events-none translate-y-6 opacity-0",
        )}
      >
        {saved && !shown && (
          <span className="drop-in rounded-full bg-emerald-600 px-4 py-2 text-sm font-medium text-white shadow-lg">
            ✓ تنظیمات ذخیره شد
          </span>
        )}
      </div>
    </>,
    document.body,
  );
}

/* ─── پیش‌نمایش‌ها ───────────────────────────────────────────────── */

/** هدر فروشگاه، همان‌طور که مشتری با این نام و رنگ می‌بیند. */
function BrandPreview({
  name,
  tagline,
  phone,
  color,
}: {
  name: string;
  tagline: string;
  phone: string;
  color: string;
}) {
  const palette = shopPalette(HEX_RE.test(color) ? color : DEFAULT_SHOP_COLOR);
  const style = {
    "--brand": palette["--st-brand"],
    "--brand-soft": palette["--st-soft"],
    "--brand-deep": palette["--st-deep"],
    "--st-wash-glow": palette["--st-wash-glow"],
    "--st-wash-end": palette["--st-wash-end"],
  } as CSSProperties;
  const shownName = name.trim() === "" ? "نام فروشگاه" : name;

  return (
    <div className="admin-card p-4">
      <p className="text-ink-muted mb-3 text-xs font-medium">
        پیش‌نمایش هدر فروشگاه روی گوشی
      </p>
      <div className="bg-page mx-auto max-w-sm overflow-hidden rounded-[2rem] border-4 border-[color:var(--admin-ink)]/80 pb-6 shadow-lg">
        <div
          style={style}
          className="brand-wash rounded-b-[1.5rem] px-4 pt-4 pb-3 [--wash-ring:48px]"
        >
          <div className="flex items-center gap-2.5 pb-3">
            <span className="grid size-9 place-items-center rounded-xl bg-white/15 font-bold ring-1 ring-white/20">
              {shownName.slice(0, 1)}
            </span>
            <span className="min-w-0 flex-1">
              <span className="block truncate text-sm font-bold">{shownName}</span>
              {tagline.trim() !== "" && (
                <span className="block truncate text-[10px] text-white/70">
                  {tagline}
                </span>
              )}
            </span>
            {phone.trim() !== "" && (
              <span className="grid size-9 place-items-center rounded-xl bg-white/12">
                <IconPhone className="size-4" />
              </span>
            )}
          </div>
          <div className="bg-surface text-ink-muted rounded-xl px-3 py-2.5 text-xs">
            جستجو در {shownName}…
          </div>
        </div>
        <div className="grid grid-cols-4 gap-2 px-4 pt-4">
          {[0, 1, 2, 3].map((key) => (
            <span key={key} className="bg-page-tint aspect-square rounded-xl" />
          ))}
        </div>
      </div>
    </div>
  );
}

/** کارت بانکی که مشتری می‌بیند. */
function CardPreview({ digits, holder }: { digits: string; holder: string }) {
  const groups = digits.padEnd(16, "•").match(/.{4}/g) ?? [];

  return (
    <div className="admin-card p-4">
      <p className="text-ink-muted mb-3 text-xs font-medium">
        پیش‌نمایش کارت در صفحهٔ پرداخت
      </p>
      <div className="brand-wash relative mx-auto aspect-[1.6/1] max-w-sm rounded-3xl p-6 [--wash-ring:40px]">
        <div className="flex items-start justify-between">
          <span className="text-sm font-bold">کارت به کارت</span>
          <span className="h-7 w-10 rounded-md bg-gradient-to-br from-amber-200 to-amber-400 opacity-90" />
        </div>
        <p
          dir="ltr"
          className="mt-8 flex justify-between text-xl font-bold tracking-widest"
          data-numeric
        >
          {groups.map((group, index) => (
            <span key={index}>{toPersianDigits(group)}</span>
          ))}
        </p>
        <p className="absolute start-6 bottom-5 text-sm text-white/85">
          {holder.trim() === "" ? "نام صاحب کارت" : holder}
        </p>
      </div>
    </div>
  );
}

/** امتیاز به زبان خرید: یک مثال عددی از تنظیم فعلی. */
function LoyaltyPreview({
  perMillion,
  penalty,
}: {
  perMillion: number;
  penalty: number;
}) {
  // ۱۰ میلیون تومان = ۱۰۰ میلیون ریال.
  const sample = perMillion * 100;

  return (
    <div className="admin-card grid gap-3 p-4 sm:grid-cols-2">
      <div className="bg-surface ring-line/60 rounded-3xl p-4 ring-1">
        <p className="text-ink-muted text-xs">مشتری‌ای که ۱۰ میلیون تومان خرید کند</p>
        <p className="mt-2 flex items-baseline gap-1.5">
          <span className="text-brand-fg text-3xl font-bold" data-numeric>
            {toPersianDigits(sample.toLocaleString("en"))}
          </span>
          <span className="text-ink-muted text-sm">امتیاز می‌گیرد</span>
        </p>
      </div>
      <div className="bg-surface ring-line/60 rounded-3xl p-4 ring-1">
        <p className="text-ink-muted text-xs">با یک چک برگشتیِ تسویه‌نشده</p>
        <p className="mt-2 flex items-baseline gap-1.5">
          <span className="text-3xl font-bold text-rose-600" data-numeric>
            {toPersianDigits((penalty * 30).toLocaleString("en"))}
          </span>
          <span className="text-ink-muted text-sm">امتیاز در یک ماه کم می‌شود</span>
        </p>
      </div>
    </div>
  );
}

/* ─── لوگوی پست ─────────────────────────────────────────────────── */

/** لوگوی «خروجی پست»؛ فایل همان لحظه آپلود می‌شود. */
function PostLogoCard({ path }: { path: string }) {
  const upload = useUploadPostLogo();
  const remove = useDeletePostLogo();

  return (
    <ImageUploadCard
      path={path}
      title="لوگوی برچسب پست"
      description="بالای بخش فرستنده روی برچسب «خروجی پست» چاپ می‌شود، در قاب کوچک ۵۰ در ۱۴ میلی‌متر و با حفظ نسبت؛ پس لوگوی افقی (پهن) بزرگ‌تر و خواناتر درمی‌آید تا لوگوی گرد یا مربعی. زمینهٔ سفید یا شفاف بهتر چاپ می‌شود. همان لحظه ذخیره می‌شود. همین لوگو روی فاکتور هم می‌آید."
      alt="لوگوی پست"
      emptyLabel="بدون لوگو"
      chooseLabel="انتخاب لوگو"
      replaceLabel="تعویض لوگو"
      upload={upload}
      remove={remove}
    />
  );
}

/** مهر فروشنده روی فاکتور؛ فایل همان لحظه آپلود می‌شود. */
function StampCard({ path }: { path: string }) {
  const upload = useUploadInvoiceStamp();
  const remove = useDeleteInvoiceStamp();

  return (
    <ImageUploadCard
      path={path}
      title="مهر فروشنده"
      description="در محل «مهر و امضای فروشنده» پایین فاکتور چاپ می‌شود، در قاب ۳۰ در ۲۴ میلی‌متر (در خروجی گروهی ۱۸ در ۱۳) و با حفظ نسبت. تصویر مهر با زمینهٔ شفاف (PNG) بهترین نتیجه را می‌دهد. همان لحظه ذخیره می‌شود."
      alt="مهر فروشنده"
      emptyLabel="بدون مهر"
      chooseLabel="انتخاب مهر"
      replaceLabel="تعویض مهر"
      upload={upload}
      remove={remove}
    />
  );
}

/** کارت آپلود تصویر تنظیمات (لوگو، مهر): پیش‌نمایش، انتخاب، تعویض، حذف. */
function ImageUploadCard({
  path,
  title,
  description,
  alt,
  emptyLabel,
  chooseLabel = "",
  replaceLabel = "",
  upload,
  remove,
  readOnly = false,
}: {
  path: string;
  title: string;
  description: string;
  alt: string;
  emptyLabel: string;
  chooseLabel?: string;
  replaceLabel?: string;
  upload?: {
    isPending: boolean;
    isError: boolean;
    error: unknown;
    mutate: (file: File) => void;
  };
  remove?: { isPending: boolean; isError: boolean; error: unknown; mutate: () => void };
  /** فقط نمایش (مثلاً لوگوی فاکتور که همان لوگوی پست است). */
  readOnly?: boolean;
}) {
  return (
    <SettingCard icon={<IconReceipt />} title={title} description={description}>
      <div className="flex flex-wrap items-center gap-4 p-4">
        {(upload?.isError === true || remove?.isError === true) && (
          <Alert tone="error" className="w-full">
            {errorMessage(upload?.error ?? remove?.error)}
          </Alert>
        )}

        <div className="bg-page-tint grid h-24 w-40 place-items-center overflow-hidden rounded-2xl border border-dashed">
          {path !== "" ? (
            // eslint-disable-next-line @next/next/no-img-element
            <img src={`/files/${path}`} alt={alt} className="max-h-20 object-contain" />
          ) : (
            <span className="text-ink-muted text-xs">{emptyLabel}</span>
          )}
        </div>

        {!readOnly && upload !== undefined && remove !== undefined && (
          <div className="flex gap-2">
            <label className="btn-brand cursor-pointer rounded-2xl px-4 py-2 text-sm font-medium">
              {upload.isPending
                ? "در حال آپلود…"
                : path !== ""
                  ? replaceLabel
                  : chooseLabel}
              <input
                type="file"
                accept="image/png,image/jpeg,image/webp"
                className="sr-only"
                onChange={(event) => {
                  const file = event.target.files?.[0];
                  if (file !== undefined) upload.mutate(file);
                  event.target.value = "";
                }}
              />
            </label>

            {path !== "" && (
              <Button
                variant="ghost"
                loading={remove.isPending}
                onClick={() => remove.mutate()}
              >
                حذف
              </Button>
            )}
          </div>
        )}
      </div>
    </SettingCard>
  );
}

/** لوگو با آپلود عوض می‌شود و کلید قدیمی رنگ کنار رفته؛ فرم این‌ها را نمی‌فرستد. */
function withoutUnsaved(values: Record<string, unknown>): Record<string, unknown> {
  const rest = { ...values };
  for (const key of UNSAVED_KEYS) delete rest[key];
  return rest;
}
