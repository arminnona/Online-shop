<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Http\Controllers\Controller;
use App\Models\CustomerGroup;
use App\Models\Package;
use App\Models\Product;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * نظرات تأییدشده یک محصول یا پکیج — فقط خواندنی و عمومی.
 *
 * ثبت نظر تازه در پنل مشتری است (`Account\ReviewController`)، چون
 * نظرگذاری به هویت مشتری نیاز دارد.
 */
class ReviewController extends Controller
{
    public function product(Request $request, string $slug): JsonResponse
    {
        $product = Product::query()
            ->visibleInShop()
            ->visibleToGroup($this->groupId($request))
            ->where('slug', $slug)
            ->firstOr(fn () => throw new NotFoundHttpException('این محصول پیدا نشد.'));

        return $this->payload($request, $product);
    }

    public function package(Request $request, string $slug): JsonResponse
    {
        $package = Package::query()
            ->visibleInShop()
            ->visibleToGroup($this->groupId($request))
            ->where('slug', $slug)
            ->firstOr(fn () => throw new NotFoundHttpException('این پکیج پیدا نشد.'));

        return $this->payload($request, $package);
    }

    /** گروه مشتری، یا گروه پیش‌فرض برای مهمان. */
    private function groupId(Request $request): ?int
    {
        $id = $request->user()?->customer?->group_id
            ?? CustomerGroup::query()->where('is_default', true)->value('id');

        return $id === null ? null : (int) $id;
    }

    /** @param  Product|Package  $item */
    private function payload(Request $request, Model $item): JsonResponse
    {
        $reviews = $item->approvedReviews()
            ->with('customer.user')
            ->orderByDesc('id')
            ->paginate($this->perPage($request, 10, 50));

        return ApiResponse::ok([
            'average' => round((float) $item->approvedReviews()->avg('rating'), 1),
            'count' => $item->approvedReviews()->count(),
            'reviews' => $reviews->getCollection()->map(fn (Review $review): array => [
                'id' => $review->id,
                'rating' => $review->rating,
                'body' => $review->body,
                'customer_name' => $this->displayName($review->customer->user->name),
                'created_at' => $review->created_at->toIso8601String(),
            ])->all(),
            'has_more' => $reviews->hasMorePages(),
        ]);
    }

    /**
     * نام نمایشی عمومی: نام کوچک و حرف اول نام خانوادگی («علی ر.»).
     *
     * نام حقیقی کامل یا نام روی فاکتور (حقوقی) نباید روی صفحه عمومی بیاید.
     * حساب بی‌نام «مشتری» نمایش داده می‌شود.
     */
    private function displayName(?string $name): string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return 'مشتری';
        }

        if (str_contains($name, '*')) {
            return $name;
        }

        $parts = preg_split('/\s+/u', $name) ?: [$name];

        if (count($parts) === 1) {
            return $parts[0];
        }

        $last = end($parts);

        return $parts[0].' '.mb_substr($last, 0, 1).'.';
    }
}
