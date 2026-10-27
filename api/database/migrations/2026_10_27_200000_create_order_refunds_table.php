<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * استرداد پولِ مرجوعی (OPEN_ISSUES D2).
 *
 *   • `order_refunds`: هر بار که حسابدار پولِ کالای مرجوعی را به مشتری
 *     برگرداند — فقط-درج، مثل بقیهٔ دفترها.
 *   • `order_line_returns.credit_refunded_rial`: سهمی از مرجوعی که با اعتبار
 *     هدیه پرداخت شده بود و خودکار به کیف اعتبار برگشت.
 *   • `order_line_returns.credit_deducted_rial`: اعتبار هدیهٔ خرج‌شده‌ای که با
 *     مرجوعی پس گرفته شد و از مبلغ استرداد کم شد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount_rial');
            // bank | card | cash — سهم اعتبار خودکار برمی‌گردد، اینجا نیست.
            $table->string('method', 16);
            $table->string('reference', 100)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');

            $table->index('order_id');
        });

        DB::statement('ALTER TABLE order_refunds ADD CONSTRAINT order_refunds_amount_positive CHECK (amount_rial > 0)');
        DB::statement("ALTER TABLE order_refunds ADD CONSTRAINT order_refunds_method_known CHECK (method IN ('bank', 'card', 'cash'))");

        Schema::table('order_line_returns', function (Blueprint $table): void {
            $table->bigInteger('credit_refunded_rial')->default(0)->after('credit_reversed_rial');
            $table->bigInteger('credit_deducted_rial')->default(0)->after('credit_refunded_rial');
        });
    }

    public function down(): void
    {
        Schema::table('order_line_returns', function (Blueprint $table): void {
            $table->dropColumn(['credit_refunded_rial', 'credit_deducted_rial']);
        });

        Schema::dropIfExists('order_refunds');
    }
};
