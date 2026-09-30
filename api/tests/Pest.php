<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| تنظیمات تست
|--------------------------------------------------------------------------
| تست‌های Feature از دیتابیس تازه استفاده می‌کنند. تست‌های Unit به
| دیتابیس دست نمی‌زنند تا سریع بمانند — محاسبه‌های ACCOUNTING اینجا
| تست می‌شوند.
|
| @see docs/ARCHITECTURE.md بخش ۶
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/*
|--------------------------------------------------------------------------
| ادعاهای مشترک
|--------------------------------------------------------------------------
*/

/**
 * پاسخ خطا باید قالب { message, code } داشته باشد.
 *
 * @see docs/ARCHITECTURE.md بخش ۵
 */
expect()->extend('toBeApiError', function (string $code, ?int $status = null) {
    /** @var TestResponse $response */
    $response = $this->value;

    if ($status !== null) {
        $response->assertStatus($status);
    }

    $response->assertJsonStructure(['message', 'code']);
    expect($response->json('code'))->toBe($code);

    return $this;
});
