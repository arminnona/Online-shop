<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * حذف اعتبار دستی و زنجیره جذبش.
 *
 * اعتبار دستی هیچ‌وقت به یک ردیف سفارش وصل نبود، پس هزینه‌اش جایی
 * برای نشستن نداشت و به یک حساب «جذب‌نشده» می‌رفت که فروش‌های بعدی
 * کم‌کم پرش می‌کردند — زنجیره‌ای با دو جدول و یک کلاس فقط برای همین
 * یک حالت خاص. با حذف اعتبار دستی (فقط اعتبار خرید می‌ماند که از
 * ابتدا به یک ردیف سفارش و در نتیجه یک مالک مشخص وصل است)، کل این
 * زنجیره بی‌مصرف می‌شود.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('unabsorbed_credit_absorptions');
        Schema::dropIfExists('unabsorbed_credit_charges');

        DB::statement('ALTER TABLE credit_entries DROP CONSTRAINT IF EXISTS credit_entries_manual_has_reason');
    }

    public function down(): void
    {
        DB::statement(
            "ALTER TABLE credit_entries ADD CONSTRAINT credit_entries_manual_has_reason
             CHECK (
                 source <> 'manual'
                 OR (reason IS NOT NULL AND btrim(reason) <> '')
             )"
        );

        // جدول‌های جذب برنمی‌گردند؛ این مهاجرت برگشت‌ناپذیر است و فقط
        // برای تقارن `down()` این یادداشت را دارد.
    }
};
