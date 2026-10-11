<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * قیدهای CHECK (مبلغ نامنفی، ضریب واحد، سقف basis point) و ایندکس
 * کلیدهای خارجی که ایندکس نداشتند.
 *
 * هر CHECK اول NOT VALID اضافه می‌شود (ردیف‌های تازه را همین حالا
 * می‌پاید) و فقط اگر داده فعلی تمیز باشد VALIDATE می‌شود؛ وگرنه نیمه‌فعال
 * می‌ماند و مهاجرت روی داده قدیمی نمی‌شکند.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: string, 2: string}> جدول، نام قید، شرط */
    private const CHECKS = [
        ['products', 'products_prices_non_negative', 'base_price_rial >= 0 AND (credit_cap_per_unit_rial IS NULL OR credit_cap_per_unit_rial >= 0)'],
        ['packages', 'packages_prices_non_negative', 'base_price_rial >= 0 AND (credit_cap_per_unit_rial IS NULL OR credit_cap_per_unit_rial >= 0)'],
        ['stock_lots', 'stock_lots_unit_cost_non_negative', 'unit_cost_rial >= 0'],
        ['product_units', 'product_units_factor_min_one', 'factor >= 1'],
        ['customers', 'customers_credit_rate_bp_max', 'credit_rate_bp <= 10000'],
        ['customer_groups', 'customer_groups_credit_rate_bp_max', 'default_credit_rate_bp <= 10000'],
        ['owners', 'owners_bp_max', 'commission_rate_bp <= 10000 AND core_share_bp <= 10000'],
        ['package_items', 'package_items_manual_share_bp_max', 'manual_share_bp IS NULL OR manual_share_bp <= 10000'],
        ['festivals', 'festivals_percent_bp_max', 'percent_bp IS NULL OR percent_bp <= 10000'],
    ];

    /** @var list<array{0: string, 1: string}> جدول، ستون */
    private const INDEXES = [
        ['package_items', 'product_id'],
        ['wishlist_items', 'product_id'],
        ['reviews', 'customer_id'],
        ['visibility_rules', 'group_id'],
        ['price_rows', 'group_id'],
        ['stock_lots', 'warehouse_id'],
    ];

    public function up(): void
    {
        foreach (self::CHECKS as [$table, $name, $condition]) {
            $this->addCheck($table, $name, $condition);
        }

        foreach (self::INDEXES as [$table, $column]) {
            if (Schema::hasColumn($table, $column)) {
                DB::statement("CREATE INDEX IF NOT EXISTS {$table}_{$column}_index ON {$table} ({$column})");
            }
        }
    }

    public function down(): void
    {
        foreach (self::CHECKS as [$table, $name]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        }

        foreach (self::INDEXES as [$table, $column]) {
            DB::statement("DROP INDEX IF EXISTS {$table}_{$column}_index");
        }
    }

    private function addCheck(string $table, string $name, string $condition): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $exists = DB::selectOne('SELECT 1 AS present FROM pg_constraint WHERE conname = ?', [$name]);

        if ($exists !== null) {
            return;
        }

        try {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition}) NOT VALID");
        } catch (Throwable) {
            return; // ستونی که انتظار می‌رفت نیست؛ قید بی‌صدا رد می‌شود.
        }

        $violations = DB::selectOne("SELECT 1 AS bad FROM {$table} WHERE NOT ({$condition}) LIMIT 1");

        if ($violations === null) {
            DB::statement("ALTER TABLE {$table} VALIDATE CONSTRAINT {$name}");
        }
    }
};
