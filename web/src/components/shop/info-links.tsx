import Link from "next/link";

import type { ShopPageLink } from "@/lib/api/shop";
import { cn } from "@/lib/cn";

/**
 * لینک صفحه‌های اطلاعاتی (درباره ما، قوانین، …) در یک ردیف متن کوچک.
 *
 * فقط صفحه‌هایی می‌آیند که ادمین متنشان را نوشته (`brand.pages`)؛ بی‌صفحه
 * چیزی رندر نمی‌شود. ردیف متنی و نه دکمه، تا پابرگ گوشی شلوغ نشود.
 */
export function InfoLinks({
  pages,
  className,
}: {
  pages: ShopPageLink[];
  className?: string;
}) {
  if (pages.length === 0) return null;

  return (
    <nav aria-label="اطلاعات فروشگاه">
      <ul className="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs">
        {pages.map((page) => (
          <li key={page.slug}>
            <Link href={`/${page.slug}`} className={cn("transition", className)}>
              {page.title}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}
