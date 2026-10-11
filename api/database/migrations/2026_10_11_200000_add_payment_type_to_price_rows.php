<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * قیمت چکی: نوع پرداخت روی ردیف قیمتی و تاریخچه قیمت.
 *
 * هر کالا دو قیمت دارد: نقدی و چکی (پلن وفاداری، فاز ۲). ردیف چکی
 * همان ساختار پله‌ای را دارد و ستون `max_cheque_days` حداکثر مدت چک را
 * روی همان ردیف نگه می‌دارد.
 *
 * یکتایی ردیف حالا شامل نوع پرداخت است؛ وگرنه پله نقدی و چکی با یک
 * «حداقل تعداد» هم‌زمان نمی‌توانستند وجود داشته باشند.
 *
 * ردیف‌های فعلی همه نقدی‌اند (پیش‌فرض ستون)، پس رفتار قیمت‌گذاری فعلی
 * عوض نمی‌شود.
 *
 * `price_changes.payment_type` هم همین‌طور: تاریخچه قیمت چکی (ردیف
 * پله‌ای و قیمت پایه چکی) باید از تاریخچه نقدی قابل تشخیص باشد.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۲
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_rows', function (Blueprint $table): void {
            $table->dropUnique('price_rows_unique');
            $table->dropIndex('price_rows_lookup');
        });

        Schema::table('price_rows', function (Blueprint $table): void {
            // `cash` یا `cheque`؛ مقدار در CHECK پایین قفل می‌شود.
            $table->string('payment_type', 16)->default('cash')->after('group_id');

            // فقط ردیف چکی؛ برای نقدی خالی است.
            $table->unsignedInteger('max_cheque_days')->nullable()->after('price_rial');

            $table->unique(
                ['priceable_type', 'priceable_id', 'group_id', 'payment_type', 'min_qty'],
                'price_rows_unique',
            );

            $table->index(
                ['priceable_type', 'priceable_id', 'group_id', 'payment_type'],
                'price_rows_lookup',
            );
        });

        DB::statement(
            "ALTER TABLE price_rows ADD CONSTRAINT price_rows_payment_type_valid
             CHECK (payment_type IN ('cash', 'cheque'))"
        );

        // مدت چک فقط برای ردیف چکی است و آنجا باید مثبت باشد.
        DB::statement(
            "ALTER TABLE price_rows ADD CONSTRAINT price_rows_cheque_days_match_type
             CHECK (
                 (payment_type = 'cheque' AND max_cheque_days IS NOT NULL AND max_cheque_days > 0)
                 OR (payment_type = 'cash' AND max_cheque_days IS NULL)
             )"
        );

        Schema::table('price_changes', function (Blueprint $table): void {
            $table->string('payment_type', 16)->default('cash')->after('group_id');
        });

        DB::statement(
            "ALTER TABLE price_changes ADD CONSTRAINT price_changes_payment_type_valid
             CHECK (payment_type IN ('cash', 'cheque'))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE price_changes DROP CONSTRAINT price_changes_payment_type_valid');

        Schema::table('price_changes', function (Blueprint $table): void {
            $table->dropColumn('payment_type');
        });

        // ردیف چکی در یکتایی قدیمی جا ندارد (با ردیف نقدی هم‌کلید می‌شود).
        DB::statement("DELETE FROM price_rows WHERE payment_type = 'cheque'");

        DB::statement('ALTER TABLE price_rows DROP CONSTRAINT price_rows_cheque_days_match_type');
        DB::statement('ALTER TABLE price_rows DROP CONSTRAINT price_rows_payment_type_valid');

        Schema::table('price_rows', function (Blueprint $table): void {
            $table->dropUnique('price_rows_unique');
            $table->dropIndex('price_rows_lookup');
            $table->dropColumn(['payment_type', 'max_cheque_days']);
        });

        Schema::table('price_rows', function (Blueprint $table): void {
            $table->unique(['priceable_type', 'priceable_id', 'group_id', 'min_qty'], 'price_rows_unique');
            $table->index(['priceable_type', 'priceable_id', 'group_id'], 'price_rows_lookup');
        });
    }
};
