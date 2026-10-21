<?php

declare(strict_types=1);

use App\Domain\Identity\Sms\MelipayamakSmsDriver;
use App\Domain\Identity\Sms\SmsDeliveryException;
use App\Domain\Identity\Sms\SmsDriver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * درایور ملی پیامک. به شبکه نمی‌رود: `Http::fake`.
 *
 * رمز و کلید نباید در لاگ یا پیام خطا بیایند، و صفرهای ابتدای کد باید بمانند.
 */
const MP_TEMPLATE_URL = 'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber';
const MP_OTP_URL = 'https://rest.payamak-panel.com/api/SendSMS/SendOtp';

function melipayamak(?int $bodyId = 777, string $from = ''): MelipayamakSmsDriver
{
    return new MelipayamakSmsDriver('09120000000', 'SECRET-API-KEY', $from, $bodyId);
}

function mpOk(): array
{
    return ['Value' => '2670347202260508', 'RetStatus' => 1, 'StrRetStatus' => 'Ok'];
}

it('sends the code through the approved template, keeping leading zeros', function (): void {
    Http::fake([MP_TEMPLATE_URL => Http::response(mpOk())]);

    melipayamak()->sendOtp('09121112233', '012345', 'متن کامل');

    Http::assertSent(fn (Request $r): bool => $r->url() === MP_TEMPLATE_URL
        && $r['username'] === '09120000000'
        && $r['password'] === 'SECRET-API-KEY'
        && $r['to'] === '09121112233'
        && $r['bodyId'] === 777
        && $r['text'] === '012345');
});

it('uses the OTP service with the sender number when there is no template', function (): void {
    Http::fake([MP_OTP_URL => Http::response(mpOk())]);

    melipayamak(null, '5000123')->sendOtp('09121112233', '654321', 'متن');

    Http::assertSent(fn (Request $r): bool => $r->url() === MP_OTP_URL
        && $r['from'] === '5000123'
        && $r['to'] === '09121112233'
        && $r['code'] === '654321');
});

it('refuses to send without a template or a sender number', function (): void {
    Http::fake();

    expect(fn () => melipayamak(null, '')->sendOtp('09121112233', '123456', 'x'))
        ->toThrow(SmsDeliveryException::class);

    Http::assertNothingSent();
});

it('fails with a generic message and never leaks the password or the full number', function (): void {
    Http::fake([MP_TEMPLATE_URL => Http::response(['Value' => '110', 'RetStatus' => 0])]);

    $logged = [];
    Log::listen(function ($event) use (&$logged): void {
        $logged[] = $event->message.json_encode($event->context);
    });

    try {
        melipayamak()->sendOtp('09121112233', '123456', 'x');
        $this->fail('should have thrown');
    } catch (SmsDeliveryException $e) {
        expect($e->getMessage())->not->toContain('SECRET-API-KEY')->not->toContain('09121112233');
    }

    $text = implode(' ', $logged);
    expect($text)->toContain('110')
        ->not->toContain('SECRET-API-KEY')
        ->not->toContain('09121112233');
});

it('treats a connection error and an http error as a delivery failure', function (): void {
    Http::fake([MP_TEMPLATE_URL => Http::response('', 500)]);
    expect(fn () => melipayamak()->sendOtp('09121112233', '123456', 'x'))
        ->toThrow(SmsDeliveryException::class);

    Http::fake([MP_TEMPLATE_URL => fn () => throw new ConnectionException('timeout')]);
    expect(fn () => melipayamak()->sendOtp('09121112233', '123456', 'x'))
        ->toThrow(SmsDeliveryException::class);
});

it('does not send free text, so callers fall back to their own handling', function (): void {
    Http::fake();

    expect(fn () => melipayamak()->send('09121112233', 'یادآور'))
        ->toThrow(SmsDeliveryException::class);

    Http::assertNothingSent();
});

it('is selected by SMS_DRIVER=melipayamak and allowed in production', function (): void {
    config([
        'shop.sms.driver' => 'melipayamak',
        'shop.sms.melipayamak.username' => 'u',
        'shop.sms.melipayamak.password' => 'p',
        'shop.sms.melipayamak.body_id' => '12',
    ]);
    $this->app['env'] = 'production';
    $this->app->forgetInstance(SmsDriver::class);

    expect(app(SmsDriver::class)->name())->toBe('melipayamak');
});
