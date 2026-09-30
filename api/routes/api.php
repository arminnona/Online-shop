<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Shop\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| مسیرهای API
|--------------------------------------------------------------------------
| همه endpointها زیر /api/v1 هستند و به چهار گروه تقسیم می‌شوند:
|
|   shop/    عمومی (مهمان قیمت پایه را می‌بیند)
|   account/ مشتری وارد‌شده
|   partner/ شریک
|   admin/   کارمند، با بررسی دسترسی در هر endpoint
|
| دسترسی همیشه سمت API بررسی می‌شود. پنهان کردن دکمه در فرانت فقط برای
| راحتی است، نه امنیت.
|
| @see docs/ARCHITECTURE.md بخش ۵
*/

Route::prefix('v1')->group(function (): void {

    // سلامت سرویس: اتصال دیتابیس و Redis را چک می‌کند.
    Route::get('health', HealthController::class)->name('health');

    // ─── عمومی ──────────────────────────────────────────────────────
    Route::prefix('shop')->name('shop.')->group(function (): void {

        Route::prefix('auth')->name('auth.')->group(function (): void {
            /*
             | محدودیت نرخ دو لایه دارد: اینجا روی IP، تا یک ربات نتواند
             | صدها شماره را امتحان کند؛ و در OtpService روی شماره، طبق
             | SPEC بخش ۱.
             */
            Route::post('otp/request', [AuthController::class, 'requestOtp'])
                ->middleware('throttle:10,1')
                ->name('otp.request');

            Route::post('otp/verify', [AuthController::class, 'verifyOtp'])
                ->middleware('throttle:20,1')
                ->name('otp.verify');

            Route::post('login', [AuthController::class, 'login'])
                ->middleware('throttle:10,1')
                ->name('login');

            Route::post('logout', [AuthController::class, 'logout'])
                ->middleware('auth:sanctum')
                ->name('logout');

            Route::get('me', [AuthController::class, 'me'])
                ->middleware('auth:sanctum')
                ->name('me');
        });

        // فاز ۱: دسته‌ها، محصول، پکیج، جستجو، سبد و ثبت سفارش
    });

    // ─── پنل مشتری ──────────────────────────────────────────────────
    Route::prefix('account')->name('account.')
        ->middleware(['auth:sanctum'])
        ->group(function (): void {
            // فاز ۱: سفارش‌ها، فاکتورها، آدرس‌ها، پروفایل، کیف اعتبار
        });

    // ─── پنل شریک ───────────────────────────────────────────────────
    Route::prefix('partner')->name('partner.')
        ->middleware(['auth:sanctum'])
        ->group(function (): void {
            // فاز ۲: موجودی من، فروش‌های من، سود و کارمزد، تسویه‌ها
        });

    // ─── پنل ادمین ──────────────────────────────────────────────────
    Route::prefix('admin')->name('admin.')
        ->middleware(['auth:sanctum'])
        ->group(function (): void {
            // فاز ۱: کاتالوگ، قیمت‌ها، انبار، سفارش‌ها، پرداخت‌ها، تنظیمات
        });
});
