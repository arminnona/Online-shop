<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * قیدهای CHECK تکمیلی، فقط وقتی داده فعلی نقضشان نکند.
 *
 *   • مصرف و انقضای اعتبار همیشه منفی‌اند؛ بازگشت مثبت است.
 *     (خرید و تعدیل به‌خاطر دلتای مرجوعی بدون قید می‌مانند.)
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->addIfClean(
            'credit_entries',
            'credit_entries_sign_by_source',
            "(source NOT IN ('spend', 'expire') OR amount_rial < 0) AND (source <> 'refund' OR amount_rial > 0)",
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE credit_entries DROP CONSTRAINT IF EXISTS credit_entries_sign_by_source');
    }

    private function addIfClean(string $table, string $name, string $condition): void
    {
        $violations = DB::selectOne("SELECT COUNT(*) AS n FROM {$table} WHERE NOT ({$condition})");

        if ((int) ($violations->n ?? 0) > 0) {
            return;
        }

        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
    }
};
