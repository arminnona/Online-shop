<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * کدهای یک‌بارمصرف ورود.
 *
 * کد خودش ذخیره نمی‌شود، فقط هش آن: اگر کسی به دیتابیس دست پیدا کند،
 * نتواند با کد در جریان وارد شود.
 *
 * محدودیت نرخ (۱ کد در ۲ دقیقه، ۵ کد در ساعت) از روی همین ردیف‌ها حساب
 * می‌شود، نه از کش: با ریستارت Redis محدودیت پاک نمی‌شود.
 *
 * @see docs/SPEC.md بخش ۱ — docs/ARCHITECTURE.md بخش ۷
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('mobile', 11);
            $table->string('code_hash');

            $table->timestamp('expires_at');

            // تلاش اشتباه؛ بعد از سقف، کد سوخته حساب می‌شود.
            $table->unsignedTinyInteger('attempts')->default(0);

            // کد مصرف‌شده دوباره قابل استفاده نیست.
            $table->timestamp('consumed_at')->nullable();

            // برای بررسی سوءاستفاده در لاگ تغییرات
            $table->string('request_ip', 45)->nullable();

            $table->timestamps();

            // یافتن آخرین کد فعال یک شماره، و شمارش کدهای ساعت گذشته
            $table->index(['mobile', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_codes');
    }
};
