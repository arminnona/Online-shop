<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * دفتر مالکیت (فاز ۲): جابجایی دستی تخصیص یک ردیف سفارش، انتقال مالکیت
 * مستقیم بین شرکا، تسویه با شریک، و مرجوعی.
 *
 * @see docs/SPEC.md بخش ۱۱، ۱۳ و ۱۸
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
         | جابجایی دستی تخصیص: «این ۵ عدد را همه از مالک A حساب کن».
         | فقط-درج — هر جابجایی یک ردیف تاریخچه است، نه ویرایش تخصیص.
         */
        Schema::create('order_allocation_reassignments', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('order_line_id')->constrained()->restrictOnDelete();

            $table->foreignId('from_stock_lot_id')->constrained('stock_lots')->restrictOnDelete();
            $table->foreignId('from_owner_id')->constrained('owners')->restrictOnDelete();
            $table->foreignId('to_stock_lot_id')->constrained('stock_lots')->restrictOnDelete();
            $table->foreignId('to_owner_id')->constrained('owners')->restrictOnDelete();

            $table->unsignedInteger('qty');

            $table->string('reason', 500);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestampTz('created_at');

            $table->index('order_line_id');
        });

        DB::statement(
            'ALTER TABLE order_allocation_reassignments ADD CONSTRAINT order_allocation_reassignments_qty_positive
             CHECK (qty > 0)'
        );

        /*
         | انتقال مالکیت مستقیم بین شرکا — خارج از هر سفارش. تعداد
         | مشخصی از موجودی یک مالک، با قیمت مشخص، به مالک دیگر منتقل
         | می‌شود و قیمت خرید دسته مقصد همین قیمت انتقال می‌شود.
         */
        Schema::create('ownership_transfers', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_owner_id')->constrained('owners')->restrictOnDelete();
            $table->foreignId('to_owner_id')->constrained('owners')->restrictOnDelete();

            $table->foreignId('from_stock_lot_id')->constrained('stock_lots')->restrictOnDelete();
            $table->foreignId('to_stock_lot_id')->constrained('stock_lots')->restrictOnDelete();

            $table->unsignedInteger('qty');
            $table->bigInteger('unit_price_rial');

            $table->string('reason', 500);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestampTz('created_at');

            $table->index(['from_owner_id', 'created_at']);
            $table->index(['to_owner_id', 'created_at']);
            $table->index('product_id');
        });

        DB::statement(
            'ALTER TABLE ownership_transfers ADD CONSTRAINT ownership_transfers_qty_positive CHECK (qty > 0)'
        );
        DB::statement(
            'ALTER TABLE ownership_transfers ADD CONSTRAINT ownership_transfers_price_not_negative CHECK (unit_price_rial >= 0)'
        );
        DB::statement(
            'ALTER TABLE ownership_transfers ADD CONSTRAINT ownership_transfers_distinct_owners CHECK (from_owner_id <> to_owner_id)'
        );

        /*
         | تسویه با شریک — فقط-درج. مانده شریک = جمع final_profit_rial
         | او از order_line_owner_shares، منهای جمع همین تسویه‌ها.
         | مبلغ مثبت یعنی پرداخت به شریک، منفی یعنی شریک به ما برگرداند.
         */
        Schema::create('settlements', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('owner_id')->constrained()->restrictOnDelete();

            $table->bigInteger('amount_rial');
            $table->string('method', 32)->nullable();
            $table->string('reference', 190)->nullable();
            $table->string('reason', 500)->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestampTz('created_at');

            $table->index(['owner_id', 'created_at']);
        });

        DB::statement(
            'ALTER TABLE settlements ADD CONSTRAINT settlements_amount_not_zero CHECK (amount_rial <> 0)'
        );

        /*
         | مرجوعی کامل یا جزئی یک ردیف سفارش — فقط-درج. کالا به دسته
         | همان مالک برمی‌گردد و سهم فروش، سود، کارمزد و اعتبار به همان
         | نسبت برگشت می‌خورند (SPEC بخش ۱۳).
         */
        Schema::create('order_line_returns', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('order_line_id')->constrained()->restrictOnDelete();

            $table->unsignedInteger('qty');
            $table->string('reason', 500);

            // مبلغ‌های برگشت‌خورده، به نسبت qty از جمع ردیف — برای فاکتور
            // اصلاحی و گزارش.
            $table->bigInteger('net_rial');
            $table->bigInteger('vat_rial');
            $table->bigInteger('credit_reversed_rial')->default(0);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestampTz('created_at');

            $table->index('order_line_id');
        });

        DB::statement(
            'ALTER TABLE order_line_returns ADD CONSTRAINT order_line_returns_qty_positive CHECK (qty > 0)'
        );

        // جمع مرجوعی‌های یک ردیف نباید از تعدادش بیشتر شود.
        Schema::table('order_lines', function (Blueprint $table): void {
            $table->unsignedInteger('returned_qty')->default(0)->after('qty');
        });

        DB::statement(
            'ALTER TABLE order_lines ADD CONSTRAINT order_lines_returned_not_over_qty CHECK (returned_qty <= qty)'
        );
    }

    public function down(): void
    {
        Schema::table('order_lines', function (Blueprint $table): void {
            $table->dropColumn('returned_qty');
        });

        Schema::dropIfExists('order_line_returns');
        Schema::dropIfExists('settlements');
        Schema::dropIfExists('ownership_transfers');
        Schema::dropIfExists('order_allocation_reassignments');
    }
};
