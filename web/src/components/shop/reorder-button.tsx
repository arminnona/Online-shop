"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { useReorder } from "@/lib/api/account";
import { errorMessage } from "@/lib/api/errors";
import { toPersianDigits } from "@/lib/format";

/**
 * «سفارش مجدد»: همان اقلام به سبد می‌آید.
 *
 * اگر همه آمدند، مستقیم به سبد می‌رود. اگر کالایی دیگر فروخته نمی‌شود، سبد
 * همین‌جا نشان داده نمی‌شود: اول فهرست «نیامد» با دلیل می‌آید تا مشتری بی‌صدا
 * سبد ناقص نبیند، و لینک سبد کنارش است.
 */
export function ReorderButton({ orderId }: { orderId: number }) {
  const router = useRouter();
  const reorder = useReorder(orderId);

  const skipped = reorder.data?.skipped ?? [];

  return (
    <div className="space-y-3">
      <Button
        variant="secondary"
        size="sm"
        loading={reorder.isPending}
        onClick={() =>
          reorder.mutate(undefined, {
            onSuccess: (result) => {
              if (result.skipped.length === 0 && result.added > 0) router.push("/cart");
            },
          })
        }
      >
        سفارش مجدد
      </Button>

      {reorder.isError && <Alert tone="error">{errorMessage(reorder.error)}</Alert>}

      {skipped.length > 0 && (
        <Alert
          tone="warning"
          title={
            reorder.data?.added
              ? `${toPersianDigits(reorder.data.added)} قلم به سبد اضافه شد؛ این‌ها نیامد`
              : "هیچ قلمی به سبد اضافه نشد"
          }
        >
          <ul className="mt-1 list-disc space-y-1 ps-5">
            {skipped.map((item) => (
              <li key={item.name}>
                {item.name} — {item.reason}
              </li>
            ))}
          </ul>
          {(reorder.data?.added ?? 0) > 0 && (
            <Link
              href="/cart"
              className="text-brand mt-2 inline-block font-bold underline"
            >
              دیدن سبد
            </Link>
          )}
        </Alert>
      )}
    </div>
  );
}
