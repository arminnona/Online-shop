/**
 * نوع‌ها و hookهای تصویر محصول، پکیج و دسته.
 *
 * هر عمل، **فهرست کامل و تازه** تصویرهای کالا را برمی‌گرداند — همان
 * قراردادی که سبد خرید دارد. دلیلش این است که حذف یا تغییر تصویر اصلی،
 * ردیف‌های دیگر را هم عوض می‌کند (تصویر بعدی اصلی می‌شود، ترتیب جابجا
 * می‌شود) و بازسازی آن در فرانت یعنی دو جا یک قاعده.
 *
 * @see api/app/Http/Controllers/Api/V1/Admin/MediaController.php
 * @see docs/SPEC.md بخش ۴
 */

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api } from "@/lib/api/client";

/** کالاهایی که تصویر می‌گیرند؛ همان نام‌های مستعار چندریختی بک‌اند. */
export type MediaOwnerType = "product" | "package" | "category" | "brand";

export interface MediaItem {
  id: number;
  url: string;
  /** نسخه ۴۰۰ پیکسلی — برای کارت و فهرست. */
  thumb_url: string;
  alt: string | null;
  width: number | null;
  height: number | null;
  size_bytes: number | null;
  is_primary: boolean;
  sort: number;
}

/** باید با `MediaLibrary::MAX_PER_ITEM` یکی باشد. */
export const MAX_MEDIA_PER_ITEM = 10;

export const mediaKeys = {
  of: (type: MediaOwnerType, id: number) => ["media", type, id] as const,
};

function path(type: MediaOwnerType, id: number): string {
  return `/admin/media/${type}/${id}`;
}

export function useMedia(type: MediaOwnerType, id: number | null) {
  return useQuery({
    queryKey: mediaKeys.of(type, id ?? 0),
    enabled: id !== null,
    queryFn: async () =>
      (await api.get<{ media: MediaItem[] }>(path(type, id as number))).data.media,
  });
}

/**
 * هر نوشتنی، کش تصویرهای همان کالا و **شاخه کاتالوگ** را باطل می‌کند:
 * فهرست محصول و فرم، تصویر اصلی را در خودشان دارند.
 */
function useMediaMutation<TInput>(
  type: MediaOwnerType,
  id: number | null,
  mutationFn: (input: TInput) => Promise<MediaItem[]>,
) {
  const queryClient = useQueryClient();

  return useMutation<MediaItem[], unknown, TInput>({
    mutationFn,
    onSuccess: (media) => {
      if (id !== null) {
        queryClient.setQueryData(mediaKeys.of(type, id), media);
      }
      void queryClient.invalidateQueries({ queryKey: ["catalog"] });
    },
  });
}

async function postImages(
  type: MediaOwnerType,
  id: number,
  files: File[],
  alt?: string,
): Promise<MediaItem[]> {
  const body = new FormData();

  for (const file of files) {
    body.append("images[]", file);
  }

  if (alt !== undefined && alt !== "") {
    body.append("alt", alt);
  }

  return (await api.post<{ media: MediaItem[] }>(path(type, id), body)).data.media;
}

export function useUploadMedia(type: MediaOwnerType, id: number | null) {
  return useMediaMutation<{ files: File[]; alt?: string }>(type, id, ({ files, alt }) =>
    postImages(type, id as number, files, alt),
  );
}

/**
 * آپلود به کالایی که **همین حالا** ساخته شده.
 *
 * شناسه در لحظه فراخوانی می‌آید و نه هنگام ساختن hook: فرم کالای تازه
 * شناسه ندارد و آن را از پاسخ ذخیره می‌گیرد. تصویرها در مرورگر جمع
 * می‌شوند و پس از ذخیره موفق یکجا فرستاده می‌شوند — ادمینی که عکس‌ها
 * دستش است نباید مجبور شود کالا را ذخیره کند، ببندد و دوباره بازش کند.
 */
export function useUploadMediaTo(type: MediaOwnerType) {
  const queryClient = useQueryClient();

  return useMutation<MediaItem[], unknown, { itemId: number; files: File[] }>({
    mutationFn: ({ itemId, files }) => postImages(type, itemId, files),
    onSuccess: (media, { itemId }) => {
      queryClient.setQueryData(mediaKeys.of(type, itemId), media);
      void queryClient.invalidateQueries({ queryKey: ["catalog"] });
    },
  });
}

export function useUpdateMedia(type: MediaOwnerType, id: number | null) {
  return useMediaMutation<{
    mediaId: number;
    alt?: string | null;
    isPrimary?: boolean;
  }>(type, id, async ({ mediaId, alt, isPrimary }) => {
    const body: Record<string, unknown> = {};

    if (alt !== undefined) body.alt = alt;
    if (isPrimary !== undefined) body.is_primary = isPrimary;

    return (await api.patch<{ media: MediaItem[] }>(`/admin/media/${mediaId}`, body)).data
      .media;
  });
}

export function useDeleteMedia(type: MediaOwnerType, id: number | null) {
  return useMediaMutation<number>(
    type,
    id,
    async (mediaId) =>
      (await api.delete<{ media: MediaItem[] }>(`/admin/media/${mediaId}`)).data.media,
  );
}

export function useReorderMedia(type: MediaOwnerType, id: number | null) {
  return useMediaMutation<number[]>(
    type,
    id,
    async (ids) =>
      (
        await api.post<{ media: MediaItem[] }>(`${path(type, id as number)}/reorder`, {
          ids,
        })
      ).data.media,
  );
}
