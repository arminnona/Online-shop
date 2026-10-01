<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تاریخچه تغییر قیمت — ردیف‌های تغییرناپذیر.
 *
 * SPEC خواسته «هر تغییر قیمت در تاریخچه ثبت شود». لاگ فعالیت
 * (activitylog) این را ثبت می‌کند ولی برای پرس‌وجو مناسب نیست: مقدارها
 * در یک ستون JSON‌اند و «قیمت این کالا برای این گروه در شش ماه گذشته»
 * از آن درنمی‌آید. پس تاریخچه قیمت جدول خودش را دارد.
 *
 * این ردیف‌ها هیچ‌وقت ویرایش یا حذف نمی‌شوند، مثل حرکت‌های موجودی.
 *
 * @see docs/SPEC.md بخش ۶
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_changes', function (Blueprint $table): void {
            $table->id();

            $table->morphs('priceable');

            /*
             | گروه خالی یعنی تغییر **قیمت پایه** خود کالا، که ردیف جدول
             | قیمت نیست. با این ستون، هر دو نوع تغییر در یک تاریخچه
             | می‌آیند و نمودار قیمت یک کالا شکاف ندارد.
             */
            $table->foreignId('group_id')->nullable()->constrained('customer_groups')->nullOnDelete();

            $table->unsignedInteger('min_qty')->nullable();

            // خالی بودن قیمت قبلی یعنی ردیف تازه ساخته شده؛
            // خالی بودن قیمت جدید یعنی ردیف حذف شده.
            $table->bigInteger('old_price_rial')->nullable();
            $table->bigInteger('new_price_rial')->nullable();

            // کاربر حذف‌شده، تاریخچه را پاک نمی‌کند.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // فقط زمان ثبت؛ ردیف تغییرناپذیر `updated_at` ندارد.
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['priceable_type', 'priceable_id', 'created_at'], 'price_changes_timeline');
        });

        // ردیفی که نه قیمت قبلی دارد و نه جدید، هیچ تغییری را ثبت نمی‌کند.
        DB::statement(
            'ALTER TABLE price_changes ADD CONSTRAINT price_changes_has_a_value
             CHECK (old_price_rial IS NOT NULL OR new_price_rial IS NOT NULL)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('price_changes');
    }
};
