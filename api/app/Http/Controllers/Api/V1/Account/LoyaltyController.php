<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account;

use App\Domain\Loyalty\ChequeEligibility;
use App\Domain\Loyalty\PointsBalance;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\LoyaltyLevel;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * سطح، امتیاز و سقف چک مشتری (فقط خواندنی).
 *
 * مشتری از نشست درمی‌آید و هیچ شناسه‌ای از آدرس نمی‌گیرد.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۵
 */
class LoyaltyController extends Controller
{
    public function __construct(private readonly ChequeEligibility $eligibility) {}

    public function show(Request $request): JsonResponse
    {
        $customer = $request->user()?->customer;

        if ($customer === null) {
            throw ApiException::forbidden(
                'این بخش برای حساب مشتری است.',
                ErrorCode::FORBIDDEN,
            );
        }

        $level = $customer->level_id !== null ? $customer->level : null;
        $level ??= LoyaltyLevel::base();

        $next = LoyaltyLevel::query()
            ->where('min_points', '>', $level->min_points)
            ->orderBy('min_points')
            ->first();

        $cheque = $this->eligibility->for($customer);

        return ApiResponse::ok([
            'level' => ['name' => $level->name, 'min_points' => $level->min_points],
            'next_level' => $next === null ? null : [
                'name' => $next->name,
                'min_points' => $next->min_points,
            ],
            'points' => PointsBalance::of($customer),
            'cheque_limit_rial' => $cheque->limitRial,
            'cheque_used_rial' => $cheque->usedRial,
            'cheque_available_rial' => $cheque->availableLimitRial,
            'eligible' => $cheque->eligible,
            'reason' => $cheque->reason?->value,
            'reason_label' => $cheque->reason?->label(),
        ]);
    }
}
