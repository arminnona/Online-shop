<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * حساب «اعتبار جذب‌نشده» شرکای اصلی — ACCOUNTING بخش ۶.
 *
 * وقتی ادمین اعتبار دستی به مشتری می‌دهد، هزینه‌اش جایی باید برود؛ چون
 * هیچ فروشی پشتش نیست، به سود هیچ ردیفی وصل نمی‌شود. به‌جایش، هزینه به
 * درصد سهم بین شرکای اصلی فعال تقسیم می‌شود و در این دو جدول **فقط-درج**
 * نگه داشته می‌شود — همان قاعده‌ای که `credit_entries` و `stock_movements`
 * دارند: مانده ذخیره نمی‌شود، از جمع تاریخچه درمی‌آید.
 *
 * دو جدول، نه یکی، چون دو سؤال متفاوت‌اند:
 *
 *   • **`unabsorbed_credit_charges`**: «این مالک از این اعتبار دستی
 *     چقدر بدهکار شد؟» — یک ردیف به ازای هر (مالک، اعتبار دستی)،
 *     مبلغش ثابت و هرگز عوض نمی‌شود.
 *
 *   • **`unabsorbed_credit_absorptions`**: «چقدر از آن بدهی تا الان
 *     پرداخت شده؟» — هر فروش بعدی که از سود این مالک کم می‌کند، یک
 *     ردیف اینجا می‌گذارد. مانده هر بدهی = مبلغ ثابتش منهای جمع
 *     پرداخت‌هایش.
 *
 * **کدام بدهی اول پرداخت می‌شود:** قدیمی‌ترین بدهی باز همان مالک —
 * همان فلسفه اول‌ورودِ مصرف اعتبار مشتری، چون داده هر دو append-only
 * است و ترتیب تنها راه عادلانه بودن است.
 *
 * @see docs/ACCOUNTING.md بخش ۶ — docs/DECISIONS.md تصمیم ۱۵۳ تا ۱۵۶
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unabsorbed_credit_charges', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('owner_id')->constrained()->restrictOnDelete();
            $table->foreignId('credit_entry_id')->constrained()->restrictOnDelete();

            // سهم این مالک از هزینه همان اعتبار دستی؛ ثابت، هرگز عوض نمی‌شود.
            $table->bigInteger('amount_rial');

            $table->timestampTz('created_at');

            $table->index(['owner_id', 'created_at']);
            $table->index('credit_entry_id');
        });

        DB::statement(
            'ALTER TABLE unabsorbed_credit_charges ADD CONSTRAINT unabsorbed_credit_charges_amount_positive
             CHECK (amount_rial > 0)'
        );

        Schema::create('unabsorbed_credit_absorptions', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('charge_id')->constrained('unabsorbed_credit_charges')->restrictOnDelete();

            /*
             | ردیف سهم مالک از یک فروش که این پرداخت از آن کم شد؛
             | انقضا منبع این ستون را ندارد چون پشت هیچ فروشی نیست.
             */
            $table->foreignId('order_line_owner_share_id')->nullable()
                ->constrained()->nullOnDelete();

            $table->string('source', 16);
            $table->bigInteger('amount_rial');

            $table->timestampTz('created_at');

            $table->index('charge_id');
        });

        DB::statement(
            'ALTER TABLE unabsorbed_credit_absorptions ADD CONSTRAINT unabsorbed_credit_absorptions_amount_positive
             CHECK (amount_rial > 0)'
        );

        // انقضا سهم فروش ندارد؛ جذب واقعی همیشه دارد.
        DB::statement(
            "ALTER TABLE unabsorbed_credit_absorptions ADD CONSTRAINT unabsorbed_credit_absorptions_source_matches_share
             CHECK (
                 (source = 'absorption' AND order_line_owner_share_id IS NOT NULL)
                 OR (source = 'expiry_write_off' AND order_line_owner_share_id IS NULL)
             )"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('unabsorbed_credit_absorptions');
        Schema::dropIfExists('unabsorbed_credit_charges');
    }
};
