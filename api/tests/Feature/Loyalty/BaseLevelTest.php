<?php

declare(strict_types=1);

use App\Domain\Identity\AuthService;
use App\Models\Customer;
use App\Models\LoyaltyLevel;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\LoyaltyLevelSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;

/**
 * سطح پایه همیشه هست و مشتری تازه در آن شروع می‌کند.
 *
 * @see docs/LOYALTY_PLAN.md
 */
it('seeds one base level with zero points and zero cheque limit', function (): void {
    $this->seed(LoyaltyLevelSeeder::class);

    $base = LoyaltyLevel::base();

    expect($base->min_points)->toBe(0)
        ->and($base->cheque_limit_rial)->toBe(0)
        ->and($base->isBase())->toBeTrue();
});

it('is safe to seed twice and does not undo an admin edit', function (): void {
    $this->seed(LoyaltyLevelSeeder::class);
    LoyaltyLevel::base()->update(['name' => 'شروع']);
    $count = LoyaltyLevel::query()->count();

    $this->seed(LoyaltyLevelSeeder::class);

    expect(LoyaltyLevel::query()->count())->toBe($count)
        ->and(LoyaltyLevel::base()->name)->toBe('شروع');
});

it('explains itself when the base level is missing', function (): void {
    // این حالت خطای پیکربندی است، نه حالت عادی، پس نباید بی‌صدا رد شود.
    LoyaltyLevel::query()->where('min_points', 0)->delete();

    expect(fn () => LoyaltyLevel::base())
        ->toThrow(RuntimeException::class, 'php artisan db:seed');
});

it('will not let the database hold two levels at the same points', function (): void {
    LoyaltyLevel::factory()->atPoints(100)->create();

    expect(fn () => LoyaltyLevel::factory()->atPoints(100)->create())
        ->toThrow(QueryException::class);
});

it('enforces a non-negative cheque limit in the database', function (): void {
    expect(fn () => LoyaltyLevel::factory()->withChequeLimit(-1)->create())
        ->toThrow(QueryException::class);
});

it('enforces non-negative points in the database', function (): void {
    expect(fn () => LoyaltyLevel::factory()->atPoints(-5)->create())
        ->toThrow(QueryException::class);
});

it('enforces a non-negative cheque limit override in the database', function (): void {
    $customer = Customer::factory()->create();

    expect(fn () => $customer->forceFill(['cheque_limit_override_rial' => -1])->save())
        ->toThrow(QueryException::class);
});

it('refuses to delete a level that customers are on, at the database level', function (): void {
    $level = LoyaltyLevel::factory()->create();
    Customer::factory()->create(['level_id' => $level->id]);

    expect(fn () => $level->delete())->toThrow(QueryException::class);
});

it('puts a newly registered customer on the base level', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(LoyaltyLevelSeeder::class);

    $user = app(AuthService::class)->registerCustomer('09121234567');

    $customer = Customer::query()->where('user_id', $user->id)->sole();

    expect($customer->level_id)->toBe(LoyaltyLevel::base()->id)
        ->and($customer->level_locked)->toBeFalse()
        ->and($customer->cheque_limit_override_rial)->toBeNull();
});

it('fails loudly instead of registering a customer without a base level', function (): void {
    $this->seed(CustomerGroupSeeder::class);
    LoyaltyLevel::query()->where('min_points', 0)->delete();

    expect(fn () => app(AuthService::class)->registerCustomer('09121234567'))
        ->toThrow(RuntimeException::class);
});
