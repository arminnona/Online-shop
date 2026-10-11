/**
 * نظرات محصول — عمومی (تأییدشده‌ها)، ثبت نظر مشتری، و تأیید در پنل ادمین.
 *
 * @see api/app/Http/Controllers/Api/V1/Shop/ReviewController.php
 * @see api/app/Http/Controllers/Api/V1/Account/ReviewController.php
 * @see api/app/Http/Controllers/Api/V1/Admin/ReviewController.php
 */

import {
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";

import { api, type ApiMeta } from "@/lib/api/client";
import { shopKeys, type ItemType } from "@/lib/api/shop";

export interface ShopReview {
  id: number;
  rating: number;
  body: string | null;
  customer_name: string;
  created_at: string;
}

export interface ShopReviewsResult {
  average: number;
  count: number;
  reviews: ShopReview[];
  has_more: boolean;
}

export type ReviewStatus = "pending" | "approved" | "rejected";

export interface AdminReview {
  id: number;
  product_name: string;
  item_type: ItemType;
  customer_name: string;
  rating: number;
  body: string | null;
  status: ReviewStatus;
  created_at: string;
}

/** محصول و پکیج هر دو نظر دارند؛ مسیرش هم جداست. */
function reviewsPath(itemType: ItemType, slug: string): string {
  const base = itemType === "package" ? "/shop/packages" : "/shop/products";
  return `${base}/${encodeURIComponent(slug)}/reviews`;
}

/** صفحه‌به‌صفحه (`has_more`)؛ «نظرات بیشتر» صفحه بعد را می‌گیرد. */
export function useItemReviews(itemType: ItemType, slug: string) {
  return useInfiniteQuery({
    queryKey: ["shop", "reviews", itemType, slug],
    initialPageParam: 1,
    queryFn: async ({ pageParam }) =>
      (
        await api.get<ShopReviewsResult>(reviewsPath(itemType, slug), {
          query: { page: pageParam },
        })
      ).data,
    getNextPageParam: (last, pages) => (last.has_more ? pages.length + 1 : undefined),
  });
}

export function useSubmitReview(itemType: ItemType, itemSlug: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: { item_id: number; rating: number; body: string }) =>
      (await api.post("/account/reviews", { item_type: itemType, ...input })).data,

    onSuccess: () => {
      void queryClient.invalidateQueries({
        queryKey: ["shop", "reviews", itemType, itemSlug],
      });
      void queryClient.invalidateQueries({
        queryKey:
          itemType === "package"
            ? shopKeys.package(itemSlug)
            : shopKeys.product(itemSlug),
      });
    },
  });
}

export function useAdminReviews(status: ReviewStatus | "all", page = 1) {
  return useQuery({
    queryKey: ["admin", "reviews", status, page],
    queryFn: async () => {
      // فهرست صفحه‌بندی‌شده مثل بقیه فهرست‌های ادمین است: خود `data` آرایه
      // است و `meta` کنارش می‌آید. شکل قدیمی (`{ reviews }`) هم خوانده می‌شود.
      const result = await api.get<AdminReview[] | { reviews: AdminReview[] }>(
        "/admin/reviews",
        { query: { status, page } },
      );
      const rows = Array.isArray(result.data) ? result.data : result.data.reviews;

      return { reviews: rows, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export function useModerateReview() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: { id: number; action: "approve" | "reject" }) =>
      (await api.post(`/admin/reviews/${input.id}/${input.action}`)).data,

    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["admin", "reviews"] });
    },
  });
}

export function useDeleteReview() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (id: number) => {
      await api.delete(`/admin/reviews/${id}`);
    },

    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["admin", "reviews"] });
    },
  });
}
