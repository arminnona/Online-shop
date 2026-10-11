<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * کلید یکتایی ثبت سفارش (هدر Idempotency-Key).
 *
 * دوبار زدن دکمه یا تلاش دوباره شبکه، همان سفارش را برمی‌گرداند و سفارش
 * دوم نمی‌سازد. یکتایی به ازای (مشتری، کلید) است و ردیف‌های بدون کلید
 * را درگیر نمی‌کند.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE orders ADD COLUMN IF NOT EXISTS idempotency_key VARCHAR(100) NULL');
        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS orders_customer_idempotency_key_unique
             ON orders (customer_id, idempotency_key) WHERE idempotency_key IS NOT NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS orders_customer_idempotency_key_unique');
        DB::statement('ALTER TABLE orders DROP COLUMN IF EXISTS idempotency_key');
    }
};
