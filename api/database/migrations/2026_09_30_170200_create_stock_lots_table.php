<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * دسته موجودی: کالا × مالک × قیمت خرید (× سری ساخت).
 *
 * منبع حقیقت موجودی همین جدول است. رسید ورود، حرکت‌ها و تخصیص در گام
 * «موجودی» ساخته می‌شوند؛ اینجا لازم است چون **ظرفیت پکیج** از موجودی
 * آزاد اجزا حساب می‌شود.
 *
 * تعدادها به **واحد پایه** محصول شمرده می‌شوند.
 *
 * @see docs/SPEC.md بخش ۹ — docs/ACCOUNTING.md بخش ۲
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_lots', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();

            // قیمت خرید هر واحد، به ریال
            $table->bigInteger('unit_cost_rial');

            $table->string('batch_no', 64)->nullable();

            // ثبت می‌شود ولی فعلاً در ترتیب کسر اثری ندارد (فاز ۳).
            $table->date('expires_at')->nullable();

            $table->unsignedInteger('qty_on_hand')->default(0);
            $table->unsignedInteger('qty_reserved')->default(0);

            $table->timestamps();

            // موجودی آزاد یک محصول: جمع روی همین ایندکس
            $table->index(['product_id', 'warehouse_id']);
            $table->index(['owner_id', 'product_id']);
            // ترتیب اول‌ورود داخل سهم یک مالک
            $table->index(['product_id', 'id']);
        });

        /*
         | محدودیت‌های بخش ۶ ARCHITECTURE، در خود دیتابیس.
         |
         | `qty_on_hand` و `qty_reserved` بدون علامت‌اند، پس منفی نشدن
         | خودکار تضمین است. چیزی که تضمین نیست و اینجا اضافه می‌شود:
         | رزرو نمی‌تواند از موجودی بیشتر شود — یعنی یک کالا دو بار
         | فروخته شود.
         */
        DB::statement(
            'ALTER TABLE stock_lots ADD CONSTRAINT stock_lots_reserved_within_on_hand
             CHECK (qty_reserved <= qty_on_hand)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_lots');
    }
};
