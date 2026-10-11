<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account;

use App\Domain\Catalog\ReviewStatus;
use App\Http\Controllers\Api\V1\Account\Concerns\ResolvesCustomerItems;
use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\Product;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ثبت نظر مشتری روی محصول یا پکیج.
 *
 * یک نظر برای هر مشتری-کالا: دوباره فرستادن، نظر قبلی را عوض می‌کند و
 * دوباره در انتظار تأیید می‌رود، نه اینکه نظر دومی کنار اولی بنشیند.
 * یکتایی را ایندکس `(reviewable_type, reviewable_id, customer_id)` در
 * دیتابیس تضمین می‌کند.
 */
class ReviewController extends Controller
{
    use ResolvesCustomerItems;

    public function store(Request $request): JsonResponse
    {
        $customer = $this->customerOf($request);

        $validated = $request->validate([
            'item_type' => ['required', Rule::in(['product', 'package'])],
            'item_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'body' => ['nullable', 'string', 'max:2000'],
        ], [
            'rating.required' => 'امتیاز را انتخاب کنید.',
        ]);

        $modelClass = $validated['item_type'] === 'package' ? Package::class : Product::class;

        // کالای پنهان از گروه این مشتری (یا غیرفعال) نظر نمی‌گیرد.
        $item = $this->visibleItem($modelClass, (int) $validated['item_id'], $customer);

        $keys = [
            'reviewable_type' => $validated['item_type'],
            'reviewable_id' => $item->id,
            'customer_id' => $customer->id,
        ];

        $values = [
            'rating' => $validated['rating'],
            'body' => $validated['body'] ?? null,
            'status' => ReviewStatus::Pending,
        ];

        try {
            $review = Review::query()->updateOrCreate($keys, $values);
        } catch (UniqueConstraintViolationException) {
            // دو درخواست هم‌زمان: دیگری ردیف را ساخته؛ همین را به‌روز می‌کنیم.
            $review = Review::query()->where($keys)->firstOrFail();
            $review->update($values);
        }

        return ApiResponse::created(['review' => [
            'id' => $review->id,
            'rating' => $review->rating,
            'body' => $review->body,
            'status' => $review->status->value,
        ]]);
    }
}
