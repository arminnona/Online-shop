<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * ابزارهای میز کار ادمین: جستجوی سراسری، ساخت مشتری، نمای کلی مشتری.
 */
beforeEach(function (): void {
    $this->withCredentials();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->asRole = function (string $role): User {
        $user = User::factory()->create();
        $user->assignRole($role);
        Sanctum::actingAs($user);

        return $user;
    };
});

describe('global search', function (): void {
    it('finds orders, customers and products in one call', function (): void {
        $placed = placeTestOrder();
        $placed['customer']->user->update(['name' => 'رضا نمونه']);
        $placed['product']->update(['name' => 'رضایی کالا']);

        ($this->asRole)(Roles::SUPER_ADMIN);

        $groups = collect($this->getJson('/api/v1/admin/search?q='.urlencode('رضا'))->assertOk()->json('data.groups'))->keyBy('key');

        expect($groups['customers']['items'][0]['title'])->toBe('رضا نمونه')
            ->and($groups['customers']['items'][0]['href'])->toBe('/admin/customers?open='.$placed['customer']->id)
            ->and($groups['products']['items'][0]['title'])->toBe('رضایی کالا');

        $byNumber = collect($this->getJson('/api/v1/admin/search?q='.substr($placed['order']->number, -6))->json('data.groups'))->keyBy('key');

        expect($byNumber['orders']['items'][0]['title'])->toBe($placed['order']->number)
            ->and($byNumber['orders']['items'][0]['href'])->toBe('/admin/orders?q='.$placed['order']->number);
    });

    it('only returns the groups the staff member may see', function (): void {
        $placed = placeTestOrder();

        // انباردار سفارش و کالا می‌بیند، مشتری نه.
        ($this->asRole)(Roles::WAREHOUSE_KEEPER);

        $groups = collect($this->getJson('/api/v1/admin/search?q='.urlencode($placed['product']->name))->assertOk()->json('data.groups'))->pluck('key')->all();

        expect($groups)->toContain('products')->not->toContain('customers');
    });

    it('ignores a too-short term and stays behind the login', function (): void {
        ($this->asRole)(Roles::SUPER_ADMIN);

        expect($this->getJson('/api/v1/admin/search?q=ر')->json('data.groups'))->toBe([]);
    });

    it('refuses a customer or a guest', function (): void {
        $this->getJson('/api/v1/admin/search?q=ab')->assertUnauthorized();

        Sanctum::actingAs(Customer::factory()->create()->user);
        $this->getJson('/api/v1/admin/search?q=ab')->assertForbidden();
    });
});

describe('creating a customer', function (): void {
    it('creates an account that logs in by SMS, in the chosen group', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);
        $group = CustomerGroup::factory()->create();

        $response = $this->postJson('/api/v1/admin/customers', [
            'name' => 'مشتری تلفنی',
            'mobile' => '۰۹۱۲۳۴۵۶۷۸۹',
            'group_id' => $group->id,
            'national_id' => '۰۴۹۹۳۷۰۸۹۹',
        ])->assertCreated();

        $customer = Customer::query()->findOrFail($response->json('data.customer.id'));

        expect($customer->user->mobile)->toBe('09123456789')
            ->and($customer->user->name)->toBe('مشتری تلفنی')
            ->and($customer->user->password)->toBeNull()
            ->and($customer->group_id)->toBe($group->id)
            ->and($customer->national_id)->toBe('0499370899');
    });

    it('does not make a second account for the same mobile and says which one it is', function (): void {
        $existing = Customer::factory()->create();

        ($this->asRole)(Roles::SALES_MANAGER);

        $response = $this->postJson('/api/v1/admin/customers', [
            'name' => 'تکراری', 'mobile' => $existing->user->mobile,
        ])->assertUnprocessable();

        expect($response->json('meta.existing_customer_id'))->toBe($existing->id)
            ->and(User::query()->where('mobile', $existing->user->mobile)->count())->toBe(1);
    });

    it('refuses a bad mobile and needs the edit permission', function (): void {
        ($this->asRole)(Roles::SALES_MANAGER);

        $this->postJson('/api/v1/admin/customers', ['name' => 'الف', 'mobile' => '123'])->assertUnprocessable();

        ($this->asRole)(Roles::ACCOUNTANT);

        $this->postJson('/api/v1/admin/customers', ['name' => 'الف ب', 'mobile' => '09120000001'])->assertForbidden();
    });
});

describe('the customer overview', function (): void {
    it('summarises cheque standing, open orders, tickets and the cart', function (): void {
        $placed = placeTestOrder();

        ($this->asRole)(Roles::SUPER_ADMIN);

        $overview = $this->getJson("/api/v1/admin/customers/{$placed['customer']->id}")
            ->assertOk()->json('data.overview');

        expect($overview)->toHaveKeys(['level_name', 'cheque', 'awaiting_payment_orders', 'open_tickets', 'cart_items'])
            ->and($overview['awaiting_payment_orders'])->toBe(1)
            ->and($overview['open_tickets'])->toBe(0)
            ->and($overview['cheque'])->toHaveKeys(['eligible', 'limit_rial', 'available_rial', 'open_count', 'bounced_count']);
    });
});

it('has the Product model for the search group', function (): void {
    expect(class_exists(Product::class))->toBeTrue();
});
