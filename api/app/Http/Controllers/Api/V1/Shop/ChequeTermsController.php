<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Domain\Loyalty\ChequeEligibility;
use App\Domain\Loyalty\PointsBalance;
use App\Domain\Loyalty\PurchaseForPoints;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\LoyaltyLevel;
use App\Support\ApiResponse;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * شرایط خرید چکی: پله‌ها، نرخ امتیاز، و جای خودِ مشتری روی آن پله‌ها.
 *
 * **چرا یک مسیر عمومی؟** تا اینجا سقف چک فقط در پنل ادمین و در حساب
 * خود مشتری دیده می‌شد، یعنی کسی که هنوز مشتری نیست نمی‌توانست بفهمد
 * خرید چکی چه شرایطی دارد. همین نادانستن، بزرگ‌ترین مانع ثبت‌نام است.
 *
 * **عددها محاسبه‌شده بیرون می‌روند و نه خام.** امتیاز یک واحد داخلی
 * است؛ آنچه خریدار می‌فهمد «چقدر باید خرید کنم» است. تبدیلش همین‌جا
 * انجام می‌شود تا فرانت فرمول را دوباره ننویسد و روزی که نرخ عوض شد،
 * دو جا دو جور حساب نکنند.
 *
 * بخش `me` فقط برای مشتری واردشده پر می‌شود؛ برای مهمان `null` است و
 * نه خطا — صفحهٔ شرایط باید برای مهمان هم باز شود.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۳ و ۵
 */
class ChequeTermsController extends Controller
{
    public function __construct(
        private readonly ChequeEligibility $eligibility,
        private readonly Settings $settings,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $rate = $this->settings->int('loyalty.points_per_million_rial');

        $levels = LoyaltyLevel::query()
            ->orderBy('min_points')
            ->orderBy('id')
            ->get()
            ->map(fn (LoyaltyLevel $level): array => [
                'id' => $level->id,
                'name' => $level->name,
                'min_points' => $level->min_points,
                'cheque_limit_rial' => $level->cheque_limit_rial,
                'purchase_rial' => PurchaseForPoints::rial($level->min_points, $rate),
            ])
            ->all();

        $customer = $request->user()?->customer;

        return ApiResponse::ok([
            'points_per_million_rial' => $rate,
            'levels' => $levels,
            'me' => $customer === null ? null : $this->me($customer, $rate),
        ]);
    }

    /**
     * وضعیت خود مشتری روی همان پله‌ها.
     *
     * @return array<string, mixed>
     */
    private function me(Customer $customer, int $rate): array
    {
        $customer->loadMissing('group');

        $points = PointsBalance::of($customer);
        $level = ($customer->level_id !== null ? $customer->level : null) ?? LoyaltyLevel::base();

        $next = LoyaltyLevel::query()
            ->where('min_points', '>', $level->min_points)
            ->orderBy('min_points')
            ->first();

        $cheque = $this->eligibility->for($customer);

        return [
            'points' => $points,
            'level' => ['name' => $level->name, 'min_points' => $level->min_points],
            'next_level' => $next === null ? null : [
                'name' => $next->name,
                'min_points' => $next->min_points,
                'cheque_limit_rial' => $next->cheque_limit_rial,
                // آنچه مشتری می‌خواهد بداند: از اینجا تا پلهٔ بعد چقدر
                // خرید مانده — نه اینکه آن پله روی چه عددی نشسته.
                'points_to_go' => max(0, $next->min_points - $points),
                'purchase_to_go_rial' => PurchaseForPoints::rial(max(0, $next->min_points - $points), $rate),
            ],
            'cheque_limit_rial' => $cheque->limitRial,
            'cheque_used_rial' => $cheque->usedRial,
            'cheque_available_rial' => $cheque->availableLimitRial,
            'eligible' => $cheque->eligible,
            'reason' => $cheque->reason?->value,
            'reason_label' => $cheque->reason?->label(),
            'reason_hint' => $cheque->reason?->hint(),
            'group_allows_cheque' => $customer->group->allow_cheque,
            'has_override' => $customer->cheque_limit_override_rial !== null,
        ];
    }
}
