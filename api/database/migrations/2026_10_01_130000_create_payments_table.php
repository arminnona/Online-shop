<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * پرداخت‌های یک سفارش.
 *
 * **یک سفارش چند پرداخت دارد** (SPEC بخش ۱۴) و وضعیت پرداخت سفارش از
 * جمع پرداخت‌های **تأییدشده** درمی‌آید، نه از یک ستون روی سفارش.
 *
 * چرا یک جدول برای همه روش‌ها و نه جدولی برای هر روش: چیزی که همه
 * روش‌ها دارند (مبلغ، وضعیت بررسی، سند، دلیل رد) بیشتر از چیزی است که
 * مخصوص هرکدام است. ستون‌های مخصوص چک nullable هستند و CHECK تضمین
 * می‌کند فقط برای چک پر باشند — این ارزان‌تر از join با چهار جدول در
 * هر فهرست پرداخت است.
 *
 * **چک وضعیت دوم دارد.** «تأیید پرداخت» یعنی حسابدار چک را دیده و
 * پذیرفته؛ «پاس شدن» یعنی پول رسیده. قاطی کردنشان یعنی سفارشی که چکش
 * هنوز نقد نشده، تسویه‌شده حساب شود.
 *
 * @see docs/SPEC.md بخش ۱۴ — docs/DECISIONS.md تصمیم ۸۴
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('order_id')->constrained()->cascadeOnDelete();

            $table->string('method', 32);
            $table->string('status', 32);

            $table->bigInteger('amount_rial');

            // تاریخ خودِ پرداخت؛ ممکن است با تاریخ ثبتش یکی نباشد.
            $table->timestampTz('paid_at')->nullable();

            // شماره پیگیری یا مرجع تراکنش
            $table->string('reference', 64)->nullable();

            // چهار رقم آخر کارت — بیشترش را نگه نمی‌داریم.
            $table->string('card_last4', 4)->nullable();

            // ─── مخصوص چک ───────────────────────────────────────────
            $table->string('cheque_number', 32)->nullable();

            // شناسه صیادی: ۱۶ رقم
            $table->string('cheque_sayad_id', 16)->nullable();

            $table->string('cheque_bank', 64)->nullable();
            $table->date('cheque_due_date')->nullable();

            // دریافت‌شده / به بانک رفته / پاس‌شده / برگشتی
            $table->string('cheque_status', 32)->nullable();

            // یادآوری سررسید؛ ۱۰ روز قبل، یک بار
            $table->timestampTz('cheque_reminded_at')->nullable();

            // ─── سند و بررسی ────────────────────────────────────────
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('reject_reason', 500)->nullable();

            // چه کسی ثبت کرد: مشتری یا کارمند
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('note', 500)->nullable();

            $table->timestamps();

            $table->index(['order_id', 'id']);
            $table->index(['status', 'created_at']);
            // چک‌های نزدیک سررسید و برگشتی‌ها
            $table->index(['cheque_status', 'cheque_due_date']);
        });

        DB::statement(
            'ALTER TABLE payments ADD CONSTRAINT payments_amount_positive
             CHECK (amount_rial > 0)'
        );

        // رد شدن بی‌دلیل ثبت نمی‌شود؛ مشتری باید بداند چرا.
        DB::statement(
            "ALTER TABLE payments ADD CONSTRAINT payments_rejected_has_reason
             CHECK (
                 status <> 'rejected'
                 OR (reject_reason IS NOT NULL AND btrim(reject_reason) <> '')
             )"
        );

        /*
         | چک باید مشخصاتش را داشته باشد و بقیه روش‌ها نباید.
         |
         | در خود دیتابیس، چون «چکِ بی‌شماره» در گزارش چک‌ها ردیفی است
         | که هیچ‌کس نمی‌تواند پیگیری‌اش کند، و «فیشِ دارای شناسه صیادی»
         | یعنی جایی دو روش قاطی شده‌اند.
         */
        DB::statement(
            "ALTER TABLE payments ADD CONSTRAINT payments_cheque_fields_match_method
             CHECK (
                 (
                     method = 'cheque'
                     AND cheque_number IS NOT NULL
                     AND cheque_due_date IS NOT NULL
                     AND cheque_status IS NOT NULL
                 )
                 OR (
                     method <> 'cheque'
                     AND cheque_number IS NULL
                     AND cheque_sayad_id IS NULL
                     AND cheque_due_date IS NULL
                     AND cheque_status IS NULL
                 )
             )"
        );

        // کارت‌به‌کارت چهار رقم آخر می‌خواهد (SPEC بخش ۱۴).
        DB::statement(
            "ALTER TABLE payments ADD CONSTRAINT payments_card_transfer_has_last4
             CHECK (method <> 'card_transfer' OR card_last4 IS NOT NULL)"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
