<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * پاک‌سازی بعد از حذف اعتبار دستی و جلوگیری از انقضای تکراری.
 *
 *   • ردیف‌های قدیمی `source = 'manual'` حذف نمی‌شوند (دفتر فقط-درج
 *     است و مانده مشتری از جمعشان درمی‌آید)؛ به `adjustment` تبدیل
 *     می‌شوند تا هم‌چنان خواندنی بمانند و `CreditSource` از خواندنشان
 *     نیفتد. مبلغ، وضعیت و دلیل دست‌نخورده می‌ماند.
 *   • انقضای ردیف بخشی‌خرج‌شده قبلاً در هر اجرا تکرار می‌شد و ردیف
 *     `expire` و `credit_expiry_refunds` تکراری می‌ساخت. تکراری‌ها
 *     (ردیف‌های بعدی با همان ارجاع) پاک می‌شوند و یک unique مانع
 *     بازگشتشان می‌شود. unique روی **جفت** ردیف اعتبار و سهم مالک است،
 *     نه فقط ردیف اعتبار: یک ردیف اعتبار بین چند مالک تقسیم می‌شود و
 *     برای هرکدام یک ردیف بازگشت سود دارد.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE credit_entries DROP CONSTRAINT IF EXISTS credit_entries_manual_has_reason');

        DB::statement("UPDATE credit_entries SET source = 'adjustment' WHERE source = 'manual'");

        // ردیف‌های `expire` تکراریِ همان ردیف اعتبار: ارجاع فقط در متن
        // دلیل است («… ردیف اعتبار #شناسه»)؛ اولین ردیف می‌ماند.
        DB::statement(
            "DELETE FROM credit_entries a
             USING credit_entries b
             WHERE a.source = 'expire' AND b.source = 'expire'
               AND a.customer_id = b.customer_id
               AND a.reason IS NOT NULL AND a.reason = b.reason
               AND a.id > b.id"
        );

        DB::statement(
            'DELETE FROM credit_expiry_refunds a
             USING credit_expiry_refunds b
             WHERE a.credit_entry_id = b.credit_entry_id
               AND a.order_line_owner_share_id = b.order_line_owner_share_id
               AND a.id > b.id'
        );

        DB::statement(
            'CREATE UNIQUE INDEX credit_expiry_refunds_entry_share_unique
             ON credit_expiry_refunds (credit_entry_id, order_line_owner_share_id)'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS credit_expiry_refunds_entry_share_unique');

        // تبدیل manual → adjustment و پاک‌سازی تکراری‌ها برگشت‌پذیر نیست.
    }
};
