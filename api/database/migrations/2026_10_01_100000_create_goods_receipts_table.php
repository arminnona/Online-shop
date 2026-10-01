<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * رسید ورود کالا.
 *
 * یک رسید، چند ردیف. خود رسید تقریباً هیچ ورودی‌ای نمی‌خواهد: تاریخ
 * پیش‌فرض «همین حالا» است و یادداشت اختیاری. هر چه لازم است در ردیف‌ها
 * است — کالا، تعداد، مالک، قیمت خرید.
 *
 * **بدون وضعیت پیش‌نویس:** ثبت رسید یعنی کالا در انبار است. رسیدی که
 * موجودی نساخته باشد، موجودی را از حقیقت دور می‌کند. اصلاح اشتباه، با
 * «اصلاح موجودی» و دلیل انجام می‌شود، نه با ویرایش رسید.
 *
 * @see docs/SPEC.md بخش ۹ — docs/DECISIONS.md تصمیم ۶۹
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipts', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();

            // تاریخ ورود کالا؛ ممکن است با تاریخ ثبت یکی نباشد.
            $table->timestampTz('received_at');

            $table->string('note', 500)->nullable();

            // چه کسی ثبت کرده؛ برای پیگیری. کاربر حذف‌شده رسید را نمی‌برد.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index('received_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipts');
    }
};
