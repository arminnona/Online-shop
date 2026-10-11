<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\LoyaltyLevel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مایگریشن داده: همه روی سطح پایه، و مشتری‌های گروه چکی روی سطح قفل‌شده‌ی
 * «پایه چکی» تا یک‌شبه چک را از دست ندهند.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۱
 */
beforeEach(function (): void {
    $this->runMigration = function (): void {
        // مایگریشن قدیمی `ship_before_cheque_clears` را می‌خواند و می‌نویسد؛
        // ستونش بعدتر حذف شده (`drop_ship_before_cheque_clears`). فقط برای
        // این اجرا برش می‌گردانیم؛ DDL پستگرس در تراکنش تست برمی‌گردد.
        foreach (['customer_groups', 'loyalty_levels'] as $table) {
            if (! Schema::hasColumn($table, 'ship_before_cheque_clears')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->boolean('ship_before_cheque_clears')->default(false));
            }
        }

        (require database_path('migrations/2026_10_11_100300_seed_loyalty_levels_and_assign_customers.php'))->up();
    };

    $this->plainGroup = CustomerGroup::factory()->create();
    $this->chequeGroup = CustomerGroup::factory()->allowingCheque()->create();
});

it('puts every existing customer on the base level', function (): void {
    $customer = Customer::factory()->inGroup($this->plainGroup)->create(['level_id' => null]);

    ($this->runMigration)();

    expect($customer->fresh()->level_id)->toBe(LoyaltyLevel::base()->id)
        ->and($customer->fresh()->level_locked)->toBeFalse();
});

it('moves customers of a cheque group to a locked starter level', function (): void {
    $plain = Customer::factory()->inGroup($this->plainGroup)->create(['level_id' => null]);
    $cheque = Customer::factory()->inGroup($this->chequeGroup)->create(['level_id' => null]);

    ($this->runMigration)();

    $starter = LoyaltyLevel::query()->where('name', 'پایه چکی')->sole();

    expect($starter->cheque_limit_rial)->toBeGreaterThan(0)
        ->and($starter->min_points)->toBeGreaterThan(0)
        ->and($cheque->fresh()->level_id)->toBe($starter->id)
        ->and($cheque->fresh()->level_locked)->toBeTrue()
        ->and($plain->fresh()->level_id)->toBe(LoyaltyLevel::base()->id);
});

it('creates no starter level when nobody is in a cheque group', function (): void {
    Customer::factory()->inGroup($this->plainGroup)->create(['level_id' => null]);

    ($this->runMigration)();

    expect(LoyaltyLevel::query()->where('name', 'پایه چکی')->exists())->toBeFalse();
});

it('is safe to run twice', function (): void {
    Customer::factory()->inGroup($this->chequeGroup)->create(['level_id' => null]);

    ($this->runMigration)();
    $levels = LoyaltyLevel::query()->count();
    ($this->runMigration)();

    expect(LoyaltyLevel::query()->count())->toBe($levels);
});
