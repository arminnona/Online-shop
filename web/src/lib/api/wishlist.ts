/**
 * علاقه‌مندی‌های مشتری (لایک محصول).
 *
 * @see api/app/Http/Controllers/Api/V1/Account/WishlistController.php
 */

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api } from "@/lib/api/client";
import { shopKeys } from "@/lib/api/shop";

export interface WishlistItem {
  id: number;
  type: "product";
  name: string;
  slug: string;
  base_price_rial: number;
  /** قیمت گروه مشتری (از سرور)؛ اگر نیامد قیمت پایه نشان داده می‌شود. */
  unit_price_rial?: number | null;
  is_available?: boolean;
  available_qty?: number | null;
  image_url: string | null;
}

export function useWishlist() {
  return useQuery({
    queryKey: ["account", "wishlist"],
    queryFn: async () =>
      (await api.get<{ items: WishlistItem[] }>("/account/wishlist")).data.items,
  });
}

export function useToggleWishlist(productSlug: string) {
  const queryClient = useQueryClient();

  const invalidate = () => {
    void queryClient.invalidateQueries({ queryKey: ["account", "wishlist"] });
    void queryClient.invalidateQueries({ queryKey: shopKeys.product(productSlug) });
  };

  const like = useMutation({
    mutationFn: async (productId: number) =>
      (await api.post(`/account/wishlist/${productId}`)).data,
    onSuccess: invalidate,
  });

  const unlike = useMutation({
    mutationFn: async (productId: number) => {
      await api.delete(`/account/wishlist/${productId}`);
    },
    onSuccess: invalidate,
  });

  return { like, unlike };
}

/** حذف از صفحه «علاقه‌مندی‌ها» — جایی که شناسه محصول هست ولی اسلاگش لازم نیست. */
export function useRemoveFromWishlist() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (productId: number) => {
      await api.delete(`/account/wishlist/${productId}`);
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["account", "wishlist"] });
    },
  });
}
