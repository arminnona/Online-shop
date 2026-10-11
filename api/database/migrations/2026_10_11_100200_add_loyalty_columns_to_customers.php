<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سطح فعلی مشتری، قفل دستی و override سقف چک.
 *
 * `level_id` عمداً nullable است: ستون اول خالی ساخته می‌شود و
 * مایگریشن داده بعدی همه را روی سطح پایه می‌گذارد. از آن به بعد کد
 * مشتری تازه را با سطح پایه می‌سازد و `ChequeLimit` برای مشتری بی‌سطح هم
 * به سطح پایه برمی‌گردد.
 *
 * @see docs/LOYALTY_PLAN.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            // سطح حذف نمی‌شود تا مشتری بی‌سطح نماند.
            $table->foreignId('level_id')->nullable()
                ->constrained('loyalty_levels')->restrictOnDelete();

            // قفل دستی: محاسبه خودکار سطح روی این مشتری ننویسد.
            $table->boolean('level_locked')->default(false);

            // override سقف چک، به ریال؛ NULL یعنی سقف سطح. صفر یعنی ممنوع.
            $table->bigInteger('cheque_limit_override_rial')->nullable();
        });

        DB::statement(
            'ALTER TABLE customers ADD CONSTRAINT customers_cheque_limit_override_not_negative
             CHECK (cheque_limit_override_rial IS NULL OR cheque_limit_override_rial >= 0)'
        );
    }

    public function down(): void
    {
        DB::statement(
            'ALTER TABLE customers DROP CONSTRAINT IF EXISTS customers_cheque_limit_override_not_negative'
        );

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('level_id');
            $table->dropColumn(['level_locked', 'cheque_limit_override_rial']);
        });
    }
};
