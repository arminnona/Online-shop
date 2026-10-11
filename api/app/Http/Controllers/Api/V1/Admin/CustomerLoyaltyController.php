<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Loyalty\AdjustPointsManually;
use App\Domain\Loyalty\ChequeLimit;
use App\Domain\Loyalty\PointsBalance;
use App\Domain\Loyalty\SetCustomerLoyalty;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdjustPointsRequest;
use App\Http\Requests\Admin\CustomerLoyaltyRequest;
use App\Http\Resources\LoyaltyLevelResource;
use App\Models\Customer;
use App\Models\PointsEntry;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * امتیاز و سطح یک مشتری در پنل ادمین: دفتر امتیاز، تغییر دستی،
 * قفل سطح و override سقف چک.
 *
 * @see docs/LOYALTY_PLAN.md — docs/SPEC.md بخش ۱۵
 */
class CustomerLoyaltyController extends Controller
{
    public function __construct(
        private readonly AdjustPointsManually $adjust,
        private readonly SetCustomerLoyalty $setLoyalty,
    ) {}

    /** مانده، سطح و دفتر امتیاز، تازه‌ترین اول. */
    public function points(Request $request, Customer $customer): JsonResponse
    {
        $entries = $customer->pointsEntries()
            ->with('user:id,name')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $entries->setCollection(
                $entries->getCollection()->map(fn (PointsEntry $entry): array => [
                    'id' => $entry->id,
                    'points' => $entry->points,
                    'type' => $entry->type->value,
                    'type_label' => $entry->type->label(),
                    'order_id' => $entry->order_id,
                    'payment_id' => $entry->payment_id,
                    'reason' => $entry->reason,
                    'user_name' => $entry->user?->name,
                    'created_at' => $entry->created_at->toIso8601String(),
                ]),
            ),
            $this->summary($customer),
        );
    }

    public function adjust(AdjustPointsRequest $request, Customer $customer): JsonResponse
    {
        /** @var array{points: int, reason: string} $data */
        $data = $request->validated();

        $entry = ($this->adjust)(
            customer: $customer,
            points: (int) $data['points'],
            reason: $data['reason'],
            userId: (int) $request->user()?->id,
        );

        return ApiResponse::created([
            'entry' => ['id' => $entry->id, 'points' => $entry->points],
            ...$this->summary($customer->fresh() ?? $customer),
        ]);
    }

    public function update(CustomerLoyaltyRequest $request, Customer $customer): JsonResponse
    {
        /** @var array{level_id?: int, level_locked?: bool, cheque_limit_override_rial?: int|null} $data */
        $data = $request->validated();

        $customer = ($this->setLoyalty)($customer, $data);

        return ApiResponse::ok($this->summary($customer));
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Customer $customer): array
    {
        $customer->loadMissing('level');

        return [
            'balance' => PointsBalance::of($customer),
            'level' => $customer->level === null ? null : (new LoyaltyLevelResource($customer->level))->resolve(),
            'level_locked' => $customer->level_locked,
            'cheque_limit_override_rial' => $customer->cheque_limit_override_rial,
            'effective_cheque_limit_rial' => ChequeLimit::for($customer),
        ];
    }
}
