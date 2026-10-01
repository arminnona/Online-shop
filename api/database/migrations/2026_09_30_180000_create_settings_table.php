<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تنظیم‌های سراسری که ادمین عوض می‌کند.
 *
 * چیزی که در `config/shop.php` می‌نشیند، با فایل و استقرار عوض می‌شود.
 * این جدول برای تنظیمی است که **ادمین از پنل** عوض می‌کند و باید بعد از
 * راه‌اندازی دوباره هم بماند — مثل «اجزای پکیج در سقف محصول شمرده شوند».
 *
 * مقدار به صورت JSON ذخیره می‌شود تا یک جدول برای عدد، رشته و بولی و
 * فهرست کافی باشد و با هر تنظیم تازه ستون اضافه نشود.
 *
 * @see docs/SPEC.md بخش ۸
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table): void {
            $table->string('key')->primary();

            // JSON و نه text، تا نوع مقدار (عدد، بولی، رشته) حفظ شود.
            $table->json('value');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
