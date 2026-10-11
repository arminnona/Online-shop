<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * شناسه صیاد هر چک فقط یک بار (جز پرداخت‌های ردشده).
 *
 * اگر داده فعلی تکراری داشته باشد، ایندکس ساخته نمی‌شود (مهاجرت نباید
 * کل استقرار را بشکند) و هشدار لاگ می‌شود تا دستی اصلاح و دوباره اجرا شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::selectOne(
            "SELECT COUNT(*) AS n FROM (
                 SELECT cheque_sayad_id FROM payments
                 WHERE cheque_sayad_id IS NOT NULL AND status <> 'rejected'
                 GROUP BY cheque_sayad_id HAVING COUNT(*) > 1
             ) d"
        );

        if ((int) ($duplicates->n ?? 0) > 0) {
            Log::warning('payments.cheque_sayad_id has duplicates; unique index not created.');

            return;
        }

        DB::statement(
            "CREATE UNIQUE INDEX IF NOT EXISTS payments_cheque_sayad_id_unique
             ON payments (cheque_sayad_id)
             WHERE cheque_sayad_id IS NOT NULL AND status <> 'rejected'"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS payments_cheque_sayad_id_unique');
    }
};
