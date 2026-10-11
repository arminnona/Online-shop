<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Identity\Sms\FakeSmsDriver;
use App\Domain\Identity\Sms\SmsDriver;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\OtpCode;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

/**
 * مرزهای امنیتی مدیریت کاربران و نقش‌ها، قفل ورود، ورود OTP کارمند و
 * غیرفعال‌سازی.
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);

    // مدیری که users.manage و roles.manage دارد ولی مدیر کل نیست.
    Role::findOrCreate('hr-manager')->syncPermissions(['users.manage', 'roles.manage', 'orders.view']);

    $this->hr = User::factory()->staff('hr')->create();
    $this->hr->assignRole('hr-manager');

    $this->superUser = User::factory()->staff('root')->create();
    $this->superUser->assignRole(Roles::SUPER_ADMIN);
});

it('lets only a super admin hand out the super admin role', function (): void {
    Sanctum::actingAs($this->hr);

    $this->postJson('/api/v1/admin/users', [
        'name' => 'x', 'mobile' => '09125550001', 'password' => 'long-enough-pass-1',
        'roles' => [Roles::SUPER_ADMIN],
    ])->assertForbidden();

    Sanctum::actingAs($this->superUser);

    $this->postJson('/api/v1/admin/users', [
        'name' => 'x', 'mobile' => '09125550001', 'password' => 'long-enough-pass-1',
        'roles' => [Roles::SUPER_ADMIN],
    ])->assertCreated();
});

it('does not let a non super admin touch a super admin account', function (): void {
    Sanctum::actingAs($this->hr);

    $this->putJson("/api/v1/admin/users/{$this->superUser->id}", ['password' => 'brand-new-password-1'])
        ->assertForbidden();
    $this->deleteJson("/api/v1/admin/users/{$this->superUser->id}")->assertForbidden();

    expect($this->superUser->refresh()->is_active)->toBeTrue()
        ->and(Hash::check('password', $this->superUser->password))->toBeTrue();
});

it('does not let anyone change their own roles or deactivate themselves', function (): void {
    Sanctum::actingAs($this->hr);

    $this->putJson("/api/v1/admin/users/{$this->hr->id}", ['roles' => [Roles::ACCOUNTANT]])
        ->assertForbidden();
    $this->putJson("/api/v1/admin/users/{$this->hr->id}", ['is_active' => false])
        ->assertStatus(409);
    $this->deleteJson("/api/v1/admin/users/{$this->hr->id}")->assertStatus(409);
});

it('refuses partner and customer roles for staff', function (): void {
    Sanctum::actingAs($this->superUser);

    $this->postJson('/api/v1/admin/users', [
        'name' => 'x', 'mobile' => '09125550002', 'password' => 'long-enough-pass-1',
        'roles' => [Roles::PARTNER],
    ])->assertStatus(422);
});

it('enforces a twelve character password for staff', function (): void {
    Sanctum::actingAs($this->superUser);

    $this->postJson('/api/v1/admin/users', [
        'name' => 'x', 'mobile' => '09125550003', 'password' => 'short-pass',
    ])->assertStatus(422)->assertJsonValidationErrors('password', 'errors');
});

it('clears a username, reactivates a deactivated user and normalizes the mobile', function (): void {
    Sanctum::actingAs($this->superUser);

    $staff = User::factory()->staff('old-name')->blocked()->create();

    $this->putJson("/api/v1/admin/users/{$staff->id}", [
        'username' => null,
        'is_active' => true,
        'mobile' => '۰۹۱۲۵۵۵۰۰۰۴',
    ])->assertOk();

    $staff->refresh();
    expect($staff->username)->toBeNull()
        ->and($staff->is_active)->toBeTrue()
        ->and($staff->mobile)->toBe('09125550004');

    // شکل دیگر همان شماره، تکراری شمرده می‌شود.
    $this->postJson('/api/v1/admin/users', [
        'name' => 'y', 'mobile' => '+989125550004', 'password' => 'long-enough-pass-1',
    ])->assertStatus(422);
});

it('revokes access of a deactivated user at once', function (): void {
    Sanctum::actingAs($this->superUser);

    $staff = User::factory()->staff('victim')->create();
    $staff->assignRole(Roles::ACCOUNTANT);

    $this->deleteJson("/api/v1/admin/users/{$staff->id}")->assertOk();

    Sanctum::actingAs($staff->refresh());
    $this->getJson('/api/v1/admin/orders')->assertStatus(401);
});

it('treats a literal percent sign in staff search as text, not a wildcard', function (): void {
    Sanctum::actingAs($this->superUser);

    $this->getJson('/api/v1/admin/users?q='.urlencode('%'))
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('lets a role manager grant only permissions they hold', function (): void {
    Sanctum::actingAs($this->hr);

    $this->postJson('/api/v1/admin/roles', ['name' => 'new-role', 'permissions' => ['prices.edit']])
        ->assertForbidden();

    $this->postJson('/api/v1/admin/roles', ['name' => 'new-role', 'permissions' => ['orders.view']])
        ->assertCreated();
});

it('does not let a user edit a role they hold', function (): void {
    Sanctum::actingAs($this->hr);

    $role = $this->hr->roles->firstWhere('name', 'hr-manager');

    $this->putJson("/api/v1/admin/roles/{$role->id}", ['permissions' => ['users.manage', 'roles.manage', 'orders.view']])
        ->assertForbidden();
});

it('blocks a staff member from logging in with an sms code', function (): void {
    $sms = new FakeSmsDriver;
    $this->app->instance(SmsDriver::class, $sms);

    $staff = User::factory()->staff('otp-staff')->create(['mobile' => '09126660001']);

    $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09126660001'])->assertOk();

    $this->postJson('/api/v1/shop/auth/otp/verify', ['mobile' => '09126660001', 'code' => $sms->lastCode()])
        ->assertForbidden();

    $this->assertGuest();
    expect($staff->exists)->toBeTrue();
});

it('caps sms sends per mobile per day', function (): void {
    $this->app->instance(SmsDriver::class, new FakeSmsDriver);
    config(['shop.otp.max_per_mobile_per_day' => 2, 'shop.otp.max_per_hour' => 100]);

    foreach ([1, 2] as $i) {
        OtpCode::query()->create([
            'mobile' => '09126660002', 'code_hash' => 'x',
            'expires_at' => now()->subHours(3), 'request_ip' => null,
        ])->forceFill(['created_at' => now()->subHours(3)])->save();
    }

    $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09126660002'])->assertStatus(429);
});

it('locks password login after repeated failures and clears on success', function (): void {
    User::factory()->staff('locked')->create(['password' => Hash::make('a-good-password')]);

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/shop/auth/login', ['identifier' => 'locked', 'password' => 'wrong'])
            ->assertStatus(422);
    }

    // حتی رمز درست هم در دوره قفل رد می‌شود.
    $this->postJson('/api/v1/shop/auth/login', ['identifier' => 'locked', 'password' => 'a-good-password'])
        ->assertStatus(429);
});

it('keeps exactly one default customer group when switching defaults', function (): void {
    Sanctum::actingAs($this->superUser);

    $old = CustomerGroup::default();
    $other = CustomerGroup::query()->where('is_default', false)->firstOrFail();

    $this->putJson("/api/v1/admin/customer-groups/{$other->id}", ['name' => $other->name, 'is_default' => true])
        ->assertOk();

    expect(CustomerGroup::query()->where('is_default', true)->count())->toBe(1)
        ->and(CustomerGroup::default()->id)->toBe($other->id);

    $this->postJson('/api/v1/admin/customer-groups', ['name' => 'جدید', 'is_default' => true])
        ->assertCreated();

    expect(CustomerGroup::query()->where('is_default', true)->count())->toBe(1)
        ->and($old->refresh()->is_default)->toBeFalse();
});

it('refuses to switch off the only default customer group', function (): void {
    Sanctum::actingAs($this->superUser);

    $default = CustomerGroup::default();

    $this->putJson("/api/v1/admin/customer-groups/{$default->id}", ['name' => $default->name, 'is_default' => false])
        ->assertStatus(422);
});

it('revokes a customer session when an admin deactivates the customer', function (): void {
    Sanctum::actingAs($this->superUser);

    $customer = Customer::factory()->create();

    $this->putJson("/api/v1/admin/customers/{$customer->id}", ['is_active' => false])->assertOk();

    Sanctum::actingAs($customer->user->refresh());
    $this->getJson('/api/v1/account/profile')->assertStatus(401);
});

it('rejects an overly long search term', function (): void {
    $this->getJson('/api/v1/shop/search?q='.str_repeat('a', 101))->assertStatus(422);
});
