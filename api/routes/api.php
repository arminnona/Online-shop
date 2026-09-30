<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\HealthController;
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
        // فاز ۱: دسته‌ها، محصول، پکیج، جستجو، سبد، ورود و ثبت سفارش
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
