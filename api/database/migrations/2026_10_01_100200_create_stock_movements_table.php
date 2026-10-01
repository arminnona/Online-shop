<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * حرکت موجودی — ردیف‌های **فقط-درج**.
 *
 * هیچ ردیفی ویرایش یا حذف نمی‌شود. اصلاح اشتباه، حرکت تازه است. دلیلش:
 * موجودی فعلی باید همیشه از جمع حرکت‌ها بازسازی‌شدنی باشد، وگرنه وقتی
 * `stock_lots` و حرکت‌ها اختلاف پیدا کنند هیچ راهی برای فهمیدن اینکه
 * کدام درست است نمی‌ماند.
 *
 * برای همین `updated_at` ندارد: ستونی که هرگز عوض نمی‌شود، نباید جایی
 * برای عوض شدن داشته باشد.
 *
 * `qty` **علامت‌دار** است: ورود مثبت، خروج منفی. رزرو و آزادسازی
 * `qty_on_hand` را عوض نمی‌کنند و فقط رزرو را جابجا می‌کنند، ولی به
 * همین ترتیب علامت می‌گیرند تا جمع ستون معنادار بماند.
 *
 * منبع حرکت polymorphic است (رسید، سفارش، اصلاح) و با نام کوتاه ذخیره
 * می‌شود؛ تصمیم ۵۷.
 *
 * @see docs/SPEC.md بخش ۹ — docs/DECISIONS.md تصمیم ۷۰
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('stock_lot_id')->constrained()->restrictOnDelete();

            /*
             | کالا، مالک و انبار از خود دسته هم درمی‌آیند، ولی اینجا هم
             | ذخیره می‌شوند: گزارش «حرکت‌های این مالک» نباید به join
             | با جدولی نیاز داشته باشد که ممکن است ردیفش عوض شده باشد.
             */
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();

            $table->string('type', 32);

            $table->integer('qty');

            // قیمت خرید همان لحظه؛ بعداً اگر دسته عوض شد، ارزش حرکت
            // تاریخی باید دست‌نخورده بماند.
            $table->bigInteger('unit_cost_rial');

            // دلیل: برای اصلاح موجودی اجباری است (در لایه منطق).
            $table->string('reason', 500)->nullable();

            $table->nullableMorphs('source');

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            // فقط created_at: این ردیف‌ها به‌روز نمی‌شوند.
            $table->timestampTz('created_at');

            $table->index(['product_id', 'created_at']);
            $table->index(['owner_id', 'created_at']);
            $table->index(['stock_lot_id', 'id']);
        });

        // حرکت با تعداد صفر هیچ چیز را عوض نمی‌کند و فقط گزارش را شلوغ
        // می‌کند.
        DB::statement(
            'ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_qty_not_zero
             CHECK (qty <> 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
