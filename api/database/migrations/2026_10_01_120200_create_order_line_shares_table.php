<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سهم هر جزء از یک ردیف سفارش — خروجی ACCOUNTING §۳.
 *
 * برای ردیف پکیج، یک ردیف به ازای هر جزء. برای محصول تکی هم **یک**
 * ردیف ساخته می‌شود، نه صفر: بدون آن، هر محاسبه بعدی (مالیات، تخصیص،
 * سود، اعتبار) باید دو مسیر جدا برای محصول و پکیج داشت، و دو مسیر یعنی
 * دو جا برای اشتباه.
 *
 * مالیات اینجا حساب می‌شود و نه در ردیف سفارش، چون معافیت مالیاتی سرِ
 * **جزء** است: پکیجی که یک جزء معاف و یک جزء مشمول دارد، یک نرخ ندارد.
 *
 * `net_rial` این جدول مبنای **سود** است و `per_unit_net` مبنای تقسیم
 * سود بین مالک‌ها؛ برای همین هر دو ذخیره می‌شوند و از هم بازسازی
 * نمی‌شوند.
 *
 * @see docs/ACCOUNTING.md بخش ۳ و ۴ و ۵
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_line_shares', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('order_line_id')->constrained()->cascadeOnDelete();

            // جزء همیشه یک **محصول** است؛ پکیج داخل پکیج نداریم.
            $table->foreignId('product_id')->constrained()->restrictOnDelete();

            $table->string('product_name');

            // تعداد کل واحدهای این جزء در این ردیف = qtyPerPackage × تعداد
            $table->unsignedInteger('qty');

            $table->bigInteger('gross_rial');
            $table->bigInteger('net_rial');
            $table->bigInteger('vat_rial');

            $table->boolean('is_tax_exempt')->default(false);

            /*
             | مبلغ net هر واحد، به ترتیب.
             |
             | تقسیم با روش بزرگ‌ترین باقیمانده انجام می‌شود، پس واحدها
             | ممکن است یک ریال با هم تفاوت داشته باشند. تخصیص به مالک‌ها
             | روی همین فهرست کار می‌کند تا جمع سهم‌ها **دقیقاً** برابر
             | net جزء بماند؛ ضرب در «میانگین هر واحد» یک ریال گم می‌کرد.
             */
            $table->jsonb('per_unit_net')->default('[]');

            $table->timestamps();

            $table->index('order_line_id');
            $table->index('product_id');
        });

        DB::statement(
            'ALTER TABLE order_line_shares ADD CONSTRAINT order_line_shares_qty_positive
             CHECK (qty > 0)'
        );

        DB::statement(
            'ALTER TABLE order_line_shares ADD CONSTRAINT order_line_shares_net_and_vat_make_gross
             CHECK (net_rial + vat_rial = gross_rial)'
        );

        // جزء معاف مالیات ندارد — قاعده ACCOUNTING §۴، در خود دیتابیس.
        DB::statement(
            'ALTER TABLE order_line_shares ADD CONSTRAINT order_line_shares_exempt_has_no_vat
             CHECK (NOT is_tax_exempt OR vat_rial = 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('order_line_shares');
    }
};
