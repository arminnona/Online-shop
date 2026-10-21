"use client";

import {
  keepPreviousData,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";

import { api } from "@/lib/api/client";

/**
 * بنرهای صفحهٔ اصلی: مدیریت در پنل و همان شکل برای فروشگاه.
 *
 * هر بنر یک تصویر دسکتاپ و یک تصویر اختیاری گوشی دارد؛ نبودِ تصویر گوشی
 * یعنی همان تصویر دسکتاپ روی گوشی هم.
 */

export interface BannerImage {
  url: string;
  width: number;
  height: number;
}

export interface ShopBanner {
  id: number;
  title: string | null;
  link: string | null;
  desktop: BannerImage;
  mobile: BannerImage | null;
}

export interface AdminBanner extends ShopBanner {
  is_active: boolean;
  sort: number;
}

export interface BannerInput {
  desktop?: File | null;
  mobile?: File | null;
  removeMobile?: boolean;
  title: string;
  link: string;
  isActive: boolean;
}

export interface LinkOption {
  label: string;
  href: string;
  group: "page" | "category" | "product" | "package";
}

export const bannerKeys = {
  all: ["admin", "banners"] as const,
  links: (term: string) => ["admin", "banners", "links", term] as const,
};

/** صفحهٔ اصلی بنرها را از همین داده می‌گیرد؛ بعد از هر تغییر باید تازه شود. */
const HOME_KEY = ["shop", "home"] as const;

export function useAdminBanners() {
  return useQuery({
    queryKey: bannerKeys.all,
    queryFn: async () =>
      (await api.get<{ banners: AdminBanner[] }>("/admin/settings/banners")).data.banners,
  });
}

export function useBannerLinkOptions(term: string) {
  return useQuery({
    queryKey: bannerKeys.links(term.trim()),
    queryFn: async () =>
      (
        await api.get<{ options: LinkOption[] }>("/admin/settings/banners/link-options", {
          query: { q: term.trim() },
        })
      ).data.options,
    placeholderData: keepPreviousData,
    staleTime: 60_000,
  });
}

function toForm(input: BannerInput): FormData {
  const form = new FormData();

  if (input.desktop) form.append("desktop", input.desktop);
  if (input.mobile) form.append("mobile", input.mobile);
  if (input.removeMobile === true) form.append("remove_mobile", "1");

  form.append("title", input.title.trim());
  form.append("link", input.link.trim());
  form.append("is_active", input.isActive ? "1" : "0");

  return form;
}

function useRefresh() {
  const queryClient = useQueryClient();

  return () => {
    void queryClient.invalidateQueries({ queryKey: bannerKeys.all });
    void queryClient.invalidateQueries({ queryKey: HOME_KEY });
  };
}

export function useSaveBanner() {
  const refresh = useRefresh();

  return useMutation({
    mutationFn: async ({ id, input }: { id: number | null; input: BannerInput }) =>
      (
        await api.post<{ banner: AdminBanner }>(
          id === null ? "/admin/settings/banners" : `/admin/settings/banners/${id}`,
          toForm(input),
        )
      ).data.banner,
    onSuccess: refresh,
  });
}

/** روشن و خاموش کردن، بدون فرستادن دوبارهٔ تصویر. */
export function useToggleBanner() {
  const refresh = useRefresh();

  return useMutation({
    mutationFn: async (banner: AdminBanner) => {
      const form = new FormData();
      form.append("is_active", banner.is_active ? "0" : "1");

      return (
        await api.post<{ banner: AdminBanner }>(
          `/admin/settings/banners/${banner.id}`,
          form,
        )
      ).data.banner;
    },
    onSuccess: refresh,
  });
}

export function useDeleteBanner() {
  const refresh = useRefresh();

  return useMutation({
    mutationFn: async (id: number) => {
      await api.delete(`/admin/settings/banners/${id}`);
    },
    onSuccess: refresh,
  });
}

/**
 * ترتیب تازه، خوش‌بینانه: فهرست همان لحظه جابه‌جا می‌شود و اگر سرور
 * نپذیرفت، برمی‌گردد.
 */
export function useReorderBanners() {
  const queryClient = useQueryClient();
  const refresh = useRefresh();

  return useMutation({
    mutationFn: async (ids: number[]) =>
      (
        await api.put<{ banners: AdminBanner[] }>("/admin/settings/banners/order", {
          ids,
        })
      ).data.banners,
    onMutate: (ids) => {
      const previous = queryClient.getQueryData<AdminBanner[]>(bannerKeys.all);

      if (previous !== undefined) {
        const byId = new Map(previous.map((one) => [one.id, one]));
        queryClient.setQueryData<AdminBanner[]>(
          bannerKeys.all,
          ids
            .map((id) => byId.get(id))
            .filter((one): one is AdminBanner => one !== undefined),
        );
      }

      return { previous };
    },
    onError: (_error, _ids, context) => {
      if (context?.previous !== undefined) {
        queryClient.setQueryData(bannerKeys.all, context.previous);
      }
    },
    onSettled: refresh,
  });
}
