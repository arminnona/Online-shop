"use client";

import { useSearchParams } from "next/navigation";
import { Suspense } from "react";

import { OrderDesk } from "@/components/admin/order-desk/order-desk";
import { BackLink } from "@/components/ui/back-link";
import { RequirePermission } from "@/components/ui/require-permission";
import { LoadingBlock } from "@/components/ui/spinner";

/**
 * ثبت سفارش برای مشتری.
 *
 * ادمین مشتری را انتخاب می‌کند و روی سبد و سفارش همان مشتری کار می‌کند؛
 * `?customer=` مشتری را از پیش انتخاب می‌کند (مثلاً از فهرست مشتری‌ها).
 */
export default function NewOrderPage() {
  return (
    <RequirePermission permission="orders.create_for_customer">
      <Suspense fallback={<LoadingBlock />}>
        <Desk />
      </Suspense>
    </RequirePermission>
  );
}

function Desk() {
  const params = useSearchParams();
  const raw = Number(params.get("customer"));

  return (
    <div className="space-y-6">
      <header className="space-y-2">
        <BackLink fallback="/admin/orders">سفارش‌ها</BackLink>
        <h1 className="text-brand text-2xl font-bold">ثبت سفارش برای مشتری</h1>
        <p className="text-ink-muted text-sm">
          سبد را ببندید، نوع پرداخت و چک‌ها را مشخص کنید و ثبت کنید. اگر مشتری سبد یا
          سفارش نیمه‌کاره داشته باشد، از همان‌جا ادامه می‌دهید.
        </p>
      </header>

      <OrderDesk initialCustomerId={Number.isInteger(raw) && raw > 0 ? raw : null} />
    </div>
  );
}
