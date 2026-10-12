<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;

/**
 * نگهبان: تست‌ها هیچ‌وقت اعتبار واقعی تلگرام یا بله ندارند.
 *
 * کانتینر توسعه توکن و شناسه چت واقعی دارد. یک بار بدون این نگهبان، تست‌هایی
 * که پرداخت یا تیکت می‌ساختند صدها پیام واقعی برای مدیر فرستادند. اگر
 * `phpunit.xml` این متغیرها را خالی نکند یا کسی آن را بردارد، این تست
 * می‌شکند، پیش از آنکه پیامی برود.
 */
it('has no messenger credentials unless a test sets them itself', function (): void {
    foreach ([
        'services.telegram.token',
        'services.telegram.channel_id',
        'services.telegram.admin_chat_id',
        'services.telegram_admin.token',
        'services.bale.token',
        'services.bale.channel_id',
    ] as $key) {
        expect((string) config($key))->toBe('', $key.' must be empty in tests');
    }
});

it('refuses any outgoing request that is not faked', function (): void {
    expect(fn () => Http::get('https://api.telegram.org/botX/getMe'))
        ->toThrow(RuntimeException::class);
});
