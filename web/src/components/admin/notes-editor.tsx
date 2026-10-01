"use client";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { fieldError } from "@/lib/api/errors";

/** یک یادداشت آزاد: عنوانی که ادمین خودش می‌نویسد و توضیحش. */
export interface ItemNote {
  title: string;
  body: string;
}

/**
 * یادداشت‌های آزاد کالا — به‌جای ستون‌های از پیش تعیین‌شده.
 *
 * پیش از این، فرم محصول ردیف‌های ثابتی برای «کشور سازنده» و «کد IRC» و
 * مانند آن داشت که برای بیشتر کالاها خالی می‌ماندند ولی در هر ثبت یک
 * تصمیم اضافه می‌ساختند. اینجا ادمین با دکمه + هر چه لازم داشت
 * می‌سازد و بس.
 *
 * تفاوتش با «مشخصه‌های دسته»: آن‌ها تعریف‌شده و قابل فیلتر در فروشگاه
 * هستند و همه کالاهای یک دسته دارندشان. این یکی برای چیزی است که فقط
 * همین کالا دارد.
 *
 * @see docs/DECISIONS.md تصمیم ۶۶
 */
export function NotesEditor({
  notes,
  error,
  onChange,
}: {
  notes: ItemNote[];
  error: unknown;
  onChange: (notes: ItemNote[]) => void;
}) {
  const update = (index: number, patch: Partial<ItemNote>) =>
    onChange(notes.map((note, i) => (i === index ? { ...note, ...patch } : note)));

  return (
    <section className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <div className="min-w-0 flex-1">
          <h3 className="text-sm font-medium">توضیحات بیشتر</h3>
          <p className="text-ink-muted text-xs">
            اختیاری. هر چه لازم دارید عنوان بدهید — مثل گارانتی، کشور سازنده یا شرایط
            نگهداری.
          </p>
        </div>

        <Button
          variant="secondary"
          size="sm"
          onClick={() => onChange([...notes, { title: "", body: "" }])}
        >
          + افزودن
        </Button>
      </div>

      {notes.length > 0 && (
        <ul className="space-y-3">
          {notes.map((note, index) => {
            const titleError = fieldError(error, `notes.${index}.title`);
            const bodyError = fieldError(error, `notes.${index}.body`);

            return (
              <li
                key={index}
                className="plain-surface grid gap-2 rounded-xl p-3 sm:grid-cols-[12rem_minmax(0,1fr)_auto]"
              >
                <input
                  className={inputClass}
                  placeholder="عنوان"
                  aria-label={`عنوان یادداشت ${index + 1}`}
                  aria-invalid={titleError !== undefined}
                  value={note.title}
                  onChange={(event) => update(index, { title: event.target.value })}
                />

                <input
                  className={inputClass}
                  placeholder="توضیح"
                  aria-label={`توضیح یادداشت ${index + 1}`}
                  aria-invalid={bodyError !== undefined}
                  value={note.body}
                  onChange={(event) => update(index, { body: event.target.value })}
                />

                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => onChange(notes.filter((_, i) => i !== index))}
                >
                  حذف
                </Button>

                {(titleError ?? bodyError) !== undefined && (
                  <p className="text-xs text-red-700 sm:col-span-3 dark:text-red-300">
                    {titleError ?? bodyError}
                  </p>
                )}
              </li>
            );
          })}
        </ul>
      )}

      {fieldError(error, "notes") !== undefined && (
        <Alert tone="error">{fieldError(error, "notes")}</Alert>
      )}
    </section>
  );
}
