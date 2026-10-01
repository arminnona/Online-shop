<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سهم هر مالک از یک ردیف سفارش — جمع‌بندی، نه تکرار.
 *
 * چرا جدا از `order_allocations`: سه عدد در حسابداری سرِ **ردیف** حساب
 * می‌شوند، نه سرِ تخصیص، و پخش کردنشان روی تخصیص‌ها فقط یک تقسیم
 * اضافه و یک جای اشتباه تازه می‌ساخت:
 *
 *   • **سهم از کارمزد:** کارمزد شرکای عادی این ردیف بین شرکای **اصلی**
 *     به درصد سهمشان تقسیم می‌شود (ACCOUNTING §۵).
 *   • **سهم از استخر اعتبار:** `poolShare = max(0, ownerProfit) + سهم از
 *     کارمزد`، و `corePool` جمع همین‌هاست.
 *   • **هزینه اعتبار:** اعتبار این ردیف به نسبت `poolShare` از سود هر
 *     شریک اصلی کم می‌شود. شریک عادی هیچ‌وقت هزینه اعتبار نمی‌دهد.
 *
 * شریک عادی هم ردیف دارد (با `credit_cost_rial = 0`)، چون «فروش‌های
 * من» در پنل شریک برای هر دو نوع یک پرسش است.
 *
 * **`qty` می‌تواند صفر باشد** و این عجیب نیست: کارمزد بین *همه* شرکای
 * اصلی تقسیم می‌شود، نه فقط آن‌هایی که در این ردیف موجودی داشتند. شریک
 * اصلی مالک کسب‌وکار است، نه فقط مالک کالا. پس ردیفی با تعداد صفر و
 * «سهم از کارمزد» مثبت، حالت عادی است — و چون در استخر اعتبار شریک
 * است، هزینه اعتبار هم می‌دهد (ACCOUNTING §۵ و §۶).
 *
 * @see docs/ACCOUNTING.md بخش ۵ و ۶ — docs/DECISIONS.md تصمیم ۸۰
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_line_owner_shares', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('order_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained()->restrictOnDelete();

            $table->string('owner_type', 16);

            // جمع تخصیص‌های این مالک در این ردیف
            $table->unsignedInteger('qty');
            $table->bigInteger('net_rial');
            $table->bigInteger('cost_rial');
            $table->bigInteger('profit_rial');

            // کارمزدی که این مالک **داد** (فقط شریک عادی)
            $table->bigInteger('commission_paid_rial')->default(0);

            // سهمی که این مالک از کارمزد **گرفت** (فقط شریک اصلی)
            $table->bigInteger('commission_share_rial')->default(0);

            // max(0, سود − کارمزدِ داده) + سهم از کارمزد
            $table->bigInteger('pool_share_rial')->default(0);

            // هزینه اعتبار این ردیف که از سود این مالک کم شد
            $table->bigInteger('credit_cost_rial')->default(0);

            // سود نهایی = سود − کارمزدِ داده + سهم از کارمزد − هزینه اعتبار
            $table->bigInteger('final_profit_rial');

            $table->timestamps();

            $table->unique(['order_line_id', 'owner_id']);
            $table->index(['owner_id', 'created_at']);
        });

        DB::statement(
            'ALTER TABLE order_line_owner_shares ADD CONSTRAINT order_line_owner_shares_profit_is_net_minus_cost
             CHECK (profit_rial = net_rial - cost_rial)'
        );

        DB::statement(
            'ALTER TABLE order_line_owner_shares ADD CONSTRAINT order_line_owner_shares_final_profit_adds_up
             CHECK (
                 final_profit_rial
                 = profit_rial - commission_paid_rial + commission_share_rial - credit_cost_rial
             )'
        );

        /*
         | قاعده «بدون ضرر» ACCOUNTING §۶: چون `earned ≤ corePool`، هزینه
         | اعتبار هیچ‌وقت از سهم همان مالک از استخر بیشتر نمی‌شود. پس سود
         | هیچ شریک اصلی به‌خاطر اعتبار منفی نمی‌شود.
         */
        DB::statement(
            'ALTER TABLE order_line_owner_shares ADD CONSTRAINT order_line_owner_shares_credit_within_pool
             CHECK (credit_cost_rial >= 0 AND credit_cost_rial <= pool_share_rial)'
        );

        // شریک عادی هزینه اعتبار نمی‌دهد و سهم از کارمزد نمی‌گیرد.
        DB::statement(
            "ALTER TABLE order_line_owner_shares ADD CONSTRAINT order_line_owner_shares_regular_pays_no_credit
             CHECK (
                 owner_type <> 'regular'
                 OR (credit_cost_rial = 0 AND commission_share_rial = 0)
             )"
        );

        // شریک اصلی کارمزد نمی‌دهد.
        DB::statement(
            "ALTER TABLE order_line_owner_shares ADD CONSTRAINT order_line_owner_shares_core_pays_no_commission
             CHECK (owner_type <> 'core' OR commission_paid_rial = 0)"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('order_line_owner_shares');
    }
};
