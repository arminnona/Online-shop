<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Loyalty\RecomputeAllLevels;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoyaltyLevelRequest;
use App\Http\Resources\LoyaltyLevelResource;
use App\Models\LoyaltyLevel;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;

/**
 * مدیریت سطح‌های مشتری.
 *
 * سطح پایه و سطحی که مشتری دارد حذف نمی‌شود. سطح تازه یا ویرایش‌شده
 * مشتری‌های موجود را جابه‌جا **نمی‌کند**: سطح مشتری با ردیف بعدی
 * امتیازش (یا محاسبه‌ی دوباره) عوض می‌شود.
 *
 * @see docs/LOYALTY_PLAN.md
 */
class LoyaltyLevelController extends Controller
{
    public function index(): JsonResponse
    {
        $levels = LoyaltyLevel::query()
            ->withCount('customers')
            ->orderBy('min_points')
            ->get();

        return ApiResponse::resource(LoyaltyLevelResource::collection($levels));
    }

    public function store(LoyaltyLevelRequest $request): JsonResponse
    {
        $level = LoyaltyLevel::query()->create($this->attributes($request));

        // مشتری‌ای که امتیازش همین حالا در این سطح می‌نشیند، همان لحظه می‌رود.
        app(RecomputeAllLevels::class)();

        return ApiResponse::resource(new LoyaltyLevelResource($level->loadCount('customers')), 201);
    }

    public function update(LoyaltyLevelRequest $request, LoyaltyLevel $level): JsonResponse
    {
        $level->update($this->attributes($request));

        // آستانه عوض شده باشد، مشتری‌ها جابه‌جا می‌شوند؛ نام یا سقف چک هم بی‌ضرر است.
        app(RecomputeAllLevels::class)();

        return ApiResponse::resource(new LoyaltyLevelResource($level->loadCount('customers')));
    }

    public function destroy(LoyaltyLevel $level): JsonResponse
    {
        if ($level->isBase()) {
            throw ApiException::conflict(
                'سطح پایه حذف نمی‌شود؛ مشتری تازه در آن شروع می‌کند.',
                ErrorCode::CONFLICT,
            );
        }

        // پیام روشن بهتر از خطای کلید خارجی است.
        if ($level->customers()->exists()) {
            throw ApiException::conflict(
                'مشتری‌هایی در این سطح هستند و حذف نمی‌شود.',
                ErrorCode::CONFLICT,
            );
        }

        $level->delete();

        return ApiResponse::noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(LoyaltyLevelRequest $request): array
    {
        $data = $request->validated();
        $data['sort'] = (int) ($data['sort'] ?? 0);

        return $data;
    }
}
