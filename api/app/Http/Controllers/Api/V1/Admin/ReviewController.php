<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Catalog\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * تأیید نظرات مشتری — SPEC بخش ۱۸ (خواسته کاربر، ۱۴۰۵/۰۷/۱۲): فهرست
 * پیش‌فرض «در انتظار تأیید» است، با امکان دیدن تأییدشده و ردشده هم.
 */
class ReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['all', ...array_column(ReviewStatus::cases(), 'value')])],
        ]);

        $status = $validated['status'] ?? ReviewStatus::Pending->value;

        $query = Review::query()->with(['reviewable', 'customer.user']);

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $reviews = $query->orderByDesc('id')->paginate($this->perPage($request));

        // مثل بقیه فهرست‌های ادمین: `data` آرایه ردیف‌هاست و `meta`
        // (page, per_page, total, last_page) بالاترین سطح پاسخ.
        return ApiResponse::paginated(
            $reviews->setCollection($reviews->getCollection()->map(fn (Review $review): array => [
                'id' => $review->id,
                'product_name' => $review->reviewable?->name ?? '(حذف‌شده)',
                'item_type' => $review->reviewable_type,
                'customer_name' => $review->customer->invoice_name
                    ?? $review->customer->user->displayName(),
                'rating' => $review->rating,
                'body' => $review->body,
                'status' => $review->status->value,
                'created_at' => $review->created_at->toIso8601String(),
            ])),
        );
    }

    public function approve(Review $review): JsonResponse
    {
        $review->update(['status' => ReviewStatus::Approved]);

        return ApiResponse::ok(['status' => $review->status->value]);
    }

    public function reject(Review $review): JsonResponse
    {
        $review->update(['status' => ReviewStatus::Rejected]);

        return ApiResponse::ok(['status' => $review->status->value]);
    }

    public function destroy(Review $review): JsonResponse
    {
        $review->delete();

        return ApiResponse::noContent();
    }
}
