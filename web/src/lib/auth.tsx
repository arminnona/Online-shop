"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { createContext, useContext, type ReactNode } from "react";

import { api } from "@/lib/api/client";
import { ApiError } from "@/lib/api/errors";

/**
 * وضعیت ورود کاربر.
 *
 * دسترسی‌ها از سرور می‌آیند و فقط برای پنهان کردن دکمه‌های بی‌فایده به
 * کار می‌روند. بررسی واقعی هر بار سمت API انجام می‌شود، پس دست‌کاری این
 * داده در مرورگر چیزی را باز نمی‌کند.
 *
 * @see docs/ARCHITECTURE.md بخش ۷
 */

export interface AuthUser {
  id: number;
  name: string | null;
  mobile: string;
  username: string | null;
  type: "customer" | "staff" | "partner";
  type_label: string;
  has_password: boolean;
  roles: string[];
  permissions: string[];
  customer?: {
    group_id: number;
    group_name: string;
    credit_rate_bp: number;
    invoice_name: string | null;
  } | null;
}

interface AuthState {
  user: AuthUser | null;
  isLoading: boolean;
  /** درخواست /me شکست خورد و علتش نبودن نشست نبود. */
  error: unknown;
  can: (permission: string) => boolean;
  refetch: () => void;
}

const AuthContext = createContext<AuthState | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const query = useQuery({
    queryKey: ["auth", "me"],
    queryFn: async () => {
      const result = await api.get<{ user: AuthUser }>("/shop/auth/me");
      return result.data.user;
    },
    retry: false,
    // نشست ممکن است در تب دیگری بسته شود؛ ۶۰ ثانیه تعادل معقولی است
    // بین تازگی و درخواست اضافه.
    staleTime: 60_000,
  });

  // ۴۰۱ یعنی «وارد نشده»، که حالت عادی است و خطا شمرده نمی‌شود.
  const isUnauthenticated =
    query.error instanceof ApiError && query.error.isUnauthenticated;

  const user = query.data ?? null;

  const value: AuthState = {
    user,
    isLoading: query.isLoading,
    error: isUnauthenticated ? null : query.error,
    can: (permission) => user?.permissions.includes(permission) ?? false,
    refetch: () => void query.refetch(),
  };

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthState {
  const context = useContext(AuthContext);

  if (context === null) {
    throw new Error("useAuth باید داخل AuthProvider استفاده شود.");
  }

  return context;
}

/** ورود با نام کاربری یا موبایل و رمز. */
export function useLogin() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: { identifier: string; password: string }) => {
      const result = await api.post<{ user: AuthUser }>("/shop/auth/login", input);
      return result.data.user;
    },
    onSuccess: (user) => {
      // کاربر تازه را مستقیم در کش می‌گذاریم تا صفحه بدون یک رفت‌وبرگشت
      // اضافه رندر شود.
      queryClient.setQueryData(["auth", "me"], user);
    },
  });
}

export function useLogout() {
  const queryClient = useQueryClient();
  const router = useRouter();

  return useMutation({
    mutationFn: () => api.post("/shop/auth/logout"),
    onSuccess: () => {
      // کل کش پاک می‌شود، نه فقط کاربر: داده پنل متعلق به همان حساب بود.
      queryClient.clear();
      // کش خالی شده؛ کاربر را صریحاً «وارد نشده» می‌گذاریم تا هدر و
      // صفحه‌های فروشگاه تا رسیدن پاسخ تازه، حساب قبلی را نشان ندهند.
      queryClient.setQueryData(["auth", "me"], null);
      router.push("/");
    },
  });
}
