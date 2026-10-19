<?php

declare(strict_types=1);

use App\Domain\Loyalty\PointsType;
use App\Domain\Loyalty\RecordPoints;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\LoyaltyLevel;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Laravel\Sanctum\Sanctum;

/**
 * سطح، امتیاز و سقف چک در پنل مشتری (فقط خواندنی).
 *
 * @see docs/LOYALTY_PLAN.md فاز ۵
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);

    LoyaltyLevel::query()->updateOrCreate(
        ['min_points' => 0],
        ['name' => 'پایه', 'cheque_limit_rial' => 0, 'sort' => 1],
    );
});

it('shows the level, next level, points and cheque limit', function (): void {
    $silver = LoyaltyLevel::factory()->atPoints(100)->withChequeLimit(5_000_000)->create(['name' => 'نقره']);
    LoyaltyLevel::factory()->atPoints(500)->withChequeLimit(9_000_000)->create(['name' => 'طلا']);

    $group = CustomerGroup::factory()->allowingCheque()->create();
    $customer = Customer::factory()->inGroup($group)->create(['level_id' => $silver->id]);

    app(RecordPoints::class)($customer, 120, PointsType::Purchase, 'order-1');
    Sanctum::actingAs($customer->user);

    $data = $this->getJson('/api/v1/account/loyalty')->assertOk()->json('data');

    expect($data['level'])->toBe(['name' => 'نقره', 'min_points' => 100])
        ->and($data['next_level'])->toBe([
            'name' => 'طلا',
            'min_points' => 500,
            'cheque_limit_rial' => 9_000_000,
            'points_to_go' => 380,
            'purchase_to_go_rial' => 38_000_000,
        ])
        ->and($data['points'])->toBe(120)
        ->and($data['cheque_limit_rial'])->toBe(5_000_000)
        ->and($data['cheque_used_rial'])->toBe(0)
        ->and($data['cheque_available_rial'])->toBe(5_000_000)
        ->and($data['eligible'])->toBeTrue()
        ->and($data['reason'])->toBeNull();
});

it('reports no next level at the top and the block reason for a group without cheques', function (): void {
    $customer = Customer::factory()->create();
    Sanctum::actingAs($customer->user);

    $data = $this->getJson('/api/v1/account/loyalty')->assertOk()->json('data');

    expect($data['level']['name'])->toBe('پایه')
        ->and($data['next_level'])->toBeNull()
        ->and($data['points'])->toBe(0)
        ->and($data['eligible'])->toBeFalse()
        ->and($data['reason'])->toBe('group_not_allowed');
});

it('rejects guests and non-customer users', function (): void {
    $this->getJson('/api/v1/account/loyalty')->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/v1/account/loyalty')->assertForbidden();
});
