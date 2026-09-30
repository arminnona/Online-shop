<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Identity\UserType;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;

it('creates a super admin from options', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->artisan('shop:create-admin', [
        '--mobile' => '09121112233',
        '--password' => 'super-secret-1',
        '--name' => 'مدیر سیستم',
    ])->assertSuccessful();

    $user = User::query()->where('mobile', '09121112233')->firstOrFail();

    expect($user->type)->toBe(UserType::Staff);
    expect($user->is_active)->toBeTrue();
    expect($user->hasRole(Roles::SUPER_ADMIN))->toBeTrue();
    expect(Hash::check('super-secret-1', $user->password))->toBeTrue();
});

it('normalizes the mobile number it is given', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->artisan('shop:create-admin', [
        '--mobile' => '+98 912 111 2233',
        '--password' => 'super-secret-1',
    ])->assertSuccessful();

    expect(User::query()->where('mobile', '09121112233')->exists())->toBeTrue();
});

it('updates the password of an existing account instead of failing', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $existing = User::factory()->create([
        'mobile' => '09121112233',
        'name' => 'نام قبلی',
    ]);

    $this->artisan('shop:create-admin', [
        '--mobile' => '09121112233',
        '--password' => 'a-new-password',
        '--name' => 'نام تازه',
    ])->assertSuccessful();

    $existing->refresh();

    expect(Hash::check('a-new-password', $existing->password))->toBeTrue();
    expect($existing->hasRole(Roles::SUPER_ADMIN))->toBeTrue();
    // نام حساب موجود عوض نمی‌شود: مدیر ممکن است اسم را از پنل تنظیم کرده باشد.
    expect($existing->name)->toBe('نام قبلی');
    expect(User::query()->where('mobile', '09121112233')->count())->toBe(1);
});

it('refuses a mobile number that is not valid', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->artisan('shop:create-admin', [
        '--mobile' => '02112345678',
        '--password' => 'super-secret-1',
    ])->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('refuses a password shorter than eight characters', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->artisan('shop:create-admin', [
        '--mobile' => '09121112233',
        '--password' => 'short',
    ])->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('refuses to run before the roles exist', function (): void {
    // بدون این بررسی، مدیری ساخته می‌شد که نقش ندارد و وارد پنل نمی‌شود.
    $this->artisan('shop:create-admin', [
        '--mobile' => '09121112233',
        '--password' => 'super-secret-1',
    ])->assertFailed();

    expect(User::query()->count())->toBe(0);
});
