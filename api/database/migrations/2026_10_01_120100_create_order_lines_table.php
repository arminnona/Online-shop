<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ردیف سفارش.
 *
 * **نام و کد کالا هم کپی می‌شوند.** کالا بایگانی می‌شود ولی حذف نه، پس
 * ارجاع سر جایش می‌ماند؛ اما نامش می‌تواند عوض شود و فاکتور پارسال
 * باید همان چیزی را بگوید که آن روز فروخته شد.
 *
 * دو تعداد، مثل سبد: `qty` به واحد انتخابی و `base_qty` به واحد پایه.
 * ضریب هم کپی می‌شود، چون تعریف واحد فروش بعداً قابل تغییر است.
 *
 * @see docs/SPEC.md بخش ۱۲ و ۱۶
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_lines', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('order_id')->constrained()->cascadeOnDelete();

            $table->string('item_type', 32);
            $table->unsignedBigInteger('item_id');

            // نسخه ثابت هویت کالا
            $table->string('item_name');
            $table->string('item_sku', 64)->nullable();

            $table->unsignedInteger('qty');
            $table->unsignedInteger('base_qty');
            $table->unsignedInteger('factor')->default(1);

            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('unit_name', 64)->nullable();

            // قیمت هر **واحد پایه**؛ قیمت واحد انتخابی = این × ضریب
            $table->bigInteger('unit_price_rial');

            // قیمت پایه همان روز، برای نمایش خط‌خورده در فاکتور
            $table->bigInteger('compare_at_rial')->nullable();

            // قیمت از کجا آمد: پایه، پله گروه، پله پیش‌فرض، جشنواره
            $table->string('price_source', 32);

            $table->bigInteger('gross_rial');
            $table->bigInteger('net_rial');
            $table->bigInteger('vat_rial');

            /*
             | سقف اعتبار هر واحد کالا، کپی‌شده.
             |
             | اعتبار این ردیف با همین عدد محدود شده است (ACCOUNTING §۶)
             | و بازبینی بعدیِ اعتبار باید بداند آن روز سقف چه بود.
             */
            $table->bigInteger('credit_cap_per_unit_rial')->nullable();

            // اعتباری که این ردیف ساخت
            $table->bigInteger('earned_credit_rial')->default(0);

            $table->timestamps();

            $table->index('order_id');
            $table->index(['item_type', 'item_id']);
        });

        DB::statement(
            'ALTER TABLE order_lines ADD CONSTRAINT order_lines_qty_positive
             CHECK (qty > 0 AND base_qty > 0 AND factor > 0)'
        );

        DB::statement(
            'ALTER TABLE order_lines ADD CONSTRAINT order_lines_net_and_vat_make_gross
             CHECK (net_rial + vat_rial = gross_rial)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('order_lines');
    }
};
