<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * دفتر امتیاز مشتری — ردیف‌های **فقط-درج**.
 *
 * مانده ذخیره نمی‌شود و از جمع ردیف‌ها درمی‌آید، مثل دفتر اعتبار
 * (SPEC بخش ۱۵). اصلاح یعنی ردیف جدید با دلیل و نام ادمین، نه ویرایش
 * ردیف قبلی؛ برای همین `updated_at` ندارد.
 *
 * `idempotency_key` اجرای دوباره‌ی یک رویداد (مثلاً تسویه سفارش یا
 * جریمه‌ی روزانه) را بی‌اثر می‌کند.
 *
 * @see docs/LOYALTY_PLAN.md — docs/SPEC.md بخش ۱۵
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('points_entries', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('customer_id')->constrained()->restrictOnDelete();

            // علامت‌دار: امتیاز خرید مثبت؛ مرجوعی و جریمه منفی
            $table->integer('points');

            // purchase | return | penalty | manual — قاعده‌اش پایین‌تر در CHECK
            $table->string('type', 16);

            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();

            // برای تغییر دستی اجباری است (CHECK پایین)
            $table->string('reason', 500)->nullable();

            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // یکتا؛ چند ردیف NULL مجازند
            $table->string('idempotency_key', 191)->nullable()->unique();

            $table->timestampTz('created_at')->useCurrent();

            // مانده مشتری: جمع روی همین ایندکس
            $table->index('customer_id');
            $table->index('order_id');
        });

        DB::statement(
            "ALTER TABLE points_entries ADD CONSTRAINT points_entries_type_valid
             CHECK (type IN ('purchase', 'return', 'penalty', 'manual'))"
        );

        DB::statement(
            'ALTER TABLE points_entries ADD CONSTRAINT points_entries_points_not_zero
             CHECK (points <> 0)'
        );

        // علامت هر نوع ثابت است؛ فقط تغییر دستی هر دو سو را می‌تواند.
        DB::statement(
            "ALTER TABLE points_entries ADD CONSTRAINT points_entries_sign_matches_type
             CHECK (
                 (type = 'purchase' AND points > 0)
                 OR (type IN ('return', 'penalty') AND points < 0)
                 OR type = 'manual'
             )"
        );

        // تغییر دستی بی‌دلیل و بی‌نام ادمین ثبت نمی‌شود.
        DB::statement(
            "ALTER TABLE points_entries ADD CONSTRAINT points_entries_manual_has_reason_and_user
             CHECK (
                 type <> 'manual'
                 OR (reason IS NOT NULL AND btrim(reason) <> '' AND user_id IS NOT NULL)
             )"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('points_entries');
    }
};
