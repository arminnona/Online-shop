<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\Customer;
use App\Models\Owner;
use App\Models\Settlement;
use App\Models\StockLot;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

/**
 * پنل شریک (OPEN_ISSUES P1): حساب با موبایل به شریک وصل می‌شود و شریک فقط
 * داده خودش را می‌بیند.
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->admin = User::factory()->staff()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);
});

it('links a partner account by mobile and refuses a customer number', function (): void {
    Sanctum::actingAs($this->admin);
    $owner = Owner::factory()->create(['name' => 'شریک آزمون']);

    $this->putJson("/api/v1/admin/owners/{$owner->id}", [
        'name' => $owner->name, 'type' => $owner->type->value, 'account_mobile' => '۰۹۱۲۱۲۳۴۵۶۷',
    ])->assertOk()->assertJsonPath('data.owner.account_mobile', '09121234567');

    expect(User::query()->where('mobile', '09121234567')->value('type')->value)->toBe('partner');

    $customer = Customer::factory()->create();
    $this->putJson("/api/v1/admin/owners/{$owner->id}", [
        'name' => $owner->name, 'type' => $owner->type->value, 'account_mobile' => $customer->user->mobile,
    ])->assertUnprocessable()->assertJsonValidationErrors('account_mobile');

    // رشتهٔ خالی حساب را جدا می‌کند.
    $this->putJson("/api/v1/admin/owners/{$owner->id}", [
        'name' => $owner->name, 'type' => $owner->type->value, 'account_mobile' => '',
    ])->assertOk()->assertJsonPath('data.owner.account_mobile', null);
});

it('sets a password for the partner account, only once a mobile is linked', function (): void {
    Sanctum::actingAs($this->admin);
    $owner = Owner::factory()->create(['name' => 'شریک رمزدار']);

    $this->putJson("/api/v1/admin/owners/{$owner->id}", [
        'name' => $owner->name, 'type' => $owner->type->value, 'account_password' => 'secret-123',
    ])->assertUnprocessable()->assertJsonValidationErrors('account_password');

    $this->putJson("/api/v1/admin/owners/{$owner->id}", [
        'name' => $owner->name, 'type' => $owner->type->value,
        'account_mobile' => '09121112233', 'account_password' => 'secret-123',
    ])->assertOk()->assertJsonPath('data.owner.account_has_password', true);

    // ویرایش بعدی بی رمز، رمز را نگه می‌دارد.
    $this->putJson("/api/v1/admin/owners/{$owner->id}", [
        'name' => $owner->name, 'type' => $owner->type->value, 'account_password' => '',
    ])->assertOk()->assertJsonPath('data.owner.account_has_password', true);

    $user = User::query()->where('mobile', '09121112233')->firstOrFail();
    expect(Hash::check('secret-123', $user->password))->toBeTrue();
});

it('shows a partner only their own stock and settlements', function (): void {
    $mine = Owner::factory()->create();
    $other = Owner::factory()->create();
    $partner = User::factory()->partner()->create();
    $mine->update(['user_id' => $partner->id]);

    StockLot::factory()->ownedBy($mine)->holding(5)->create(['unit_cost_rial' => 100_000]);
    StockLot::factory()->ownedBy($other)->holding(9)->create(['unit_cost_rial' => 100_000]);
    Settlement::query()->create(['owner_id' => $other->id, 'amount_rial' => 1, 'created_by' => $this->admin->id]);

    Sanctum::actingAs($partner);

    $this->getJson('/api/v1/partner/statement')
        ->assertOk()
        ->assertJsonPath('data.owner.id', $mine->id)
        ->assertJsonCount(1, 'data.remaining_stock')
        ->assertJsonPath('data.remaining_stock.0.on_hand', 5);

    $this->getJson('/api/v1/partner/settlements')->assertOk()->assertJsonCount(0, 'data');
    $this->get('/api/v1/partner/statement?export=1')->assertOk();
});

it('refuses customers and unlinked partner accounts', function (): void {
    Sanctum::actingAs(Customer::factory()->create()->user);
    $this->getJson('/api/v1/partner/statement')->assertForbidden();

    Sanctum::actingAs(User::factory()->partner()->create());
    $this->getJson('/api/v1/partner/statement')->assertForbidden();

    // ادمین هم از این مسیر صورت‌حساب کسی را نمی‌بیند؛ گزارش خودش را دارد.
    Sanctum::actingAs($this->admin);
    $this->getJson('/api/v1/partner/statement')->assertForbidden();
});

it('lets a partner log in with the password the admin set', function (): void {
    Sanctum::actingAs($this->admin);
    $owner = Owner::factory()->create(['name' => 'شریک ورود']);
    $this->putJson("/api/v1/admin/owners/{$owner->id}", [
        'name' => $owner->name, 'type' => $owner->type->value,
        'account_mobile' => '09124445566', 'account_password' => 'secret-123',
    ])->assertOk();

    app('auth')->forgetGuards();

    $this->postJson('/api/v1/shop/auth/login', ['identifier' => '09124445566', 'password' => 'secret-123'])
        ->assertOk()
        ->assertJsonPath('data.user.type', 'partner');
});
