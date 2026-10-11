<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * نوع تازه‌ی ردیف امتیاز: `penalty_reversal` (مثبت).
 *
 * وقتی ادمین `bounced_at` را **به جلو** می‌برد، ردیف‌های جریمه‌ی روزهایی
 * که حالا پیش از تاریخ برگشت‌اند باید خنثی شوند. دفتر فقط-درج است، پس
 * ردیف جریمه حذف نمی‌شود و یک ردیف مثبتِ جبرانی کنارش می‌نشیند.
 *
 * علامت هر نوع در CHECK: خرید و جبران جریمه مثبت؛ مرجوعی و جریمه منفی؛
 * دستی هر دو سو. (طول ستون `type` ۱۶ است و `penalty_reversal` درست ۱۶ حرف.)
 *
 * @see docs/LOYALTY_PLAN.md فاز ۴
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE points_entries DROP CONSTRAINT points_entries_type_valid');
        DB::statement('ALTER TABLE points_entries DROP CONSTRAINT points_entries_sign_matches_type');

        DB::statement(
            "ALTER TABLE points_entries ADD CONSTRAINT points_entries_type_valid
             CHECK (type IN ('purchase', 'return', 'penalty', 'penalty_reversal', 'manual'))"
        );

        DB::statement(
            "ALTER TABLE points_entries ADD CONSTRAINT points_entries_sign_matches_type
             CHECK (
                 (type IN ('purchase', 'penalty_reversal') AND points > 0)
                 OR (type IN ('return', 'penalty') AND points < 0)
                 OR type = 'manual'
             )"
        );
    }

    public function down(): void
    {
        DB::statement("DELETE FROM points_entries WHERE type = 'penalty_reversal'");

        DB::statement('ALTER TABLE points_entries DROP CONSTRAINT points_entries_type_valid');
        DB::statement('ALTER TABLE points_entries DROP CONSTRAINT points_entries_sign_matches_type');

        DB::statement(
            "ALTER TABLE points_entries ADD CONSTRAINT points_entries_type_valid
             CHECK (type IN ('purchase', 'return', 'penalty', 'manual'))"
        );

        DB::statement(
            "ALTER TABLE points_entries ADD CONSTRAINT points_entries_sign_matches_type
             CHECK (
                 (type = 'purchase' AND points > 0)
                 OR (type IN ('return', 'penalty') AND points < 0)
                 OR type = 'manual'
             )"
        );
    }
};
