<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * خط زمانی سفارش — ردیف‌های فقط-درج.
 *
 * SPEC بخش ۱۳: «برای هر تغییر مرحله، مرحله قبل و بعد، کاربر، زمان و
 * یادداشت ثبت می‌شود.»
 *
 * `from_stage` برای اولین ردیف خالی است: ثبت سفارش گذار از جایی نیست.
 * ستون `stage` روی خود سفارش، همان **آخرین** ردیف این جدول است و برای
 * فیلتر و ترتیب نگه داشته می‌شود؛ مرجع، همین تاریخچه است.
 *
 * `updated_at` ندارد، چون یک رویدادِ گذشته ویرایش نمی‌شود.
 *
 * @see docs/SPEC.md بخش ۱۳
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_stage_changes', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('order_id')->constrained()->cascadeOnDelete();

            $table->string('from_stage', 32)->nullable();
            $table->string('to_stage', 32);

            $table->string('note', 500)->nullable();

            /*
             | کاربر خالی یعنی خود سامانه: برچسب معوق و بسته شدن خودکار
             | پس از تسویه، کاربری ندارند.
             */
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->timestampTz('created_at');

            $table->index(['order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_stage_changes');
    }
};
