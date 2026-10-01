<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ردیف سبد خرید.
 *
 * **هیچ مبلغی ذخیره نمی‌شود.** قیمت هر بار از `ResolvePrice` خوانده
 * می‌شود، چون قیمت گروه مشتری، پله تعداد و جشنواره همه می‌توانند بین
 * افزودن به سبد و پرداخت عوض شوند. مبلغ ذخیره‌شده در سبد یعنی مشتری
 * قیمتی را می‌بیند که دیگر معتبر نیست.
 *
 * نسخه ثابت قیمت در لحظه **ثبت سفارش** گرفته می‌شود، نه اینجا.
 *
 * کالا چندریختی است (محصول یا پکیج) با نام کوتاه؛ تصمیم ۵۷.
 *
 * @see docs/SPEC.md بخش ۱۲
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();

            $table->string('item_type', 32);
            $table->unsignedBigInteger('item_id');

            $table->unsignedInteger('qty');

            /*
             | واحد فروش انتخاب‌شده (مثلاً «جعبه»).
             |
             | `qty` همیشه به **همین واحد** است و تبدیل به واحد پایه با
             | ضریب `product_units` انجام می‌شود. ذخیره نکردن واحد یعنی
             | «۳ جعبه» و «۳ عدد» از هم قابل تشخیص نباشند.
             */
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();

            $table->timestamps();

            // یک کالا دو بار در یک سبد نمی‌آید؛ تعدادش جمع می‌شود.
            $table->unique(['cart_id', 'item_type', 'item_id', 'unit_id'], 'cart_items_one_row_per_item');
            $table->index(['item_type', 'item_id']);
        });

        DB::statement(
            'ALTER TABLE cart_items ADD CONSTRAINT cart_items_qty_positive
             CHECK (qty > 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_items');
    }
};
