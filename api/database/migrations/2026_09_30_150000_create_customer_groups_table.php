<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * گروه مشتری: تعیین‌کننده قیمت، سقف و قوانین چک.
 *
 * هر مشتری دقیقاً در یک گروه است و تعیین گروه فقط کار ادمین است.
 * گروه پیش‌فرض «عمومی» است: مهمان‌ها و مشتری‌های تازه در آن‌اند.
 *
 * @see docs/SPEC.md بخش ۲ — docs/DECISIONS.md تصمیم ۷
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name');

            // فقط یک گروه می‌تواند پیش‌فرض باشد؛ ایندکس یکتای شرطی پایین.
            $table->boolean('is_default')->default(false);

            $table->boolean('allow_cheque')->default(false);

            // ارسال قبل از پاس شدن چک، برای هر گروه جدا تنظیم می‌شود.
            $table->boolean('ship_before_cheque_clears')->default(false);

            // مهلت پرداخت به ساعت؛ بعد از آن سفارش برچسب «معوق» می‌گیرد.
            $table->unsignedSmallInteger('payment_deadline_hours')->default(72);

            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        // در پستگرس ایندکس یکتای شرطی تضمین می‌کند بیش از یک گروه پیش‌فرض
        // وجود نداشته باشد. این قاعده در دیتابیس می‌ماند، نه فقط در کد.
        DB::statement(
            'CREATE UNIQUE INDEX customer_groups_single_default
             ON customer_groups (is_default) WHERE is_default = true'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_groups');
    }
};
