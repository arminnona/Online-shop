<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سبد خرید.
 *
 * **مهمان هم سبد دارد** (SPEC بخش ۱): کالا را اضافه می‌کند و فقط برای
 * نهایی کردن خرید وارد می‌شود. پس سبد دو راه شناسایی دارد:
 *
 *   • `customer_id` برای مشتری وارد‌شده
 *   • `token` برای مهمان — رشته تصادفی که در کوکی HttpOnly می‌نشیند
 *
 * هر دو ستون nullable هستند ولی CHECK تضمین می‌کند **دقیقاً یکی** پر
 * باشد. سبد بی‌صاحب قابل بازیابی نیست و سبدی با هر دو، دو مالک دارد.
 *
 * موجودی اینجا رزرو **نمی‌شود**: رزرو در لحظه ثبت سفارش است (SPEC بخش
 * ۱۲). سبد رها‌شده وگرنه کالا را از فروش بیرون می‌گذاشت.
 *
 * @see docs/SPEC.md بخش ۱ و ۱۲ — docs/DECISIONS.md تصمیم ۷۵
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table): void {
            $table->id();

            // سبد مشتری با حذف حسابش می‌رود؛ چیزی برای نگه داشتن نیست.
            $table->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();

            $table->string('token', 64)->nullable()->unique();

            /*
             | آخرین زمانی که سبد دست خورد.
             |
             | برای پاک کردن سبدهای رهاشده مهمان لازم است: یک سبد مهمان
             | که شش ماه دست نخورده، فقط ردیف است.
             */
            $table->timestampTz('last_activity_at');

            $table->timestamps();

            $table->index('last_activity_at');
        });

        /*
         | یک مشتری یک سبد فعال دارد.
         |
         | ایندکس یکتای معمولی روی ستون nullable کار نمی‌کند (چند NULL
         | مجاز است) و سبدهای مهمان همه NULL دارند، پس ایندکس **جزئی**
         | لازم است.
         */
        DB::statement(
            'CREATE UNIQUE INDEX carts_one_per_customer
             ON carts (customer_id) WHERE customer_id IS NOT NULL'
        );

        DB::statement(
            'ALTER TABLE carts ADD CONSTRAINT carts_has_exactly_one_owner
             CHECK (
                 (customer_id IS NOT NULL AND token IS NULL)
                 OR
                 (customer_id IS NULL AND token IS NOT NULL)
             )'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('carts');
    }
};
