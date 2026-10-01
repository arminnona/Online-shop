<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * دفتر مالکیت: هر واحد فروخته‌شده از کدام دسته و کدام مالک آمد.
 *
 * این همان جدولی است که SPEC بخش ۱۱ می‌خواهد و سود شریک رویش بنا
 * می‌شود. سه عدد در هر ردیف کپی می‌شوند و از جای زنده‌شان خوانده
 * نمی‌شوند:
 *
 *   • `unit_cost_rial` — قیمت خرید همان دسته در همان لحظه. دسته ممکن
 *     است بعداً اصلاح شود یا خالی شود.
 *   • `commission_rate_bp` — درصد کارمزد همان مالک در همان روز.
 *   • `owner_type` — نوع مالک آن روز؛ شریک عادی ممکن است بعداً اصلی
 *     شود و سود فروش‌های گذشته نباید عوض شود.
 *
 * `profit` می‌تواند **منفی** باشد (فروش زیر قیمت خرید) و قاعده
 * ACCOUNTING §۵ روشن است: زیان کامل به حساب خود مالک می‌رود و کارمزد
 * روی زیان صفر است. پس CHECK روی منفی نبودن سود نداریم.
 *
 * @see docs/SPEC.md بخش ۱۱ — docs/ACCOUNTING.md بخش ۵
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_allocations', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('order_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_line_share_id')->constrained()->cascadeOnDelete();

            $table->foreignId('stock_lot_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->constrained()->restrictOnDelete();

            $table->unsignedInteger('qty');

            $table->string('owner_type', 16);
            $table->unsignedInteger('commission_rate_bp')->default(0);

            $table->bigInteger('unit_cost_rial');

            // جمع net واحدهای همین تخصیص
            $table->bigInteger('net_share_rial');

            // q × unit_cost
            $table->bigInteger('cost_rial');

            // net_share − cost؛ می‌تواند منفی باشد
            $table->bigInteger('profit_rial');

            // فقط شریک عادی؛ روی سود منفی صفر است
            $table->bigInteger('commission_rial')->default(0);

            // profit − commission
            $table->bigInteger('owner_profit_rial');

            $table->timestamps();

            $table->index('order_line_id');
            $table->index(['owner_id', 'created_at']);
            $table->index('stock_lot_id');
        });

        DB::statement(
            'ALTER TABLE order_allocations ADD CONSTRAINT order_allocations_qty_positive
             CHECK (qty > 0)'
        );

        // رابطه‌های حسابداری، در خود دیتابیس: اگر کدی یکی را جدا حساب
        // کند، همین‌جا می‌خورد به دیوار، نه سه ماه بعد در گزارش شریک.
        DB::statement(
            'ALTER TABLE order_allocations ADD CONSTRAINT order_allocations_profit_is_net_minus_cost
             CHECK (profit_rial = net_share_rial - cost_rial)'
        );

        DB::statement(
            'ALTER TABLE order_allocations ADD CONSTRAINT order_allocations_owner_profit_is_profit_minus_commission
             CHECK (owner_profit_rial = profit_rial - commission_rial)'
        );

        // کارمزد نه منفی است و نه از سود بیشتر.
        DB::statement(
            'ALTER TABLE order_allocations ADD CONSTRAINT order_allocations_commission_within_profit
             CHECK (commission_rial >= 0 AND commission_rial <= GREATEST(profit_rial, 0))'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('order_allocations');
    }
};
