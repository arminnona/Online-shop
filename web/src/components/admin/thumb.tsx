import type { MediaItem } from "@/lib/api/media";

/**
 * بندانگشتی یک ردیف فهرست.
 *
 * ردیف بی‌تصویر یک کادر خالی می‌گیرد و نه هیچ: ستون باید در همه
 * ردیف‌ها یک عرض داشته باشد، وگرنه جدول با آمدن تصویرها جابجا می‌شود.
 * همین کادر خالی هم به ادمین می‌گوید کدام کالا هنوز عکس ندارد.
 *
 * @see docs/SPEC.md بخش ۴
 */
export function Thumb({
  image,
  name,
}: {
  image: MediaItem | null | undefined;
  name: string;
}) {
  if (image === null || image === undefined) {
    return (
      <div className="border-line bg-page-tint text-ink-soft flex size-10 items-center justify-center rounded-lg border text-[10px]">
        بی‌عکس
      </div>
    );
  }

  return (
    // تصویرها از دیسک API و با Caddy سرو می‌شوند، نه از پوشه public نکست.
    // eslint-disable-next-line @next/next/no-img-element
    <img
      src={image.thumb_url}
      alt={image.alt ?? name}
      width={40}
      height={40}
      loading="lazy"
      className="border-line bg-page-tint size-10 rounded-lg border object-cover"
    />
  );
}
