"use client";

import { useEffect, useRef, useState, type ReactNode } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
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
 * **دو حالت، یک ظاهر.**
 *
 *   • کالای موجود: هر عمل همان لحظه به سرور می‌رود.
 *   • کالای تازه: تصویرها در مرورگر جمع می‌شوند و فرم پس از ذخیره موفق
 *     یکجا می‌فرستدشان. عکس همان لحظه‌ای دست ادمین است که کالا را ثبت
 *     می‌کند (بازخورد کاربر)؛ مجبور کردنش به «ذخیره کن، ببند، دوباره
 *     بازش کن» کار اضافه است.
 *
 * در حالت تازه، «تصویر اصلی» همان اولی است — همان قاعده‌ای که سرور
 * هنگام آپلود اعمال می‌کند — پس ترتیب، انتخاب تصویر اصلی هم هست.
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
  draft,
  onDraftChange,
  title = "تصویرها",
}: {
  type: MediaOwnerType;
  /** `null` یعنی کالا هنوز ساخته نشده؛ آن وقت `draft` کار می‌کند. */
  itemId: number | null;
  draft: File[];
  onDraftChange: (files: File[]) => void;
  title?: string;
}) {
  if (itemId === null) {
    return <DraftMedia title={title} files={draft} onChange={onDraftChange} />;
  }

  return <SavedMedia type={type} itemId={itemId} title={title} />;
}

/* ─── کالای تازه: فهرست محلی تا لحظه ذخیره ──────────────────────────── */

function DraftMedia({
  title,
  files,
  onChange,
}: {
  title: string;
  files: File[];
  onChange: (files: File[]) => void;
}) {
  const free = MAX_MEDIA_PER_ITEM - files.length;

  const add = (picked: File[]) => onChange([...files, ...picked.slice(0, free)]);

  const move = (index: number, step: -1 | 1) => {
    const next = [...files];
    const target = index + step;

    if (target < 0 || target >= next.length) return;

    [next[index], next[target]] = [next[target], next[index]];
    onChange(next);
  };

  return (
    <section className="space-y-3">
      <Heading title={title} count={files.length} />

      <DropZone full={free <= 0} onFiles={add} />

      {files.length > 0 && (
        <>
          <p className="text-ink-soft text-xs">
            تصویرها پس از ذخیره فرستاده می‌شوند. اولی تصویر اصلی می‌شود.
          </p>

          <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {files.map((file, index) => (
              <DraftCard
                // نام و حجم و زمان، دو فایل جدا را از هم تشخیص می‌دهند.
                key={`${file.name}-${file.size}-${file.lastModified}-${index}`}
                file={file}
                primary={index === 0}
                first={index === 0}
                last={index === files.length - 1}
                onMove={(step) => move(index, step)}
                onRemove={() => onChange(files.filter((_, at) => at !== index))}
              />
            ))}
          </ul>
        </>
      )}
    </section>
  );
}

function DraftCard({
  file,
  primary,
  first,
  last,
  onMove,
  onRemove,
}: {
  file: File;
  primary: boolean;
  first: boolean;
  last: boolean;
  onMove: (step: -1 | 1) => void;
  onRemove: () => void;
}) {
  // آدرس در همان رندر اول ساخته می‌شود تا کارت یک لحظه خالی نباشد، و
  // هنگام برچیده شدن آزاد می‌شود تا فایل در حافظه نماند.
  const [preview] = useState(() => URL.createObjectURL(file));

  useEffect(() => () => URL.revokeObjectURL(preview), [preview]);

  return (
    <Card primary={primary}>
      <Preview src={preview} alt={file.name} />

      <div className="space-y-2 p-2">
        <div className="flex items-center justify-between gap-1">
          {primary ? <PrimaryBadge /> : <span className="text-ink-soft text-xs">—</span>}

          <Arrows
            first={first}
            last={last}
            busy={false}
            onMove={onMove}
            onRemove={onRemove}
          />
        </div>

        <p className="text-ink-soft truncate text-xs" title={file.name}>
          {file.name}
        </p>
      </div>
    </Card>
  );
}

/* ─── کالای موجود: هر عمل همان لحظه ─────────────────────────────────── */

function SavedMedia({
  type,
  itemId,
  title,
}: {
  type: MediaOwnerType;
  itemId: number;
  title: string;
}) {
  const media = useMedia(type, itemId);
  const upload = useUploadMedia(type, itemId);
  const update = useUpdateMedia(type, itemId);
  const remove = useDeleteMedia(type, itemId);
  const reorder = useReorderMedia(type, itemId);
  const [removeId, setRemoveId] = useState<number | null>(null);

  const rows = media.data ?? [];
  const full = rows.length >= MAX_MEDIA_PER_ITEM;
  const busy = upload.isPending || remove.isPending || reorder.isPending;

  const move = (index: number, step: -1 | 1) => {
    const next = [...rows];
    const target = index + step;

    if (target < 0 || target >= next.length) return;

    [next[index], next[target]] = [next[target], next[index]];

    reorder.mutate(next.map((row) => row.id));
  };

  const error = upload.error ?? update.error ?? reorder.error;

  return (
    <section className="space-y-3">
      <Heading title={title} count={rows.length} />

      {error !== null && error !== undefined && (
        <Alert tone="error">{errorMessage(error)}</Alert>
      )}

      <DropZone
        full={full}
        busy={upload.isPending}
        onFiles={(files) => upload.mutate({ files })}
      />

      <ConfirmDialog
        open={removeId !== null}
        title="حذف تصویر"
        description="این تصویر برای همیشه حذف می‌شود."
        confirmLabel="حذف"
        loading={remove.isPending}
        error={remove.error ?? undefined}
        onClose={() => setRemoveId(null)}
        onConfirm={() => {
          if (removeId === null) return;
          remove.mutate(removeId, { onSuccess: () => setRemoveId(null) });
        }}
      />

      {media.isLoading ? (
        <LoadingBlock />
      ) : rows.length === 0 ? (
        <p className="text-ink-soft text-sm">هنوز تصویری ندارد.</p>
      ) : (
        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {rows.map((row, index) => (
            <SavedCard
              key={row.id}
              row={row}
              first={index === 0}
              last={index === rows.length - 1}
              busy={busy}
              onPrimary={() => update.mutate({ mediaId: row.id, isPrimary: true })}
              onAlt={(alt) => update.mutate({ mediaId: row.id, alt })}
              onMove={(step) => move(index, step)}
              onRemove={() => setRemoveId(row.id)}
            />
          ))}
        </ul>
      )}
    </section>
  );
}

function SavedCard({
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
    <Card primary={row.is_primary}>
      <Preview
        src={row.thumb_url}
        alt={row.alt ?? ""}
        width={row.width}
        height={row.height}
      />

      <div className="space-y-2 p-2">
        <div className="flex items-center justify-between gap-1">
          {row.is_primary ? (
            <PrimaryBadge />
          ) : (
            <Button variant="ghost" size="sm" disabled={busy} onClick={onPrimary}>
              اصلی کن
            </Button>
          )}

          <Arrows
            first={first}
            last={last}
            busy={busy}
            onMove={onMove}
            onRemove={onRemove}
          />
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
    </Card>
  );
}

/* ─── تکه‌های مشترک دو حالت ──────────────────────────────────────────── */

function DropZone({
  full,
  busy = false,
  onFiles,
}: {
  full: boolean;
  busy?: boolean;
  onFiles: (files: File[]) => void;
}) {
  const picker = useRef<HTMLInputElement>(null);
  const [dragging, setDragging] = useState(false);

  const send = (files: FileList | null) => {
    const picked = Array.from(files ?? []);

    if (picked.length > 0) onFiles(picked);
  };

  return (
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
        loading={busy}
        onClick={() => picker.current?.click()}
      >
        انتخاب تصویر
      </Button>

      <p className="text-ink-soft mt-2 text-xs">
        JPG و PNG و WebP، هر فایل تا ۵ مگابایت. تصویرهای بزرگ‌تر از ۱۶۰۰ پیکسل خودکار کوچک
        می‌شوند.
      </p>
    </div>
  );
}

function Card({ primary, children }: { primary: boolean; children: ReactNode }) {
  return (
    <li
      className={cn(
        "bg-surface overflow-hidden rounded-xl border",
        primary ? "border-brand ring-brand ring-1" : "border-line",
      )}
    >
      {children}
    </li>
  );
}

function Preview({
  src,
  alt,
  width,
  height,
}: {
  src: string;
  alt: string;
  width?: number | null;
  height?: number | null;
}) {
  return (
    <>
      {/* ابعاد از سرور آمده، پس جای تصویر پیش از بارگذاری رزرو می‌شود و
          فهرست هنگام آمدن تصویرها نمی‌پرد. */}
      {/* eslint-disable-next-line @next/next/no-img-element -- تصویرها از
          دیسک API و با Caddy سرو می‌شوند، نه از پوشه public نکست. */}
      <img
        src={src}
        alt={alt}
        width={width ?? undefined}
        height={height ?? undefined}
        className="bg-page-tint aspect-square w-full object-contain"
      />
    </>
  );
}

function PrimaryBadge() {
  return (
    <span className="bg-brand/10 text-brand rounded-md px-2 py-0.5 text-xs">
      تصویر اصلی
    </span>
  );
}

function Arrows({
  first,
  last,
  busy,
  onMove,
  onRemove,
}: {
  first: boolean;
  last: boolean;
  busy: boolean;
  onMove: (step: -1 | 1) => void;
  onRemove: () => void;
}) {
  return (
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
