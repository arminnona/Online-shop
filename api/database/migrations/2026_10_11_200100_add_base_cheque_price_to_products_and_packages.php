<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * قیمت پایه چکی روی محصول و پکیج (پلن وفاداری، فاز ۲).
 *
 * مثل `base_price_rial` ستون خود کالاست، نه ردیف `price_rows`. خالی
 * بودن یعنی این کالا قیمت چکی ندارد و در حالت چکی قابل خرید نیست؛
 * هیچ‌وقت به قیمت نقدی برنمی‌گردد.
 *
 * قیمت و مدت همیشه با هم می‌آیند: قیمت چکیِ بی‌مدت، سقف سررسید چک را
 * نامعلوم می‌گذاشت.
 */
return new class extends Migration
{
    private const TABLES = ['products', 'packages'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->bigInteger('base_cheque_price_rial')->nullable();
                $table->unsignedInteger('base_cheque_max_days')->nullable();
            });

            DB::statement(
                "ALTER TABLE {$name} ADD CONSTRAINT {$name}_base_cheque_price_not_negative
                 CHECK (base_cheque_price_rial IS NULL OR base_cheque_price_rial >= 0)"
            );

            DB::statement(
                "ALTER TABLE {$name} ADD CONSTRAINT {$name}_base_cheque_pair
                 CHECK (
                     (base_cheque_price_rial IS NULL AND base_cheque_max_days IS NULL)
                     OR (base_cheque_price_rial IS NOT NULL AND base_cheque_max_days IS NOT NULL AND base_cheque_max_days > 0)
                 )"
            );
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            DB::statement("ALTER TABLE {$name} DROP CONSTRAINT {$name}_base_cheque_pair");
            DB::statement("ALTER TABLE {$name} DROP CONSTRAINT {$name}_base_cheque_price_not_negative");

            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn(['base_cheque_price_rial', 'base_cheque_max_days']);
            });
        }
    }
};
