<?php

declare(strict_types=1);

use App\Domain\Identity\Permissions;
use App\Domain\Identity\Roles;
use App\Models\User;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
});

it('logs a staff member in by username', function (): void {
    $staff = User::factory()->staff('anbar')->create([
        'password' => Hash::make('a-good-password'),
    ]);
    $staff->assignRole(Roles::WAREHOUSE_KEEPER);

    $this->postJson('/api/v1/shop/auth/login', [
        'identifier' => 'anbar',
        'password' => 'a-good-password',
    ])->assertOk()
        ->assertJsonPath('data.user.username', 'anbar')
        ->assertJsonPath('data.user.type', 'staff')
        ->assertJsonPath('data.user.roles', [Roles::WAREHOUSE_KEEPER]);

    $this->assertAuthenticatedAs($staff);
});

it('sends the permissions the front end needs to hide dead buttons', function (): void {
    $staff = User::factory()->staff('anbar')->create(['password' => Hash::make('a-good-password')]);
    $staff->assignRole(Roles::WAREHOUSE_KEEPER);

    $response = $this->postJson('/api/v1/shop/auth/login', [
        'identifier' => 'anbar',
        'password' => 'a-good-password',
    ])->assertOk();

    // پنهان کردن دکمه فقط راحتی است؛ بررسی واقعی هر بار سمت API است.
    expect($response->json('data.user.permissions'))->toContain('inventory.receive');
    expect($response->json('data.user.permissions'))->not->toContain('prices.edit');
});

it('sends the super admin every permission, so the panel is not empty', function (): void {
    // مدیر کل فهرست دسترسی ندارد و همه را از Gate::before می‌گیرد. اگر
    // این استثنا نبود، پنل برای او همه دکمه‌ها را پنهان می‌کرد.
    $admin = User::factory()->staff('admin')->create(['password' => Hash::make('a-good-password')]);
    $admin->assignRole(Roles::SUPER_ADMIN);

    $response = $this->postJson('/api/v1/shop/auth/login', [
        'identifier' => 'admin',
        'password' => 'a-good-password',
    ])->assertOk();

    expect($response->json('data.user.permissions'))
        ->toHaveCount(count(Permissions::all()));
});

it('logs in by mobile number too', function (string $identifier): void {
    User::factory()->create([
        'mobile' => '09121112233',
        'password' => Hash::make('a-good-password'),
    ]);

    $this->postJson('/api/v1/shop/auth/login', [
        'identifier' => $identifier,
        'password' => 'a-good-password',
    ])->assertOk();
})->with(['09121112233', '+989121112233', '۰۹۱۲۱۱۱۲۲۳۳']);

it('gives the same error for a wrong password and an unknown account', function (): void {
    User::factory()->create([
        'mobile' => '09121112233',
        'password' => Hash::make('a-good-password'),
    ]);

    $wrongPassword = $this->postJson('/api/v1/shop/auth/login', [
        'identifier' => '09121112233',
        'password' => 'not-the-password',
    ]);

    $unknownAccount = $this->postJson('/api/v1/shop/auth/login', [
        'identifier' => '09129998877',
        'password' => 'not-the-password',
    ]);

    // اگر پیام‌ها فرق داشتند، می‌شد با آزمون‌وخطا فهمید چه شماره‌ای
    // در سیستم حساب دارد.
    expect($wrongPassword)->toBeApiError(ErrorCode::INVALID_CREDENTIALS, 422);
    expect($unknownAccount)->toBeApiError(ErrorCode::INVALID_CREDENTIALS, 422);
    expect($wrongPassword->json('message'))->toBe($unknownAccount->json('message'));
    $this->assertGuest();
});

it('refuses password login for an account that has no password', function (): void {
    // مشتری‌ای که همیشه با کد پیامکی وارد می‌شود رمز ندارد.
    User::factory()->withoutPassword()->create(['mobile' => '09121112233']);

    $response = $this->postJson('/api/v1/shop/auth/login', [
        'identifier' => '09121112233',
        'password' => '',
    ]);

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
    $this->assertGuest();
});

it('keeps a blocked account out even with the right password', function (): void {
    User::factory()->blocked()->create([
        'mobile' => '09121112233',
        'password' => Hash::make('a-good-password'),
    ]);

    $response = $this->postJson('/api/v1/shop/auth/login', [
        'identifier' => '09121112233',
        'password' => 'a-good-password',
    ]);

    expect($response)->toBeApiError(ErrorCode::ACCOUNT_INACTIVE, 403);
    $this->assertGuest();
});

it('answers /me for a signed-in user and 401 for a guest', function (): void {
    $user = User::factory()->create([
        'mobile' => '09121112233',
        'password' => Hash::make('a-good-password'),
    ]);

    expect($this->getJson('/api/v1/shop/auth/me'))
        ->toBeApiError(ErrorCode::UNAUTHENTICATED, 401);

    $this->actingAs($user);

    $this->getJson('/api/v1/shop/auth/me')->assertOk()
        ->assertJsonPath('data.user.id', $user->id);
});

it('logs the user out and stops answering /me', function (): void {
    User::factory()->create([
        'mobile' => '09121112233',
        'password' => Hash::make('a-good-password'),
    ]);

    // ورود واقعی از راه endpoint، نه actingAs: actingAs کاربر را روی
    // نگهبان همین نمونه برنامه ثابت می‌کند و خروج را بی‌اثر نشان می‌دهد.
    $this->postJson('/api/v1/shop/auth/login', [
        'identifier' => '09121112233',
        'password' => 'a-good-password',
    ])->assertOk();

    $this->getJson('/api/v1/shop/auth/me')->assertOk();

    $this->postJson('/api/v1/shop/auth/logout')->assertNoContent();

    expect($this->getJson('/api/v1/shop/auth/me'))
        ->toBeApiError(ErrorCode::UNAUTHENTICATED, 401);
});

it('never returns the password hash', function (): void {
    $user = User::factory()->create([
        'mobile' => '09121112233',
        'password' => Hash::make('a-good-password'),
    ]);

    $this->actingAs($user);

    $body = $this->getJson('/api/v1/shop/auth/me')->assertOk()->json();

    expect(json_encode($body))->not->toContain('$2y$');
});
