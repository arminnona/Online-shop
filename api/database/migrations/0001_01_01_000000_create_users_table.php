<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * کاربران سیستم: مشتری، کارمند و شریک.
 *
 * ایمیل نداریم: ورود با موبایل و کد یک‌بارمصرف، یا نام کاربری و رمز.
 * جدول نشست هم نداریم چون نشست‌ها در Redis هستند.
 *
 * @see docs/SPEC.md بخش ۱ — docs/ARCHITECTURE.md بخش ۴
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');

            // شماره موبایل به شکل یکسان ۱۱ رقمی با ۰ ابتدا: 09123456789
            $table->string('mobile', 11)->unique();

            // اختیاری: کارمندها معمولاً با نام کاربری وارد می‌شوند.
            $table->string('username', 64)->nullable()->unique();

            // کاربری که فقط با کد پیامکی وارد می‌شود رمز ندارد.
            $table->string('password')->nullable();

            $table->enum('type', ['customer', 'staff', 'partner'])->default('customer');

            // کاربر مسدود نه وارد می‌شود و نه خرید می‌کند.
            $table->boolean('is_active')->default(true);

            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();

            // فهرست کاربران پنل ادمین با همین دو ستون فیلتر می‌شود.
            $table->index(['type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
