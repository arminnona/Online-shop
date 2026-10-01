<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سفارش.
 *
 * این جدول پر از ستون‌های **نسخه ثابت** است و این به عمد است (SPEC بخش
 * ۱۲): گروه مشتری، نرخ مالیات، آدرس و مبلغ‌ها همه در لحظه ثبت کپی
 * می‌شوند. اگر فردا نرخ مالیات یا آدرس مشتری عوض شود، فاکتور دیروز
 * نباید عوض شود — و با ارجاع به جدول‌های زنده، عوض می‌شد.
 *
 * دو چیز که ذخیره **نمی‌شوند** چون مشتق‌اند و کهنه می‌شوند:
 *
 *   • **برچسب معوق:** از `payment_due_at` و مبلغ پرداخت‌شده درمی‌آید.
 *     ستون جداگانه یعنی ردیفی که سرِ وقت به‌روز نشده، تا ابد دروغ
 *     بگوید. `overdue_notified_at` ذخیره می‌شود، ولی آن تاریخِ یک
 *     **رویداد** است، نه یک وضعیت.
 *   • **وضعیت پرداخت:** از جمع پرداخت‌های تأییدشده درمی‌آید.
 *     `paid_rial` به‌عنوان جمعِ نگه‌داشته‌شده هست تا فهرست سفارش‌ها به
 *     join نیاز نداشته باشد، ولی مرجع، خود جدول پرداخت است.
 *
 * @see docs/SPEC.md بخش ۱۲ و ۱۳ — docs/DECISIONS.md تصمیم ۷۹
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();

            /*
             | شماره سفارش که مشتری می‌بیند و در پیامک و فاکتور می‌آید.
             |
             | جدا از `id` است: شناسه ردیف، تعداد سفارش‌های کل سامانه را
             | لو می‌دهد و در فاکتور هم زشت است.
             */
            $table->string('number', 24)->unique();

            // مشتری حذف نمی‌شود تا سفارشش بماند؛ پس restrict.
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();

            /*
             | گروه مشتری در لحظه خرید.
             |
             | قیمت و مهلت پرداخت و اجازه چک همه از گروه می‌آیند. اگر
             | ادمین فردا مشتری را به گروه دیگری ببرد، سفارش دیروز باید
             | با شرایط همان روز بماند.
             */
            $table->foreignId('group_id')->constrained('customer_groups')->restrictOnDelete();

            $table->string('stage', 32);

            // ─── آدرس، کپی‌شده ───────────────────────────────────────
            $table->foreignId('address_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ship_to_name')->nullable();
            $table->string('ship_to_province')->nullable();
            $table->string('ship_to_city')->nullable();
            $table->text('ship_to_address')->nullable();
            $table->string('ship_to_postal_code', 10)->nullable();
            $table->string('ship_to_phone', 15)->nullable();

            // ─── مبلغ‌ها، همه ریال صحیح ─────────────────────────────
            $table->bigInteger('items_gross_rial');
            $table->bigInteger('items_net_rial');
            $table->bigInteger('vat_rial');
            $table->bigInteger('shipping_rial');

            // اعتباری که مشتری در همین خرید خرج کرد (فاز ۲؛ فعلاً صفر)
            $table->bigInteger('credit_used_rial')->default(0);

            // مبلغ قابل پرداخت = کالاها + ارسال − اعتبار مصرف‌شده
            $table->bigInteger('total_rial');

            // جمع پرداخت‌های **تأییدشده**
            $table->bigInteger('paid_rial')->default(0);

            // نرخ مالیات همان روز
            $table->unsignedInteger('vat_rate_bp');

            // اعتباری که این خرید می‌سازد؛ وضعیتش در دفتر اعتبار است
            $table->bigInteger('earned_credit_rial')->default(0);

            // ─── زمان‌ها ────────────────────────────────────────────
            $table->timestampTz('placed_at');

            // مهلت پرداخت = زمان ثبت + مهلت گروه
            $table->timestampTz('payment_due_at')->nullable();

            // آخرین بار که یادآوری معوق فرستاده شد
            $table->timestampTz('overdue_notified_at')->nullable();

            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();

            // یادداشت خود مشتری هنگام ثبت
            $table->string('customer_note', 1000)->nullable();

            $table->timestamps();

            $table->index(['stage', 'placed_at']);
            $table->index(['customer_id', 'placed_at']);
            $table->index('payment_due_at');
        });

        /*
         | مبلغ منفی در هیچ‌کدام از این ستون‌ها معنا ندارد.
         |
         | در خود دیتابیس و نه فقط در کد: این اعداد پایه حساب شرکا و
         | اعتبار مشتری‌اند و یک باگ در یک مسیر فرعی نباید بتواند
         | سفارشی با مبلغ منفی جا بگذارد.
         */
        DB::statement(
            'ALTER TABLE orders ADD CONSTRAINT orders_amounts_not_negative
             CHECK (
                 items_gross_rial >= 0 AND items_net_rial >= 0 AND vat_rial >= 0
                 AND shipping_rial >= 0 AND credit_used_rial >= 0
                 AND total_rial >= 0 AND paid_rial >= 0 AND earned_credit_rial >= 0
             )'
        );

        // مالیات بخشی از مبلغ است، نه اضافه بر آن (قیمت‌ها شامل مالیات‌اند).
        DB::statement(
            'ALTER TABLE orders ADD CONSTRAINT orders_net_and_vat_make_gross
             CHECK (items_net_rial + vat_rial = items_gross_rial)'
        );

        // لغو بی‌دلیل ثبت نمی‌شود؛ SPEC بخش ۱۱ برای هر تغییر دلیل می‌خواهد.
        DB::statement(
            "ALTER TABLE orders ADD CONSTRAINT orders_cancel_has_reason
             CHECK (
                 cancelled_at IS NULL
                 OR (cancel_reason IS NOT NULL AND btrim(cancel_reason) <> '')
             )"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
