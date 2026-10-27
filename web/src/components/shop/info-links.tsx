import Link from "next/link";

import type { ShopPageLink } from "@/lib/api/shop";
import { cn } from "@/lib/cn";

/**
 * لینک صفحه‌های اطلاعاتی (درباره ما، قوانین، …) در یک ردیف متن کوچک.
 *
 * فقط صفحه‌هایی می‌آیند که ادمین متنشان را نوشته (`brand.pages`)؛ بی‌صفحه
 * چیزی رندر نمی‌شود. ردیف متنی و نه دکمه، تا پابرگ گوشی شلوغ نشود.
 */
/** نام کوتاه برای ردیف تک‌خطی گوشی؛ عنوان کامل در خود صفحه می‌ماند. */
const SHORT: Record<string, string> = {
  about: "درباره ما",
  contact: "تماس",
  faq: "سؤالات",
  terms: "قوانین",
  returns: "مرجوعی",
  privacy: "حریم خصوصی",
};

export function InfoLinks({
  pages,
  className,
  compact = false,
}: {
  pages: ShopPageLink[];
  className?: string;
  /** گوشی: نام کوتاه، ریز و همه در یک خط. */
  compact?: boolean;
}) {
  if (pages.length === 0) return null;

  return (
    <nav aria-label="اطلاعات فروشگاه">
      <ul
        className={
          compact
            ? "flex items-center justify-between gap-2 text-[11px] whitespace-nowrap"
            : "flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs"
        }
      >
        {pages.map((page) => (
          <li key={page.slug}>
            <Link href={`/${page.slug}`} className={cn("transition", className)}>
              {compact ? (SHORT[page.slug] ?? page.title) : page.title}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}
