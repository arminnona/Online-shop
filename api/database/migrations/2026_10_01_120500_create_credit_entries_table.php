<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * دفتر اعتبار مشتری — ردیف‌های **فقط-درج**.
 *
 * مانده ذخیره نمی‌شود و از جمع ردیف‌ها درمی‌آید (SPEC بخش ۱۵). ستون
 * مانده یعنی دو منبع حقیقت، و اولین باگی که یکی را به‌روز نکند، تا
 * ابد عددی را نشان می‌دهد که از تاریخچه‌اش درنمی‌آید.
 *
 * برای همین `updated_at` ندارد — به جز `status` که تنها چیز قابل تغییر
 * است و خودش یک گذار معنادار دارد:
 *
 *   `pending`   هنگام ثبت سفارش
 *   `available` وقتی سفارش «بسته‌شده» می‌شود (تحویل + تسویه کامل)
 *   `reversed`  هنگام لغو؛ در مرجوعی جزئی به نسبت
 *
 * در فاز ۱ فقط **ثبت** می‌شود، نه مصرف (تصمیم ۶۴): اعتبار فروش گذشته
 * بعداً قابل بازسازی نیست، ولی زنجیره مصرف و جذب هیچ داده‌ای را از
 * دست نمی‌دهد و به فاز ۲ رفت.
 *
 * @see docs/SPEC.md بخش ۱۵ — docs/ACCOUNTING.md بخش ۶
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_entries', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('customer_id')->constrained()->restrictOnDelete();

            /*
             | منبع اعتبار.
             |
             | اعتبار خرید به ردیف سفارش بند است تا مرجوعی جزئی بتواند
             | «به نسبت» برگردانش. اعتبار دستی هیچ‌کدام را ندارد و دلیل
             | دارد.
             */
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_line_id')->nullable()->constrained()->nullOnDelete();

            $table->string('source', 32);
            $table->string('status', 16);

            // علامت‌دار: کسب مثبت، مصرف و برگشت منفی
            $table->bigInteger('amount_rial');

            // برای اعتبار دستی اجباری است (در لایه منطق)
            $table->string('reason', 500)->nullable();

            $table->timestampTz('expires_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // مانده مشتری: جمع روی همین ایندکس
            $table->index(['customer_id', 'status']);
            $table->index('order_id');
            $table->index('expires_at');
        });

        DB::statement(
            'ALTER TABLE credit_entries ADD CONSTRAINT credit_entries_amount_not_zero
             CHECK (amount_rial <> 0)'
        );

        // اعتبار دستی بی‌دلیل ثبت نمی‌شود؛ SPEC بخش ۱۵.
        DB::statement(
            "ALTER TABLE credit_entries ADD CONSTRAINT credit_entries_manual_has_reason
             CHECK (
                 source <> 'manual'
                 OR (reason IS NOT NULL AND btrim(reason) <> '')
             )"
        );

        // اعتبار خرید باید بگوید از کدام ردیف آمد، وگرنه مرجوعی جزئی
        // نمی‌تواند به نسبت برش گرداند.
        DB::statement(
            "ALTER TABLE credit_entries ADD CONSTRAINT credit_entries_purchase_has_line
             CHECK (source <> 'purchase' OR order_line_id IS NOT NULL)"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_entries');
    }
};
