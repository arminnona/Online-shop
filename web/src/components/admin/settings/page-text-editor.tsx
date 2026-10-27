"use client";

import { useRef, useState } from "react";

import {
  PAGE_ICONS,
  PageContent,
  type PageIconName,
} from "@/components/shop/page-content";
import { Alert } from "@/components/ui/alert";
import { errorMessage } from "@/lib/api/errors";
import { useUploadPageImage } from "@/lib/api/pricing";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";

/**
 * ویرایشگر متن یک صفحهٔ اطلاعاتی: کادر متن، دکمهٔ «افزودن عکس»، دکمه‌های
 * عنوان با آیکون و پیش‌نمایش همان شکلی که در سایت دیده می‌شود.
 *
 * عکس آپلود می‌شود و سطر `![توضیح](مسیر)` جای مکان‌نما می‌نشیند؛ آیکون هم
 * سطر `## [نام] عنوان` می‌سازد. قالب کامل در `PageContent`.
 */
export function PageTextEditor({
  label,
  value,
  onChange,
  maxLength,
  accordion = false,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  maxLength: number;
  accordion?: boolean;
}) {
  const area = useRef<HTMLTextAreaElement>(null);
  const [preview, setPreview] = useState(false);
  const upload = useUploadPageImage();

  /** متن را سر یک سطر تازه، جای مکان‌نما می‌گذارد. */
  const insert = (snippet: string) => {
    const at = area.current?.selectionStart ?? value.length;
    const before = value.slice(0, at);
    const after = value.slice(at);
    const lead =
      before === "" || before.endsWith("\n\n")
        ? ""
        : before.endsWith("\n")
          ? "\n"
          : "\n\n";
    const next = `${before}${lead}${snippet}\n\n${after.replace(/^\n+/, "")}`;

    onChange(next);
    setPreview(false);
    requestAnimationFrame(() => {
      const caret = before.length + lead.length + snippet.length;
      area.current?.focus();
      area.current?.setSelectionRange(caret, caret);
    });
  };

  return (
    <div className="w-full max-w-3xl space-y-2">
      <div className="flex flex-wrap items-center gap-2">
        <label
          className={cn(
            "btn-brand cursor-pointer rounded-xl px-3 py-1.5 text-xs font-medium",
            upload.isPending && "pointer-events-none opacity-60",
          )}
        >
          {upload.isPending ? "در حال آپلود…" : "افزودن عکس"}
          <input
            type="file"
            accept="image/png,image/jpeg,image/webp"
            className="sr-only"
            onChange={(event) => {
              const file = event.target.files?.[0];
              event.target.value = "";
              if (file === undefined) return;
              upload.mutate(file, {
                onSuccess: (data) =>
                  insert(`![${file.name.replace(/\.[^.]+$/, "")}](${data.path})`),
              });
            }}
          />
        </label>

        <button
          type="button"
          onClick={() => setPreview((on) => !on)}
          className="border-line hover:bg-brand-tint rounded-xl border px-3 py-1.5 text-xs font-medium"
        >
          {preview ? "ویرایش متن" : "پیش‌نمایش"}
        </button>
      </div>

      {upload.isError && <Alert tone="error">{errorMessage(upload.error)}</Alert>}

      {preview ? (
        <div className="bg-page-tint rounded-2xl border p-3">
          <PageContent
            body={value}
            accordion={accordion}
            hero={{ title: label, icon: null }}
          />
        </div>
      ) : (
        <>
          <textarea
            ref={area}
            aria-label={label}
            rows={14}
            dir="rtl"
            maxLength={maxLength}
            value={value}
            onChange={(event) => onChange(event.target.value)}
            className="border-line bg-surface focus:border-brand w-full rounded-2xl border p-3 text-sm leading-7 outline-none"
          />

          <div className="flex flex-wrap items-center gap-1.5">
            <span className="text-ink-muted text-xs">عنوان با آیکون:</span>
            {(Object.keys(PAGE_ICONS) as PageIconName[]).map((name) => {
              const Icon = PAGE_ICONS[name].icon;
              return (
                <button
                  key={name}
                  type="button"
                  title={PAGE_ICONS[name].label}
                  aria-label={`عنوان با آیکون ${PAGE_ICONS[name].label}`}
                  onClick={() => insert(`## [${name}] عنوان`)}
                  className="border-line text-brand hover:bg-brand-tint flex size-8 items-center justify-center rounded-lg border"
                >
                  <Icon className="size-4" />
                </button>
              );
            })}
          </div>

          <p className="text-ink-muted flex flex-wrap justify-between gap-2 text-xs leading-6">
            <span>
              خط خالی = پاراگراف تازه · «- » اول خط = فهرست · **متن** = پررنگ · متنِ پیش
              از اولین عنوان در بالای صفحه می‌آید.
            </span>
            <span data-numeric>
              {toPersianDigits(value.length)}/{toPersianDigits(maxLength)}
            </span>
          </p>
        </>
      )}
    </div>
  );
}
