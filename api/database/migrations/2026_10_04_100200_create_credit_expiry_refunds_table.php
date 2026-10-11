<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سودی که انقضای اعتبار مشتری به مالک برمی‌گرداند.
 *
 * وقتی اعتبار خرید ساخته می‌شود، هزینه‌اش همان لحظه از سود مالکِ همان
 * ردیف کم می‌شود (`order_line_owner_shares.credit_cost_rial`) — چه
 * مشتری آن را خرج بکند چه نکند. اگر مانده‌ای از آن اعتبار بدون مصرف
 * منقضی شود، آن هزینه دیگر برای هیچ‌چیز نبوده؛ این جدول همان مبلغ را
 * (به همان نسبتی که اول بین مالکانِ همان ردیف تقسیم شده بود) به عنوان
 * سود تازه به حسابشان برمی‌گرداند.
 *
 * **ردیف `order_line_owner_shares` دست نمی‌خورد** — یک CHECK به
 * فرمولش قفلش کرده (`final_profit_rial = ...`). این جدول دقیقاً مثل
 * `settlements` کنار آن می‌نشیند: `OwnerBalance` هر دو را جمع می‌زند.
 *
 * @see docs/ACCOUNTING.md بخش ۶ — app/Domain/Ledger/OwnerBalance.php
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_expiry_refunds', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('owner_id')->constrained()->restrictOnDelete();
            $table->foreignId('credit_entry_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_line_owner_share_id')->constrained()->restrictOnDelete();

            $table->bigInteger('amount_rial');

            $table->timestampTz('created_at');

            $table->index(['owner_id', 'created_at']);
            $table->index('credit_entry_id');
        });

        DB::statement(
            'ALTER TABLE credit_expiry_refunds ADD CONSTRAINT credit_expiry_refunds_amount_positive
             CHECK (amount_rial > 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_expiry_refunds');
    }
};
