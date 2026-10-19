"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useState } from "react";

import { IconStar } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { errorMessage } from "@/lib/api/errors";
import { useItemReviews, useSubmitReview } from "@/lib/api/reviews";
import type { ItemType } from "@/lib/api/shop";
import { useAuth } from "@/lib/auth";
import { toPersianDigits } from "@/lib/format";

/**
 * نظرات محصول یا پکیج: میانگین امتیاز، فهرست نظرات تأییدشده، و فرم ثبت
 * نظر — یک کامپوننت برای هر دو، چون منطقش یکی است.
 *
 * نظر تازه فوری دیده نمی‌شود — در انتظار تأیید ادمین می‌ماند، همان
 * چیزی که «ساده نگه دار ولی نظرات باشد» از این بخش خواست.
 */
export function ReviewsSection({
  itemType,
  itemId,
  itemSlug,
}: {
  itemType: ItemType;
  itemId: number;
  itemSlug: string;
}) {
  const { user, isLoading: authLoading } = useAuth();
  const pathname = usePathname();
  const reviews = useItemReviews(itemType, itemSlug);

  // میانگین و تعداد از صفحه اول می‌آیند؛ صفحه‌های بعد فقط نظر اضافه می‌کنند.
  const first = reviews.data?.pages[0];
  const items = reviews.data?.pages.flatMap((page) => page.reviews) ?? [];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center gap-3">
        <Stars value={first?.average ?? 0} />
        <span className="text-sm font-bold" data-numeric>
          {toPersianDigits((first?.average ?? 0).toFixed(1))}
        </span>
        <span className="text-ink-muted text-sm">
          از {toPersianDigits(first?.count ?? 0)} نظر
        </span>
      </div>

      {authLoading ? null : user?.type === "customer" ? (
        // با عوض شدن کالا، فرم از صفر شروع می‌شود (وضعیت «ثبت شد» نمی‌ماند).
        <ReviewForm
          key={`${itemType}-${itemId}`}
          itemType={itemType}
          itemId={itemId}
          itemSlug={itemSlug}
        />
      ) : user !== null ? (
        <p className="text-ink-muted text-sm">
          ثبت نظر مخصوص حساب مشتری است؛ با حساب کارمند ممکن نیست.
        </p>
      ) : (
        <p className="text-ink-muted text-sm">
          برای ثبت نظر{" "}
          <Link
            href={`/login?next=${encodeURIComponent(pathname)}`}
            className="text-brand underline"
          >
            وارد شوید
          </Link>
          .
        </p>
      )}

      {reviews.isLoading ? (
        <p className="text-ink-muted text-sm">در حال بارگذاری نظرات…</p>
      ) : reviews.isError ? (
        <Alert tone="error">{errorMessage(reviews.error)}</Alert>
      ) : items.length === 0 ? (
        <p className="text-ink-muted text-sm">هنوز نظری ثبت نشده — اولین نفر باشید.</p>
      ) : (
        <ul className="glass-card divide-line divide-y rounded-3xl">
          {items.map((review) => (
            <li key={review.id} className="space-y-1.5 px-4 py-3">
              <div className="flex flex-wrap items-center gap-2">
                <Stars value={review.rating} size="size-3.5" />
                <span className="text-sm font-medium">{review.customer_name}</span>
              </div>

              {review.body !== null && review.body !== "" && (
                <p className="text-ink-muted text-sm leading-7 whitespace-pre-line">
                  {review.body}
                </p>
              )}
            </li>
          ))}
        </ul>
      )}

      {reviews.hasNextPage && (
        <Button
          variant="secondary"
          loading={reviews.isFetchingNextPage}
          onClick={() => void reviews.fetchNextPage()}
        >
          نظرات بیشتر
        </Button>
      )}
    </div>
  );
}

function ReviewForm({
  itemType,
  itemId,
  itemSlug,
}: {
  itemType: ItemType;
  itemId: number;
  itemSlug: string;
}) {
  const submit = useSubmitReview(itemType, itemSlug);
  const [rating, setRating] = useState(5);
  const [body, setBody] = useState("");
  const [sent, setSent] = useState(false);

  if (sent) {
    return (
      <div className="space-y-2">
        <Alert tone="success">
          نظر شما ثبت شد و پس از تأیید، در همین صفحه نشان داده می‌شود.
        </Alert>

        {/* ثبت دوباره، نظر قبلی را عوض می‌کند و دوباره به تأیید می‌فرستد. */}
        <Button variant="secondary" size="sm" onClick={() => setSent(false)}>
          ویرایش نظر
        </Button>
      </div>
    );
  }

  return (
    <form
      className="glass-card space-y-3 rounded-3xl p-4"
      onSubmit={(event) => {
        event.preventDefault();
        submit.mutate(
          { item_id: itemId, rating, body },
          { onSuccess: () => setSent(true) },
        );
      }}
    >
      <div className="flex items-center gap-1" role="group" aria-label="امتیاز شما">
        {[1, 2, 3, 4, 5].map((value) => (
          <button
            key={value}
            type="button"
            aria-label={`امتیاز ${toPersianDigits(value)} از ۵`}
            aria-pressed={value === rating}
            onClick={() => setRating(value)}
            className="text-amber-400"
          >
            <IconStar className="size-6" filled={value <= rating} />
          </button>
        ))}
      </div>

      <textarea
        rows={3}
        placeholder="نظر شما درباره این کالا (اختیاری)"
        value={body}
        onChange={(event) => setBody(event.target.value)}
        className="bg-page-tint w-full rounded-xl border-0 p-3 text-sm outline-none"
      />

      {submit.isError && <Alert tone="error">{errorMessage(submit.error)}</Alert>}

      <Button type="submit" loading={submit.isPending}>
        ثبت نظر
      </Button>
    </form>
  );
}

function Stars({ value, size = "size-4" }: { value: number; size?: string }) {
  return (
    <div
      role="img"
      aria-label={`امتیاز ${toPersianDigits(Math.round(value * 10) / 10)} از ۵`}
      className="flex items-center gap-0.5 text-amber-400"
    >
      {[1, 2, 3, 4, 5].map((position) => (
        <IconStar
          key={position}
          className={size}
          filled={position <= Math.round(value)}
        />
      ))}
    </div>
  );
}
