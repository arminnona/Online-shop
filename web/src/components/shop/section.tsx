import Link from "next/link";
import type { ReactNode } from "react";

import { IconArrowLeft } from "@/components/shop/icons";
import { cn } from "@/lib/cn";

/**
 * سرتیتر بخش‌های فروشگاه.
 *
 * هر بخش یک **نشان رنگی**، یک عنوان، یک توضیح اختیاری و یک لینک «دیدن
 * همه» دارد. یکدست بودنشان مهم‌تر از زیبایی تک‌تکشان است: صفحه اصلی شش
 * بخش پشت هم دارد و اگر هر کدام شکل خودش را داشته باشد، چشم مرز بخش‌ها
 * را گم می‌کند.
 *
 * عنوان `h2` است و نه یک div با فونت بزرگ: فهرست سرفصل‌های صفحه برای
 * صفحه‌خوان همین است.
 *
 * @see docs/SPEC.md بخش ۱۸ و ۲۰
 */
export function SectionHeader({
  title,
  hint,
  icon,
  href,
  hrefLabel = "دیدن همه",
  tone = "brand",
}: {
  title: string;
  hint?: string | null;
  icon?: ReactNode;
  href?: string;
  hrefLabel?: string;
  tone?: "brand" | "rose" | "amber";
}) {
  const tones = {
    brand: "bg-brand-tint-2 text-brand-fg",
    rose: "bg-rose-500/12 text-rose-600 dark:text-rose-400",
    amber: "bg-amber-500/12 text-amber-700 dark:text-amber-400",
  } as const;

  return (
    <div className="flex flex-wrap items-center gap-3">
      <span
        aria-hidden
        className="from-brand to-brand-soft h-7 w-1 shrink-0 rounded-full bg-gradient-to-b"
      />
      {icon !== undefined && (
        <span
          className={cn(
            "grid size-10 shrink-0 place-items-center rounded-2xl",
            tones[tone],
          )}
        >
          {icon}
        </span>
      )}

      <div className="min-w-0 flex-1">
        <h2 className="text-lg leading-6 font-bold">{title}</h2>
        {hint !== null && hint !== undefined && hint !== "" && (
          <p className="text-ink-muted mt-0.5 text-xs">{hint}</p>
        )}
      </div>

      {href !== undefined && (
        <Link
          href={href}
          className="text-brand-fg hover:bg-brand-tint flex shrink-0 items-center gap-1 rounded-xl px-2.5 py-1.5 text-xs font-medium transition"
        >
          {hrefLabel}
          <IconArrowLeft className="size-3.5" />
        </Link>
      )}
    </div>
  );
}

/**
 * ریل افقی.
 *
 * برای ردیف‌هایی که «نمونه‌ای از» یک فهرست بلندترند — دسته‌ها،
 * پیشنهادها. روی گوشی یک ردیف می‌ماند و ارتفاع صفحه را نمی‌خورد، و
 * کارتِ نیمه‌دیده لبه، خودش می‌گوید ادامه دارد.
 *
 * منفی کردن حاشیه و برگرداندنش با padding عمدی است: کارت اول باید با
 * لبه متن هم‌تراز باشد ولی اسکرول باید تا لبه **صفحه** برود، وگرنه روی
 * گوشی یک نوار بی‌استفاده دو طرف می‌ماند.
 */
export function Rail({
  children,
  className,
}: {
  children: ReactNode;
  className?: string;
}) {
  return (
    <div className={cn("rail -mx-4 px-4", className)} role="list">
      {children}
    </div>
  );
}
