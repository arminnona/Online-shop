<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\CustomerGroup;
use Database\Seeders\CustomerGroupSeeder;
use Illuminate\Database\QueryException;

it('seeds a single default group named عمومی', function (): void {
    $this->seed(CustomerGroupSeeder::class);

    $default = CustomerGroup::default();

    expect($default->name)->toBe('عمومی');
    expect(CustomerGroup::query()->where('is_default', true)->count())->toBe(1);
});

it('is safe to seed twice without duplicating groups', function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $count = CustomerGroup::query()->count();

    $this->seed(CustomerGroupSeeder::class);

    expect(CustomerGroup::query()->count())->toBe($count);
});

it('will not let the database hold two default groups', function (): void {
    // این قاعده در دیتابیس است، نه فقط در کد: یک ایندکس یکتای شرطی.
    CustomerGroup::factory()->create(['is_default' => true]);

    expect(fn () => CustomerGroup::factory()->create(['is_default' => true]))
        ->toThrow(QueryException::class);
});

it('explains itself when the default group is missing', function (): void {
    // این حالت خطای پیکربندی است، نه حالت عادی، پس نباید بی‌صدا رد شود.
    expect(fn () => CustomerGroup::default())
        ->toThrow(RuntimeException::class, 'php artisan db:seed');
});

it('refuses to delete a group that still has customers', function (): void {
    $this->seed(CustomerGroupSeeder::class);

    $group = CustomerGroup::factory()->create();
    Customer::factory()->inGroup($group)->create();

    // restrictOnDelete جلوی بی‌گروه ماندن مشتری را می‌گیرد.
    expect(fn () => $group->delete())->toThrow(QueryException::class);
});

it('stores the credit rate in basis points and reads it back as percent', function (): void {
    $this->seed(CustomerGroupSeeder::class);

    $customer = Customer::factory()->withCreditRate(2.5)->create();

    expect($customer->credit_rate_bp)->toBe(250);
    expect($customer->creditRatePercent())->toBe(2.5);
});

it('defaults the credit rate to zero', function (): void {
    $this->seed(CustomerGroupSeeder::class);

    expect(Customer::factory()->create()->credit_rate_bp)->toBe(0);
});
