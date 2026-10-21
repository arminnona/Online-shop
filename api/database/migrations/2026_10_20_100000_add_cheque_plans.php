<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * قیمت چکیِ روزشمار، رأس سبد و مراحل بررسی چک.
 *
 *   • **کالا و پکیج** «طرح چک» می‌گیرند: `cheque_mode` (پیش‌فرض تنظیمات یا
 *     دستی) و `cheque_points` (نقطه‌های روز ← درصد، برای حالت دستی).
 *     قیمت چکی قدیمی (`base_cheque_price_rial` و مدتش) دور ریخته نمی‌شود:
 *     به یک طرح دستیِ تک‌نقطه تبدیل می‌شود که در همان روز، همان قیمت را
 *     می‌دهد. ستون‌های قدیمی هم می‌مانند.
 *   • **ردیف سفارش** روزِ حساب‌شده و درصد اعمال‌شده را نگه می‌دارد تا
 *     تغییر بعدی طرح، فاکتور امروز را عوض نکند.
 *   • **سفارش** «تاریخ تسویه» (رأس) را نگه می‌دارد: چک‌ها با هر تعداد و هر
 *     مبلغی باشند، رأسشان از این روز دیرتر نمی‌شود.
 *   • **چک** مراحل بررسی می‌گیرد (مبلغ و تاریخ، صیادی، دریافت اصل) و هر
 *     تصمیم با نام تصمیم‌گیرنده در `payment_cheque_events` می‌ماند.
 *   • چکِ ثبت‌شده در صفحهٔ پرداخت ممکن است شمارهٔ سریال نداشته باشد و فقط
 *     شناسهٔ صیاد داشته باشد؛ قید دیتابیس یکی از این دو را می‌خواهد.
 *
 * @see docs/CHEQUE_PLAN.md
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['products', 'packages'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->string('cheque_mode', 10)->nullable()->after('base_cheque_max_days');
                $table->json('cheque_points')->nullable()->after('cheque_mode');
            });

            $this->convertLegacyPrices($table);
        }

        Schema::table('order_lines', function (Blueprint $table): void {
            $table->unsignedSmallInteger('cheque_days')->nullable()->after('price_type');
            $table->decimal('cheque_percent', 9, 4)->nullable()->after('cheque_days');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedSmallInteger('cheque_term_days')->nullable()->after('cheque_max_days');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->string('cheque_step', 20)->nullable()->after('cheque_status');
        });

        Schema::create('payment_cheque_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            // approve | reject | submit
            $table->string('action', 12);
            // مرحله‌ای که تصمیم درباره‌اش گرفته شد
            $table->string('step', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['payment_id', 'id']);
        });

        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_cheque_fields_match_method');
        DB::statement(
            "ALTER TABLE payments ADD CONSTRAINT payments_cheque_fields_match_method
             CHECK (
                 (
                     method = 'cheque'
                     AND (cheque_number IS NOT NULL OR cheque_sayad_id IS NOT NULL)
                     AND cheque_due_date IS NOT NULL
                     AND cheque_status IS NOT NULL
                 )
                 OR (
                     method <> 'cheque'
                     AND cheque_number IS NULL
                     AND cheque_sayad_id IS NULL
                     AND cheque_due_date IS NULL
                     AND cheque_status IS NULL
                     AND cheque_step IS NULL
                 )
             )"
        );

        $this->grantSayadPermission();
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_cheque_fields_match_method');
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

        Schema::dropIfExists('payment_cheque_events');

        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('cheque_step'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('cheque_term_days'));
        Schema::table('order_lines', fn (Blueprint $table) => $table->dropColumn(['cheque_days', 'cheque_percent']));

        foreach (['products', 'packages'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn(['cheque_mode', 'cheque_points']));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->where('name', 'cheques.verify_sayad')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * قیمت چکی ثابت ← طرح دستیِ تک‌نقطه.
     *
     * درصد = (قیمت چکی − قیمت پایه) ÷ قیمت پایه، در روزِ حداکثر مدت. قیمت
     * چکیِ کمتر از نقد، درصد صفر می‌گیرد: طرح چک تخفیف نمی‌دهد. مدتِ خالی
     * (قدیم: «بدون سقف») ۳۰ روز فرض می‌شود.
     */
    private function convertLegacyPrices(string $table): void
    {
        DB::table($table)
            ->whereNotNull('base_cheque_price_rial')
            ->where('base_price_rial', '>', 0)
            ->orderBy('id')
            ->select(['id', 'base_price_rial', 'base_cheque_price_rial', 'base_cheque_max_days'])
            ->chunk(500, function ($rows) use ($table): void {
                foreach ($rows as $row) {
                    $base = (int) $row->base_price_rial;
                    $cheque = (int) $row->base_cheque_price_rial;
                    $days = (int) ($row->base_cheque_max_days ?? 30);

                    $percent = max(0, round(($cheque - $base) / $base * 100, 4));

                    DB::table($table)->where('id', $row->id)->update([
                        'cheque_mode' => 'manual',
                        'cheque_points' => json_encode([['day' => max(1, $days), 'percent' => $percent]]),
                    ]);
                }
            });
    }

    /**
     * «تأیید صیادی» دسترسی جداست تا به نقش مالی داده شود. روی نصب موجود به
     * نقش‌هایی می‌رسد که امروز چک را مدیریت می‌کنند؛ مدیر کل همه را دارد.
     */
    private function grantSayadPermission(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (! Permission::query()->where('name', 'cheques.manage')->exists()) {
            return;
        }

        Permission::findOrCreate('cheques.verify_sayad');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::query()
            ->whereHas('permissions', fn ($query) => $query->where('name', 'cheques.manage'))
            ->each(fn (Role $role) => $role->givePermissionTo('cheques.verify_sayad'));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
