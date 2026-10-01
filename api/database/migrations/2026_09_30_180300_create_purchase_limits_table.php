<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سقف خرید یک کالا برای یک گروه مشتری.
 *
 * هر ستون **خالی یعنی بدون محدودیت**؛ پس ردیفی که همه ستون‌هایش خالی
 * است با نبودن ردیف یکی است.
 *
 * سقف پکیج جدا از سقف محصولات داخل آن است: ردیف پکیج روی خود پکیج ثبت
 * می‌شود و اجزایش جداگانه سقف خودشان را دارند. تنظیم سراسری
 * `limits.count_package_components` می‌تواند این را عوض کند (پیش‌فرض
 * خاموش).
 *
 * @see docs/SPEC.md بخش ۸
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_limits', function (Blueprint $table): void {
            $table->id();

            $table->morphs('priceable');

            $table->foreignId('group_id')->constrained('customer_groups')->cascadeOnDelete();

            // حداقل تعداد در هر سفارش.
            $table->unsignedInteger('min_qty')->nullable();

            $table->unsignedInteger('max_per_order')->nullable();

            /*
             | حداکثر در **ماه شمسی**: جمع سفارش‌های لغونشده مشتری در ماه
             | جاری. مرز ماه با تقویم شمسی و منطقه زمانی فروشگاه حساب
             | می‌شود، نه ماه میلادی — وگرنه سقف وسط ماه مشتری صفر می‌شد.
             */
            $table->unsignedInteger('max_per_month')->nullable();

            // مضرب خرید؛ مثلاً ۱۰ یعنی فقط ۱۰ و ۲۰ و ۳۰.
            $table->unsignedInteger('step')->nullable();

            $table->timestamps();

            // یک کالا برای یک گروه، یک ردیف سقف.
            $table->unique(['priceable_type', 'priceable_id', 'group_id'], 'purchase_limits_unique');
        });

        /*
         | صفر در این ستون‌ها معنای درستی ندارد: «حداکثر صفر» یعنی کالا
         | قابل خرید نیست، که کارِ وضعیت کالا و قوانین نمایش است نه سقف،
         | و «مضرب صفر» تقسیم بر صفر است.
         */
        DB::statement(
            'ALTER TABLE purchase_limits ADD CONSTRAINT purchase_limits_values_positive
             CHECK (
                 (min_qty IS NULL OR min_qty >= 1)
                 AND (max_per_order IS NULL OR max_per_order >= 1)
                 AND (max_per_month IS NULL OR max_per_month >= 1)
                 AND (step IS NULL OR step >= 1)
             )'
        );

        // سقف هر سفارش کمتر از حداقل، هر سفارشی را رد می‌کرد.
        DB::statement(
            'ALTER TABLE purchase_limits ADD CONSTRAINT purchase_limits_order_range_sane
             CHECK (min_qty IS NULL OR max_per_order IS NULL OR max_per_order >= min_qty)'
        );

        // سقف ماهانه کمتر از سقف یک سفارش، سقف سفارش را بی‌معنا می‌کرد.
        DB::statement(
            'ALTER TABLE purchase_limits ADD CONSTRAINT purchase_limits_month_covers_order
             CHECK (max_per_month IS NULL OR max_per_order IS NULL OR max_per_month >= max_per_order)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_limits');
    }
};
