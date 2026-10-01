<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تصویر دسته هم به جدول `media` می‌رود.
 *
 * `categories.image_path` یک رشته بود که باید دستی پر می‌شد و هیچ
 * رابطی پرش نمی‌کرد. با آمدن آپلود، دسته همان مسیری را می‌رود که محصول
 * و پکیج می‌روند؛ نگه داشتن ستون یعنی دو خانه برای یک واقعیت، و بعد
 * این سؤال که کدام‌شان درست است.
 *
 * داده‌ای منتقل نمی‌شود چون ستون در هیچ نصبی مقدار نگرفته بود.
 *
 * @see docs/SPEC.md بخش ۳ و ۴
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropColumn('image_path');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->string('image_path')->nullable()->after('description');
        });
    }
};
