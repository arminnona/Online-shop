"use client";

import { useState } from "react";

import { IconStar } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  useAdminReviews,
  useDeleteReview,
  useModerateReview,
  type ReviewStatus,
} from "@/lib/api/reviews";
import { formatJalaliDateTime } from "@/lib/format";

const STATUS_LABELS: Record<ReviewStatus | "all", string> = {
  pending: "در انتظار تأیید",
  approved: "تأییدشده",
  rejected: "ردشده",
  all: "همه",
};

/**
 * تأیید نظرات مشتری روی محصول — خواسته کاربر، ۱۴۰۵/۰۷/۱۲.
 *
 * نظر تازه فقط با تأیید اینجا در صفحه محصول دیده می‌شود.
 */
export default function AdminReviewsPage() {
  const [status, setStatus] = useState<ReviewStatus | "all">("pending");
  const [page, setPage] = useState(1);
  const [deleting, setDeleting] = useState<number | null>(null);
  const reviews = useAdminReviews(status, page);
  const moderate = useModerateReview();
  const remove = useDeleteReview();

  // فقط ردیفی که درخواستش در راه است «در حال کار» می‌شود، نه همه ردیف‌ها.
  const busyId = moderate.isPending ? moderate.variables.id : null;
  const busyAction = moderate.isPending ? moderate.variables.action : null;

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-brand text-2xl font-bold">نظرات</h1>
        <p className="text-ink-muted mt-1 text-sm">
          نظر تازه تا تأیید همین‌جا، در صفحه محصول دیده نمی‌شود.
        </p>
      </header>

      <nav className="plain-surface flex flex-wrap gap-1 rounded-2xl p-1">
        {(Object.keys(STATUS_LABELS) as (ReviewStatus | "all")[]).map((key) => (
          <button
            key={key}
            type="button"
            className={
              "rounded-xl px-3 py-2 text-sm transition " +
              (status === key ? "bg-brand text-white" : "hover:bg-page-tint")
            }
            onClick={() => {
              setStatus(key);
              setPage(1);
              moderate.reset();
            }}
          >
            {STATUS_LABELS[key]}
          </button>
        ))}
      </nav>

      {reviews.isError && <Alert tone="error">{errorMessage(reviews.error)}</Alert>}
      {moderate.isError && <Alert tone="error">{errorMessage(moderate.error)}</Alert>}

      {reviews.isLoading ? (
        <LoadingBlock />
      ) : (
        <ul className="divide-line plain-surface divide-y rounded-2xl">
          {(reviews.data?.reviews ?? []).map((review) => (
            <li key={review.id} className="space-y-2 p-4">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="font-medium">{review.product_name}</span>
                  <span className="text-ink-muted text-sm">— {review.customer_name}</span>
                  <span className="flex items-center text-amber-400">
                    {[1, 2, 3, 4, 5].map((position) => (
                      <IconStar
                        key={position}
                        className="size-3.5"
                        filled={position <= review.rating}
                      />
                    ))}
                  </span>
                  <Badge
                    tone={
                      review.status === "approved"
                        ? "success"
                        : review.status === "rejected"
                          ? "danger"
                          : "neutral"
                    }
                  >
                    {STATUS_LABELS[review.status]}
                  </Badge>
                </div>

                <span className="text-ink-muted text-xs" data-numeric>
                  {formatJalaliDateTime(review.created_at)}
                </span>
              </div>

              {review.body !== null && review.body !== "" && (
                <p className="text-sm leading-7 whitespace-pre-line">{review.body}</p>
              )}

              <div className="flex flex-wrap gap-2">
                {review.status !== "approved" && (
                  <Button
                    size="sm"
                    loading={busyId === review.id && busyAction === "approve"}
                    disabled={busyId === review.id}
                    onClick={() => moderate.mutate({ id: review.id, action: "approve" })}
                  >
                    تأیید
                  </Button>
                )}

                {review.status !== "rejected" && (
                  <Button
                    size="sm"
                    variant="secondary"
                    loading={busyId === review.id && busyAction === "reject"}
                    disabled={busyId === review.id}
                    onClick={() => moderate.mutate({ id: review.id, action: "reject" })}
                  >
                    رد
                  </Button>
                )}

                <Button
                  size="sm"
                  variant="ghost"
                  disabled={busyId === review.id}
                  onClick={() => {
                    remove.reset();
                    setDeleting(review.id);
                  }}
                >
                  حذف
                </Button>
              </div>
            </li>
          ))}

          {(reviews.data?.reviews ?? []).length === 0 && (
            <li className="text-ink-muted px-4 py-8 text-center text-sm">
              نظری در این وضعیت نیست.
            </li>
          )}
        </ul>
      )}

      <Pagination
        page={Number(reviews.data?.meta.page ?? 1)}
        lastPage={Number(reviews.data?.meta.last_page ?? 1)}
        total={Number(reviews.data?.meta.total ?? 0)}
        onChange={setPage}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="حذف نظر"
        description="نظر برای همیشه حذف می‌شود و برگشت ندارد."
        confirmLabel="حذف نظر"
        loading={remove.isPending}
        error={remove.error ?? undefined}
        onClose={() => setDeleting(null)}
        onConfirm={() => {
          if (deleting === null) return;
          remove.mutate(deleting, { onSuccess: () => setDeleting(null) });
        }}
      />
    </div>
  );
}
