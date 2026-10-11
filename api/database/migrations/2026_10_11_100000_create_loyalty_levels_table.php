<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سطح مشتری: پله‌ای که امتیاز مشتری تعیین می‌کند و سقف چک را می‌دهد.
 *
 * **سطح پایه** همان سطح با `min_points = 0` است؛ ایندکس یکتای
 * `min_points` تضمین می‌کند فقط یکی باشد، و بدونش مشتری بی‌سطح می‌ماند.
 * سطح هیچ ربطی به گروه مشتری ندارد (گروه = قیمت، سطح = اعتماد).
 *
 * @see docs/LOYALTY_PLAN.md — docs/SPEC.md بخش ۲
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_levels', function (Blueprint $table): void {
            $table->id();
            $table->string('name');

            // حداقل مانده امتیاز برای رسیدن به این سطح
            $table->unsignedBigInteger('min_points');

            // سقف مجموع چک‌های پاس‌نشده، به ریال. صفر یعنی خرید چکی ممنوع.
            $table->unsignedBigInteger('cheque_limit_rial')->default(0);

            // ارسال قبل از پاس شدن چک؛ از گروه به سطح آمد (فاز ۳ می‌خواندش).
            $table->boolean('ship_before_cheque_clears')->default(false);

            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique('min_points');
        });

        // قاعده را صریح در دیتابیس نگه می‌داریم، نه فقط در کد.
        DB::statement(
            'ALTER TABLE loyalty_levels ADD CONSTRAINT loyalty_levels_min_points_not_negative
             CHECK (min_points >= 0)'
        );

        DB::statement(
            'ALTER TABLE loyalty_levels ADD CONSTRAINT loyalty_levels_cheque_limit_not_negative
             CHECK (cheque_limit_rial >= 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_levels');
    }
};
