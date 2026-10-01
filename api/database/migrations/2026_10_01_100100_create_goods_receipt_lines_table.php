<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ردیف رسید ورود.
 *
 * هر ردیف طبق SPEC بخش ۹ یک **دسته موجودی** تازه می‌سازد، حتی اگر
 * کالا و مالک و قیمت خریدش با دسته موجود یکی باشد. چرا ادغام نمی‌کنیم:
 * قیمت خرید هر دسته مبنای سود همان دسته است و ادغام، ردپای «این تعداد
 * با این قیمت در این تاریخ آمد» را پاک می‌کند.
 *
 * `stock_lot_id` دسته ساخته‌شده را نگه می‌دارد تا رسید و موجودی به هم
 * وصل بمانند.
 *
 * @see docs/SPEC.md بخش ۹
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipt_lines', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->constrained()->restrictOnDelete();

            // دسته‌ای که این ردیف ساخت.
            $table->foreignId('stock_lot_id')->nullable()->constrained()->nullOnDelete();

            // به واحد پایه محصول
            $table->unsignedInteger('qty');

            // قیمت خرید هر واحد، به ریال
            $table->bigInteger('unit_cost_rial');

            $table->string('batch_no', 64)->nullable();
            $table->date('expires_at')->nullable();

            $table->timestamps();

            $table->index('goods_receipt_id');
            $table->index('product_id');
        });

        // ردیف با تعداد صفر، رسید را بی‌معنی می‌کند.
        DB::statement(
            'ALTER TABLE goods_receipt_lines ADD CONSTRAINT goods_receipt_lines_qty_positive
             CHECK (qty > 0)'
        );

        // قیمت خرید منفی معنا ندارد و سود را وارونه می‌کند.
        DB::statement(
            'ALTER TABLE goods_receipt_lines ADD CONSTRAINT goods_receipt_lines_cost_not_negative
             CHECK (unit_cost_rial >= 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_lines');
    }
};
