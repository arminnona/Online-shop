import Link from "next/link";

import { InfoLinks } from "@/components/shop/info-links";
import { SiteMark } from "@/components/shop/site-mark";
import { IconPhone, IconPin } from "@/components/shop/icons";
import type { ShopPageLink } from "@/lib/api/shop";
import { toPersianDigits } from "@/lib/format";
import { todayJalali } from "@/lib/jalali";

/**
 * پابرگ روی گوشی.
 *
 * پابرگ دسکتاپ چهار ستون است که روی گوشی زیر هم، یک صفحهٔ کامل
 * اسکرول می‌شد — برای فهرستی از لینک که بیشترش در نوار پایین و منوی
 * دسته‌ها هم هست. اینجا فقط چیزی می‌ماند که جای دیگری نیست: تماس،
 * نشانی، چهار لینک حساب، و صفحه‌های اطلاعاتی در یک ردیف متن کوچک.
 * «خرید اعتباری» و «لیست قیمت» در نوار پایین‌اند و دسته‌ها و برندها در منو.
 */
export function MobileFooter({
  name,
  logoUrl,
  phone,
  address,
  pages,
}: {
  name: string;
  logoUrl: string | null;
  phone: string | null;
  address: string | null;
  pages: ShopPageLink[];
}) {
  const links = [
    { href: "/account/orders", label: "پیگیری سفارش" },
    { href: "/account/cheques", label: "چک‌های من" },
    { href: "/account/credit", label: "اعتبار هدیه" },
    { href: "/account/tickets", label: "پشتیبانی" },
  ];

  return (
    <footer className="px-4 pt-10 pb-28 lg:hidden">
      <div className="brand-wash space-y-5 rounded-[1.75rem] p-5 [--wash-ring:64px]">
        <div className="flex items-center gap-2.5">
          <SiteMark
            name={name}
            logoUrl={logoUrl}
            boxClassName="grid size-10 place-items-center rounded-2xl bg-white/15 font-bold ring-1 ring-white/20"
          />
          <div className="min-w-0">
            <p className="truncate font-bold">{name}</p>
            <p className="text-[11px] text-white/70">عرضه عمده تجهیزات و ملزومات پزشکی</p>
          </div>
        </div>

        {phone !== null && phone !== "" && (
          <a
            href={`tel:${phone}`}
            className="text-brand flex h-12 items-center justify-center gap-2 rounded-2xl bg-white text-sm font-bold transition active:scale-[0.99]"
          >
            <IconPhone className="size-4.5" />
            <span dir="ltr" data-numeric>
              {toPersianDigits(phone)}
            </span>
          </a>
        )}

        {address !== null && address !== "" && (
          <p className="flex items-start gap-2 text-xs leading-6 text-white/75">
            <IconPin className="mt-1 size-4 shrink-0" />
            {address}
          </p>
        )}

        <ul className="grid grid-cols-2 gap-2 border-t border-white/12 pt-4">
          {links.map((link) => (
            <li key={link.href}>
              <Link
                href={link.href}
                className="block rounded-xl bg-white/8 px-3 py-2.5 text-xs font-medium transition active:bg-white/15"
              >
                {link.label}
              </Link>
            </li>
          ))}
        </ul>

        <InfoLinks pages={pages} compact className="text-white/75 active:text-white" />

        <p className="text-center text-[11px] text-white/55">
          © {toPersianDigits(todayJalali().jy)} {name}
        </p>
      </div>
    </footer>
  );
}
