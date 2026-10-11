<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Identity\Sms\FakeSmsDriver;
use App\Domain\Identity\Sms\SmsDriver;
use App\Domain\Identity\UserType;
use App\Models\Customer;
use App\Models\OtpCode;
use App\Models\User;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);

    // درایور جعلی نگه می‌دارد چه پیامی به چه شماره‌ای رفت. تست نمی‌تواند
    // کد را از دیتابیس بخواند، چون فقط هش ذخیره می‌شود.
    $this->sms = new FakeSmsDriver;
    $this->app->instance(SmsDriver::class, $this->sms);
});

function requestCode(string $mobile = '09121112233'): string
{
    test()->postJson('/api/v1/shop/auth/otp/request', ['mobile' => $mobile])->assertOk();

    return test()->sms->lastCode();
}

it('sends a code and says when it expires', function (): void {
    $response = $this->postJson('/api/v1/shop/auth/otp/request', [
        'mobile' => '09121112233',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.expires_in_seconds', 120)
        ->assertJsonPath('data.resend_after_seconds', 120)
        ->assertJsonPath('data.code_length', 6);

    // شماره کامل در پاسخ نیست، فقط شکل ماسک‌شده.
    expect($response->json('data.mobile'))->toBe('0912***2233');
    expect($this->sms->count())->toBe(1);
});

it('never stores the code itself, only a hash', function (): void {
    $code = requestCode();

    $row = OtpCode::query()->firstOrFail();

    expect($row->code_hash)->not->toBe($code);
    expect(Hash::check($code, $row->code_hash))->toBeTrue();
});

it('does not reveal whether the number already has an account', function (): void {
    $existing = User::factory()->create(['mobile' => '09121112233']);

    $withAccount = $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09121112233']);
    $withoutAccount = $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09124445566']);

    // اگر پاسخ‌ها فرق داشتند، می‌شد فهمید چه کسی مشتری این فروشگاه است.
    expect($withAccount->json('data.expires_in_seconds'))
        ->toBe($withoutAccount->json('data.expires_in_seconds'));
    expect($existing->exists)->toBeTrue();
});

it('accepts a mobile number in any shape', function (string $input): void {
    $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => $input])->assertOk();

    expect($this->sms->last()['mobile'])->toBe('09121112233');
})->with(['09121112233', '+989121112233', '۰۹۱۲۱۱۱۲۲۳۳', '0912 111 2233']);

it('rejects a number that is not an Iranian mobile', function (): void {
    $response = $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '02112345678']);

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
    expect($this->sms->count())->toBe(0);
});

it('logs a guest in and creates the account in the default group', function (): void {
    $code = requestCode();

    $response = $this->postJson('/api/v1/shop/auth/otp/verify', [
        'mobile' => '09121112233',
        'code' => $code,
    ]);

    $response->assertOk()
        ->assertJsonPath('data.user.mobile', '09121112233')
        ->assertJsonPath('data.user.type', 'customer')
        ->assertJsonPath('data.user.customer.group_name', 'عمومی')
        ->assertJsonPath('data.user.name', null)
        ->assertJsonPath('data.user.has_password', false);

    $user = User::query()->where('mobile', '09121112233')->firstOrFail();

    expect($user->type)->toBe(UserType::Customer);
    expect($user->hasRole(Roles::CUSTOMER))->toBeTrue();
    expect(Customer::query()->where('user_id', $user->id)->exists())->toBeTrue();
    $this->assertAuthenticatedAs($user);
});

it('accepts the code typed with Persian digits', function (): void {
    $code = requestCode();
    $persian = strtr($code, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);

    $this->postJson('/api/v1/shop/auth/otp/verify', [
        'mobile' => '09121112233',
        'code' => $persian,
    ])->assertOk();
});

it('reuses the existing account instead of creating a second one', function (): void {
    $existing = User::factory()->create(['mobile' => '09121112233', 'name' => 'مشتری قدیمی']);
    Customer::factory()->create(['user_id' => $existing->id]);

    $code = requestCode();

    $this->postJson('/api/v1/shop/auth/otp/verify', [
        'mobile' => '09121112233',
        'code' => $code,
    ])->assertOk()->assertJsonPath('data.user.name', 'مشتری قدیمی');

    expect(User::query()->where('mobile', '09121112233')->count())->toBe(1);
});

it('records the time of login', function (): void {
    $code = requestCode();

    $this->postJson('/api/v1/shop/auth/otp/verify', [
        'mobile' => '09121112233',
        'code' => $code,
    ])->assertOk();

    expect(User::query()->where('mobile', '09121112233')->value('last_login_at'))->not->toBeNull();
});

it('refuses a wrong code and counts the attempt', function (): void {
    requestCode();

    $response = $this->postJson('/api/v1/shop/auth/otp/verify', [
        'mobile' => '09121112233',
        'code' => '00000',
    ]);

    expect($response)->toBeApiError(ErrorCode::OTP_INVALID, 422);
    expect(OtpCode::query()->value('attempts'))->toBe(1);
    $this->assertGuest();
});

it('burns the code after five wrong attempts', function (): void {
    $code = requestCode();

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/shop/auth/otp/verify', [
            'mobile' => '09121112233',
            'code' => '00000',
        ]);
    }

    // حتی کد درست هم دیگر کار نمی‌کند: باید کد تازه بگیرد.
    $response = $this->postJson('/api/v1/shop/auth/otp/verify', [
        'mobile' => '09121112233',
        'code' => $code,
    ]);

    expect($response)->toBeApiError(ErrorCode::OTP_LOCKED, 429);
    $this->assertGuest();
});

it('refuses a code that has expired', function (): void {
    $code = requestCode();

    $this->travel(121)->seconds();

    $response = $this->postJson('/api/v1/shop/auth/otp/verify', [
        'mobile' => '09121112233',
        'code' => $code,
    ]);

    expect($response)->toBeApiError(ErrorCode::OTP_EXPIRED, 422);
});

it('will not let one code be used twice', function (): void {
    $code = requestCode();

    $this->postJson('/api/v1/shop/auth/otp/verify', [
        'mobile' => '09121112233',
        'code' => $code,
    ])->assertOk();

    $this->post('/api/v1/shop/auth/logout')->assertNoContent();

    $response = $this->postJson('/api/v1/shop/auth/otp/verify', [
        'mobile' => '09121112233',
        'code' => $code,
    ]);

    expect($response)->toBeApiError(ErrorCode::OTP_INVALID, 422);
});

it('keeps a blocked account out even with the right code', function (): void {
    User::factory()->blocked()->create(['mobile' => '09121112233']);

    $code = requestCode();

    $response = $this->postJson('/api/v1/shop/auth/otp/verify', [
        'mobile' => '09121112233',
        'code' => $code,
    ]);

    expect($response)->toBeApiError(ErrorCode::ACCOUNT_INACTIVE, 403);
    $this->assertGuest();
});

it('answers with a clear error when the code was never requested', function (): void {
    $response = $this->postJson('/api/v1/shop/auth/otp/verify', [
        'mobile' => '09121112233',
        'code' => '12345',
    ]);

    expect($response)->toBeApiError(ErrorCode::OTP_INVALID, 422);
});

it('tells the caller to wait before sending a second code', function (): void {
    requestCode();

    $response = $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09121112233']);

    expect($response)->toBeApiError(ErrorCode::TOO_MANY_REQUESTS, 429);
    expect($response->json('meta.retry_after_seconds'))->toBeGreaterThan(0);
    expect($this->sms->count())->toBe(1);
});

it('allows a second code once two minutes have passed', function (): void {
    requestCode();

    $this->travel(121)->seconds();

    $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09121112233'])->assertOk();

    expect($this->sms->count())->toBe(2);
});

it('stops at five codes in one hour', function (): void {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09121112233'])->assertOk();
        $this->travel(121)->seconds();
    }

    $response = $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09121112233']);

    expect($response)->toBeApiError(ErrorCode::TOO_MANY_REQUESTS, 429);
    expect($this->sms->count())->toBe(5);
});

it('counts the hourly limit from the database, not the cache', function (): void {
    // اگر شمارش در Redis بود، ریستارت آن محدودیت را پاک می‌کرد.
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09121112233']);
        $this->travel(121)->seconds();
    }

    $this->app['cache']->flush();

    expect($this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09121112233']))
        ->toBeApiError(ErrorCode::TOO_MANY_REQUESTS, 429);
});

it('lets the number send again after the hour has passed', function (): void {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09121112233']);
        $this->travel(121)->seconds();
    }

    $this->travel(1)->hour();

    $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09121112233'])->assertOk();
});

it('counts the limits per number, not globally', function (): void {
    requestCode('09121112233');

    // شماره دیگر نباید از محدودیت شماره اول اثر بگیرد.
    $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09124445566'])->assertOk();

    expect($this->sms->count())->toBe(2);
});

it('answers 503 and creates no code when the SMS service fails', function (): void {
    $this->sms->shouldFail = true;

    $response = $this->postJson('/api/v1/shop/auth/otp/request', ['mobile' => '09121112233']);

    expect($response)->toBeApiError(ErrorCode::SERVICE_UNAVAILABLE, 503);

    // ردیف کد ثبت نمی‌شود، وگرنه کاربر بی‌آنکه پیامکی گرفته باشد دو
    // دقیقه در محدودیت ارسال گیر می‌کرد.
    expect(OtpCode::query()->count())->toBe(0);
});
