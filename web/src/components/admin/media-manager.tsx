"use client";

import { useRef, useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  MAX_MEDIA_PER_ITEM,
  useDeleteMedia,
  useMedia,
  useReorderMedia,
  useUpdateMedia,
  useUploadMedia,
  type MediaItem,
  type MediaOwnerType,
} from "@/lib/api/media";
import { cn } from "@/lib/cn";

/**
 * تصویرهای یک کالا: افزودن، انتخاب تصویر اصلی، ترتیب و متن جانشین.
 *
 * **چرا فقط در حالت ویرایش؟** تصویر به یک کالای موجود می‌چسبد و کالای
 * تازه هنوز شناسه ندارد. راه دیگر، نگه داشتن فایل‌ها در مرورگر و فرستادن
 * بعد از ذخیره بود؛ آن یعنی حالتی که اگر ذخیره خطا بدهد، ادمین نمی‌داند
 * تصویرها رفتند یا نه. در عوض اینجا صریح نوشته می‌شود که اول ذخیره کن.
 *
 * **جابجایی با دکمه، نه با کشیدن.** کشیدن و رها کردن روی لمس و با
 * صفحه‌کلید دردسر دارد و این فهرست حداکثر ده عضو است؛ دو دکمه جهت، همان
 * کار را بدون هیچ‌کدام از آن مشکل‌ها انجام می‌دهد. ترتیب در فروشگاه
 * معنا دارد: گالری محصول به همین ترتیب ورق می‌خورد.
 *
 * @see docs/SPEC.md بخش ۴ — docs/DECISIONS.md تصمیم ۶۲
 */
export function MediaManager({
  type,
  itemId,
  title = "تصویرها",
}: {
  type: MediaOwnerType;
  itemId: number | null;
  title?: string;
}) {
  const picker = useRef<HTMLInputElement>(null);

  const media = useMedia(type, itemId);
  const upload = useUploadMedia(type, itemId);
  const update = useUpdateMedia(type, itemId);
  const remove = useDeleteMedia(type, itemId);
  const reorder = useReorderMedia(type, itemId);

  const [dragging, setDragging] = useState(false);

  if (itemId === null) {
    return (
      <section className="space-y-2">
        <Heading title={title} />
        <Alert tone="info">
          تصویر پس از نخستین ذخیره اضافه می‌شود. کالا را ذخیره کنید و دوباره بازش کنید.
        </Alert>
      </section>
    );
  }

  const rows = media.data ?? [];
  const full = rows.length >= MAX_MEDIA_PER_ITEM;
  const busy = upload.isPending || remove.isPending || reorder.isPending;

  const send = (files: FileList | File[] | null) => {
    const picked = Array.from(files ?? []);

    if (picked.length > 0) {
      upload.mutate({ files: picked });
    }
  };

  const move = (index: number, step: -1 | 1) => {
    const next = [...rows];
    const target = index + step;

    if (target < 0 || target >= next.length) return;

    [next[index], next[target]] = [next[target], next[index]];

    reorder.mutate(next.map((row) => row.id));
  };

  const error = upload.error ?? update.error ?? remove.error ?? reorder.error;

  return (
    <section className="space-y-3">
      <Heading title={title} count={rows.length} />

      {error !== null && error !== undefined && (
        <Alert tone="error">{errorMessage(error)}</Alert>
      )}

      {/* کل کادر هم کلیک‌پذیر است و هم فایل رهاشده را می‌گیرد. */}
      <div
        className={cn(
          "rounded-xl border-2 border-dashed p-4 text-center transition",
          dragging ? "border-brand bg-brand/5" : "border-line",
          full && "opacity-60",
        )}
        onDragOver={(event) => {
          event.preventDefault();
          if (!full) setDragging(true);
        }}
        onDragLeave={() => setDragging(false)}
        onDrop={(event) => {
          event.preventDefault();
          setDragging(false);
          if (!full) send(event.dataTransfer.files);
        }}
      >
        <input
          ref={picker}
          type="file"
          accept="image/jpeg,image/png,image/webp"
          multiple
          className="hidden"
          onChange={(event) => {
            send(event.target.files);
            // تا انتخاب دوباره همان فایل هم رویداد بدهد.
            event.target.value = "";
          }}
        />

        <p className="text-ink-soft text-sm">
          {full
            ? `به سقف ${MAX_MEDIA_PER_ITEM} تصویر رسیده‌اید.`
            : "تصویرها را اینجا رها کنید یا از دکمه زیر انتخاب کنید."}
        </p>

        <Button
          variant="secondary"
          size="sm"
          className="mt-3"
          disabled={full}
          loading={upload.isPending}
          onClick={() => picker.current?.click()}
        >
          انتخاب تصویر
        </Button>

        <p className="text-ink-soft mt-2 text-xs">
          JPG و PNG و WebP، هر فایل تا ۵ مگابایت. تصویرهای بزرگ‌تر از ۱۶۰۰ پیکسل خودکار
          کوچک می‌شوند.
        </p>
      </div>

      {media.isLoading ? (
        <LoadingBlock />
      ) : rows.length === 0 ? (
        <p className="text-ink-soft text-sm">هنوز تصویری ندارد.</p>
      ) : (
        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {rows.map((row, index) => (
            <MediaCard
              key={row.id}
              row={row}
              first={index === 0}
              last={index === rows.length - 1}
              busy={busy}
              onPrimary={() => update.mutate({ mediaId: row.id, isPrimary: true })}
              onAlt={(alt) => update.mutate({ mediaId: row.id, alt })}
              onMove={(step) => move(index, step)}
              onRemove={() => remove.mutate(row.id)}
            />
          ))}
        </ul>
      )}
    </section>
  );
}

function Heading({ title, count }: { title: string; count?: number }) {
  return (
    <h3 className="text-sm font-medium">
      {title}
      {count !== undefined && count > 0 && (
        <span className="text-ink-soft ms-2 text-xs font-normal">
          {count} از {MAX_MEDIA_PER_ITEM}
        </span>
      )}
    </h3>
  );
}

function MediaCard({
  row,
  first,
  last,
  busy,
  onPrimary,
  onAlt,
  onMove,
  onRemove,
}: {
  row: MediaItem;
  first: boolean;
  last: boolean;
  busy: boolean;
  onPrimary: () => void;
  onAlt: (alt: string) => void;
  onMove: (step: -1 | 1) => void;
  onRemove: () => void;
}) {
  const [alt, setAlt] = useState(row.alt ?? "");

  return (
    <li
      className={cn(
        "bg-surface overflow-hidden rounded-xl border",
        row.is_primary ? "border-brand ring-brand ring-1" : "border-line",
      )}
    >
      {/* ابعاد از سرور آمده، پس جای تصویر پیش از بارگذاری رزرو می‌شود و
          فهرست هنگام آمدن تصویرها نمی‌پرد. */}
      {/* eslint-disable-next-line @next/next/no-img-element -- تصویرها از
          دیسک API و با Caddy سرو می‌شوند، نه از پوشه public نکست. */}
      <img
        src={row.thumb_url}
        alt={row.alt ?? ""}
        width={row.width ?? undefined}
        height={row.height ?? undefined}
        className="bg-page-tint aspect-square w-full object-contain"
      />

      <div className="space-y-2 p-2">
        <div className="flex items-center justify-between gap-1">
          {row.is_primary ? (
            <span className="bg-brand/10 text-brand rounded-md px-2 py-0.5 text-xs">
              تصویر اصلی
            </span>
          ) : (
            <Button variant="ghost" size="sm" disabled={busy} onClick={onPrimary}>
              اصلی کن
            </Button>
          )}

          <div className="flex items-center gap-1">
            <Button
              variant="ghost"
              size="sm"
              disabled={busy || first}
              aria-label="یک جا جلوتر"
              onClick={() => onMove(-1)}
            >
              →
            </Button>
            <Button
              variant="ghost"
              size="sm"
              disabled={busy || last}
              aria-label="یک جا عقب‌تر"
              onClick={() => onMove(1)}
            >
              ←
            </Button>
            <Button variant="danger" size="sm" disabled={busy} onClick={onRemove}>
              حذف
            </Button>
          </div>
        </div>

        {/* متن جانشین روی blur ذخیره می‌شود، نه با هر حرف. */}
        <input
          className={cn(inputClass, "h-8 text-xs")}
          placeholder="متن جانشین (برای نابینایان و موتور جست‌وجو)"
          value={alt}
          onChange={(event) => setAlt(event.target.value)}
          onBlur={() => {
            if (alt !== (row.alt ?? "")) onAlt(alt);
          }}
        />
      </div>
    </li>
  );
}
