import Link from "next/link";

/**
 * مسیر صفحه.
 *
 * **آخرین قلم لینک نیست** و `aria-current="page"` می‌گیرد: لینکی که به
 * همین صفحه برگردد، هم بی‌فایده است و هم صفحه‌خوان را گمراه می‌کند.
 *
 * جداکننده یک `›` است با `aria-hidden`: برای چشم لازم است و برای
 * صفحه‌خوان فقط نویز. ساختار `ol` خودش ترتیب را می‌رساند.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
export function Breadcrumbs({ trail }: { trail: { label: string; href?: string }[] }) {
  return (
    <nav aria-label="مسیر صفحه">
      <ol className="text-ink-muted flex flex-wrap items-center gap-1 text-xs">
        {trail.map((step, index) => (
          <li key={`${step.label}-${index}`} className="flex items-center gap-1">
            {index > 0 && (
              <span aria-hidden className="opacity-50">
                ›
              </span>
            )}

            {step.href === undefined ? (
              <span aria-current="page" className="text-ink font-medium">
                {step.label}
              </span>
            ) : (
              <Link href={step.href} className="hover:text-brand-fg transition">
                {step.label}
              </Link>
            )}
          </li>
        ))}
      </ol>
    </nav>
  );
}
