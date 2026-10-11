<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

use function Tests\Feature\Ordering\placeTestOrder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->admin = function (array $permissions = ['customers.view', 'customers.edit']): User {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        Sanctum::actingAs($user);

        return $user;
    };
});

it('lists customers with order aggregates and a summary', function (): void {
    ($this->admin)();

    $placed = placeTestOrder();
    $placed['order']->update(['total_rial' => 5_000_000, 'paid_rial' => 2_000_000]);
    $buyer = $placed['customer'];

    $idle = Customer::factory()->create();

    $response = $this->getJson('/api/v1/admin/customers?has_orders=yes')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.id'))->toBe($buyer->id)
        ->and($response->json('data.0.orders_count'))->toBe(1)
        ->and($response->json('data.0.total_purchase_rial'))->toBe(5_000_000)
        ->and($response->json('data.0.outstanding_rial'))->toBe(3_000_000)
        ->and($response->json('data.0.last_order_at'))->not->toBeNull()
        ->and($response->json('meta.summary.total'))->toBe(2)
        ->and($response->json('meta.summary.debtors'))->toBe(1)
        ->and($response->json('meta.summary.total_purchase_rial'))->toBe(5_000_000);

    $none = $this->getJson('/api/v1/admin/customers?has_orders=no')->assertOk();
    expect($none->json('data.0.id'))->toBe($idle->id)->and($none->json('data'))->toHaveCount(1);

    expect($this->getJson('/api/v1/admin/customers?has_debt=1')->json('data'))->toHaveCount(1);
    // ۵۰۰ هزار تومان = ۵ میلیون ریال
    expect($this->getJson('/api/v1/admin/customers?min_total=500000')->json('data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/admin/customers?min_total=500001')->json('data'))->toHaveCount(0);
});

it('does not count cancelled orders in the aggregates', function (): void {
    ($this->admin)();

    $placed = placeTestOrder();
    $placed['order']->update(['stage' => 'cancelled']);

    $row = $this->getJson('/api/v1/admin/customers')->json('data.0');

    expect($row['orders_count'])->toBe(0)->and($row['total_purchase_rial'])->toBe(0);
});

it('searches by name or mobile, filters, sorts and caps per_page', function (): void {
    ($this->admin)();

    $a = Customer::factory()->create();
    $a->user->update(['name' => 'آرمین', 'mobile' => '09120000001']);
    $b = Customer::factory()->create(['credit_rate_bp' => 700]);
    $b->user->update(['name' => 'بابک', 'mobile' => '09120000002', 'is_active' => false]);

    expect($this->getJson('/api/v1/admin/customers?q=آرمین')->json('data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/admin/customers?q=09120000002')->json('data.0.id'))->toBe($b->id);
    expect($this->getJson('/api/v1/admin/customers?is_active=0')->json('data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/admin/customers?credit_rate_min=5')->json('data'))->toHaveCount(1);

    $sorted = $this->getJson('/api/v1/admin/customers?sort=name&dir=asc')->json('data');
    expect($sorted[0]['name'])->toBe('آرمین');

    // ستون نامجاز نادیده گرفته می‌شود و خطا نمی‌دهد.
    $this->getJson('/api/v1/admin/customers?sort=password;drop&dir=zzz')->assertOk();

    expect($this->getJson('/api/v1/admin/customers?per_page=500')->json('meta.per_page'))->toBe(100);
});

it('filters by Jalali registration range', function (): void {
    ($this->admin)();

    $old = Customer::factory()->create();
    $old->forceFill(['created_at' => '2020-01-01 10:00:00'])->save();
    Customer::factory()->create();

    // ۱۳۹۸-۱۰-۱۱ = ۲۰۲۰-۰۱-۰۱
    $r = $this->getJson('/api/v1/admin/customers?registered_from=1398-10-11&registered_to=1398-10-11')->assertOk();
    expect($r->json('data'))->toHaveCount(1)->and($r->json('data.0.id'))->toBe($old->id);
});

it('exports the filtered list as xlsx', function (): void {
    ($this->admin)();
    Customer::factory()->create();

    $this->get('/api/v1/admin/customers/export')->assertOk();
});

it('requires customers.view for the list and export', function (): void {
    ($this->admin)(['orders.view']);

    $this->getJson('/api/v1/admin/customers')->assertForbidden();
    $this->get('/api/v1/admin/customers/export')->assertForbidden();
});

it('updates name, mobile and note, and rejects a duplicate mobile', function (): void {
    ($this->admin)();

    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();

    $this->putJson("/api/v1/admin/customers/{$customer->id}", [
        'name' => 'نام تازه', 'mobile' => '۰۹۱۲۱۲۳۴۵۶۷', 'note' => 'یادداشت',
    ])->assertOk()->assertJsonPath('data.customer.mobile', '09121234567');

    expect($customer->fresh()->note)->toBe('یادداشت');

    $this->putJson("/api/v1/admin/customers/{$customer->id}", ['mobile' => $other->user->mobile])
        ->assertUnprocessable();

    $this->putJson("/api/v1/admin/customers/{$customer->id}", ['name' => ''])->assertOk();
    expect($customer->user->fresh()->name)->toBeNull();
});

it('lets an admin set a password the customer can log in with', function (): void {
    ($this->admin)();

    $customer = Customer::factory()->create();
    $customer->user->createToken('t');

    $this->putJson("/api/v1/admin/customers/{$customer->id}/password", [
        'password' => 'secret-pass-1', 'password_confirmation' => 'different',
    ])->assertUnprocessable();

    $this->putJson("/api/v1/admin/customers/{$customer->id}/password", [
        'password' => 'short', 'password_confirmation' => 'short',
    ])->assertUnprocessable();

    $this->putJson("/api/v1/admin/customers/{$customer->id}/password", [
        'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
    ])->assertOk();

    expect(Hash::check('secret-pass-1', (string) $customer->user->fresh()->password))->toBeTrue()
        ->and($customer->user->tokens()->count())->toBe(0);

    $log = Activity::query()->where('event', 'password_changed')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and(json_encode($log->properties))->not->toContain('secret-pass-1');

    app('auth')->forgetGuards();

    $this->postJson('/api/v1/shop/auth/login', [
        'identifier' => $customer->user->mobile,
        'password' => 'secret-pass-1',
    ])->assertOk()->assertJsonPath('data.user.type', 'customer');
});

it('needs customers.edit to change a password', function (): void {
    ($this->admin)(['customers.view']);
    $customer = Customer::factory()->create();

    $this->putJson("/api/v1/admin/customers/{$customer->id}/password", [
        'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
    ])->assertForbidden();
});

it('falls back to the mobile when a customer has no name', function (): void {
    ($this->admin)();

    $customer = Customer::factory()->create();
    $customer->user->update(['name' => null]);

    expect($customer->user->fresh()->displayName())->toBe($customer->user->mobile);
    $this->getJson("/api/v1/admin/customers/{$customer->id}")->assertOk()
        ->assertJsonPath('data.customer.name', null);
    $this->getJson('/api/v1/admin/customers')->assertOk();
});
