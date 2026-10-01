"use client";

import { Button } from "@/components/ui/button";
import { cn } from "@/lib/cn";

/**
 * «گروه‌های مجاز برای دیدن این کالا».
 *
 * **خالی یعنی همه گروه‌ها**، نه هیچ گروه (SPEC بخش ۴). این تفسیر درست
 * عکس حدس طبیعی است، پس در خود فرم نوشته می‌شود و نه در راهنما: ادمینی
 * که فکر کند کالا را مخفی کرده، کالایی را که باید بفروشد پنهان نگه
 * می‌دارد.
 *
 * چک‌باکس نیست و دکمه است: گروه‌ها کم‌اند (معمولاً سه یا چهار) و انتخاب
 * یک‌کلیکی از فهرست چک‌باکس هم سریع‌تر است و هم در فرم جای کمتری
 * می‌گیرد.
 *
 * @see docs/SPEC.md بخش ۴ و ۶ — docs/DECISIONS.md تصمیم ۶۲
 */
export function VisibleGroups({
  groups,
  selected,
  onChange,
}: {
  groups: { id: number; name: string }[];
  selected: number[];
  onChange: (ids: number[]) => void;
}) {
  if (groups.length === 0) {
    return null;
  }

  const everyone = selected.length === 0;

  const toggle = (id: number) =>
    onChange(
      selected.includes(id) ? selected.filter((one) => one !== id) : [...selected, id],
    );

  return (
    <section className="space-y-2">
      <h3 className="text-sm font-medium">گروه‌های مجاز برای دیدن</h3>

      <div className="flex flex-wrap gap-2">
        <Button
          type="button"
          variant={everyone ? "primary" : "secondary"}
          size="sm"
          onClick={() => onChange([])}
        >
          همه گروه‌ها
        </Button>

        {groups.map((group) => {
          const on = selected.includes(group.id);

          return (
            <Button
              key={group.id}
              type="button"
              variant={on ? "primary" : "secondary"}
              size="sm"
              aria-pressed={on}
              onClick={() => toggle(group.id)}
            >
              {group.name}
            </Button>
          );
        })}
      </div>

      <p className={cn("text-xs", everyone ? "text-ink-soft" : "text-amber-700")}>
        {everyone
          ? "هیچ گروهی انتخاب نشده، یعنی همه گروه‌ها این کالا را می‌بینند."
          : "فقط گروه‌های انتخاب‌شده این کالا را در فروشگاه می‌بینند."}
      </p>
    </section>
  );
}
