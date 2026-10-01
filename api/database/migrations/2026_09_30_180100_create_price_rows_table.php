<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * یک ردیف قیمتی: کالا × گروه مشتری × حداقل تعداد.
 *
 * قیمت پله‌ای از همین ردیف‌ها درمی‌آید: برای تعداد خرید، ردیفی انتخاب
 * می‌شود که «حداقل تعداد» آن کمتر یا مساوی تعداد باشد و بزرگ‌ترین حداقل
 * تعداد را داشته باشد.
 *
 * `priceable` می‌تواند محصول یا پکیج باشد — قیمت پکیج مستقل از اجزای آن
 * است و پله خودش را دارد.
 *
 * قیمت پایه (`base_price_rial` روی کالا) ردیف این جدول نیست: آن قیمت
 * تعداد ۱ در گروه پیش‌فرض است و همیشه وجود دارد، در حالی که این جدول
 * می‌تواند برای یک کالا خالی باشد.
 *
 * @see docs/SPEC.md بخش ۶
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_rows', function (Blueprint $table): void {
            $table->id();

            $table->morphs('priceable');

            $table->foreignId('group_id')->constrained('customer_groups')->cascadeOnDelete();

            // حداقل تعدادی که این قیمت از آن به بعد اعمال می‌شود.
            $table->unsignedInteger('min_qty');

            // ریال صحیح و شامل مالیات، مثل قیمت پایه.
            $table->bigInteger('price_rial');

            $table->timestamps();

            // یک کالا برای یک گروه، دو قیمت با یک حداقل تعداد ندارد.
            $table->unique(['priceable_type', 'priceable_id', 'group_id', 'min_qty'], 'price_rows_unique');

            // پرس‌وجوی همیشگی: همه پله‌های یک کالا برای یک گروه.
            $table->index(['priceable_type', 'priceable_id', 'group_id'], 'price_rows_lookup');
        });

        /*
         | قاعده‌ها در دیتابیس می‌مانند، نه فقط در اعتبارسنجی فرم:
         | پله با حداقل تعداد صفر معنا ندارد (تعداد خرید همیشه ≥ ۱) و
         | قیمت منفی یعنی فروشگاه پول بدهد.
         */
        DB::statement(
            'ALTER TABLE price_rows ADD CONSTRAINT price_rows_min_qty_positive
             CHECK (min_qty >= 1)'
        );

        DB::statement(
            'ALTER TABLE price_rows ADD CONSTRAINT price_rows_price_not_negative
             CHECK (price_rial >= 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('price_rows');
    }
};
