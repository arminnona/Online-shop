<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account;

use App\Domain\Loyalty\ChequeEligibility;
use App\Domain\Loyalty\PointsBalance;
use App\Domain\Loyalty\PurchaseForPoints;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\LoyaltyLevel;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use App\Support\Settings;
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
    public function __construct(
        private readonly ChequeEligibility $eligibility,
        private readonly Settings $settings,
    ) {}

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
        $points = PointsBalance::of($customer);
        $rate = $this->settings->int('loyalty.points_per_million_rial');

        return ApiResponse::ok([
            'level' => ['name' => $level->name, 'min_points' => $level->min_points],
            'next_level' => $next === null ? null : [
                'name' => $next->name,
                'min_points' => $next->min_points,
                // سقف بعدی، چون همان چیزی است که رفتن به پلهٔ بعد را
                // ارزشمند می‌کند.
                'cheque_limit_rial' => $next->cheque_limit_rial,
                'points_to_go' => max(0, $next->min_points - $points),
                /*
                 | فاصله تا پلهٔ بعد، به **ریال خرید** و نه فقط امتیاز.
                 |
                 | «۴۰ امتیاز مانده» عددی است که مشتری نمی‌تواند با آن
                 | کاری کند؛ «۴ میلیون تومان خرید دیگر» همان حرف است به
                 | زبانی که تصمیم‌پذیر است.
                 */
                'purchase_to_go_rial' => PurchaseForPoints::rial(
                    max(0, $next->min_points - $points),
                    $rate,
                ),
            ],
            'points' => $points,
            'points_per_million_rial' => $rate,
            'cheque_limit_rial' => $cheque->limitRial,
            'cheque_used_rial' => $cheque->usedRial,
            'cheque_available_rial' => $cheque->availableLimitRial,
            'eligible' => $cheque->eligible,
            'reason' => $cheque->reason?->value,
            'reason_label' => $cheque->reason?->label(),
            // «چه کنم» کنار «نمی‌توانم»: هر سه دلیل راه‌حل متفاوتی دارند.
            'reason_hint' => $cheque->reason?->hint(),
            'reason_terms_help' => $cheque->reason?->termsHelp() ?? false,
        ]);
    }
}
