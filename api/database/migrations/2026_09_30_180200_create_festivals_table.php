<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تخفیف جشنواره یک کالا: درصدی یا مبلغ ثابت، با بازه اختیاری.
 *
 * هر کالا **حداکثر یک** جشنواره دارد (ایندکس یکتا روی خود کالا)، و قیمت
 * جشنواره همیشه از **قیمت پایه** حساب می‌شود، نه از قیمت گروه — وگرنه
 * تخفیف روی تخفیف می‌نشست.
 *
 * تاریخ‌ها در UTC ذخیره می‌شوند و شمسی بودن، کار لایه نمایش و ورودی
 * است. اگر تاریخ در دیتابیس شمسی ذخیره شود، مقایسه بازه و ایندکس روی
 * آن دیگر کار نمی‌کند.
 *
 * @see docs/SPEC.md بخش ۷
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('festivals', function (Blueprint $table): void {
            $table->id();

            $table->morphs('priceable');

            $table->enum('discount_type', ['percent', 'fixed']);

            // درصد به واحد صدم درصد (basis point)، مثل بقیه درصدها.
            $table->unsignedInteger('percent_bp')->nullable();

            // مبلغ تخفیف به ریال صحیح.
            $table->bigInteger('amount_rial')->nullable();

            // بازه اختیاری؛ خالی یعنی بدون محدودیت زمانی از آن سمت.
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();

            /*
             | خاموش کردن دستی، جدا از بازه زمانی.
             |
             | دستور زمان‌بند، جشنواره‌ای که تاریخ پایانش گذشته را خودکار
             | غیرفعال می‌کند. این ستون است که آن کار را ماندگار می‌کند؛
             | بدون آن، «غیرفعال شد» فقط یک محاسبه لحظه‌ای بود و ادمین در
             | فهرست جشنواره‌ها تفاوت تمام‌شده و خاموش‌شده را نمی‌دید.
             */
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            // یک کالا، یک جشنواره.
            $table->unique(['priceable_type', 'priceable_id'], 'festivals_unique_priceable');

            // بخش «محصولات جشنواره» صفحه اصلی، فعال‌های امروز را می‌خواهد.
            $table->index(['is_active', 'starts_at', 'ends_at'], 'festivals_window');
        });

        /*
         | هر نوع تخفیف، ستون خودش را پر می‌کند و آن یکی باید خالی باشد.
         | بدون این قاعده، ردیفی با هر دو مقدار ممکن بود ساخته شود و
         | معلوم نبود کدام اعمال می‌شود.
         */
        DB::statement(
            "ALTER TABLE festivals ADD CONSTRAINT festivals_value_matches_type
             CHECK (
                 (discount_type = 'percent' AND percent_bp IS NOT NULL AND amount_rial IS NULL)
                 OR
                 (discount_type = 'fixed' AND amount_rial IS NOT NULL AND percent_bp IS NULL)
             )"
        );

        // تخفیف بیش از ۱۰۰٪ یعنی قیمت منفی.
        DB::statement(
            'ALTER TABLE festivals ADD CONSTRAINT festivals_percent_in_range
             CHECK (percent_bp IS NULL OR percent_bp <= 10000)'
        );

        DB::statement(
            'ALTER TABLE festivals ADD CONSTRAINT festivals_amount_not_negative
             CHECK (amount_rial IS NULL OR amount_rial >= 0)'
        );

        // بازه‌ای که پایانش پیش از شروعش باشد، هیچ‌وقت فعال نیست.
        DB::statement(
            'ALTER TABLE festivals ADD CONSTRAINT festivals_window_ordered
             CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('festivals');
    }
};
