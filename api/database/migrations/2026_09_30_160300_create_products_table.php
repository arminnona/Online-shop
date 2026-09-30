<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * محصول.
 *
 * همه مبالغ ستون `*_rial` هستند: ریال و عدد صحیح (bigint). عدد اعشاری
 * برای پول استفاده نمی‌شود.
 *
 * @see docs/SPEC.md بخش ۴ — docs/ACCOUNTING.md بخش ۰
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();

            // کد کالا یکتاست و در فاکتور و اکسل مرجع است.
            $table->string('sku', 64)->unique();

            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();

            /*
             | یک دسته اصلی. حذف دسته‌ای که محصول دارد ممنوع است.
             |
             | nullable است چون **پیش‌نویس می‌تواند ناقص باشد**: فرم
             | مرحله‌ای باید کار نیمه‌تمام را ذخیره کند. قاعده «محصول
             | غیرپیش‌نویس باید دسته و واحد داشته باشد» پایین با یک
             | CHECK در خود دیتابیس اعمال می‌شود.
             */
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();

            // پیش‌نویس / فعال / مخفی / بایگانی
            $table->enum('status', ['draft', 'active', 'hidden', 'archived'])->default('draft');

            // رفتار در ناموجودی: مخفی شود یا با برچسب «ناموجود» بماند
            $table->enum('out_of_stock_behavior', ['hide', 'show_label'])->default('show_label');

            /*
             | مشمول یا معاف از ارزش افزوده. قیمت سایت شامل مالیات است و
             | مالیات در فاکتور جدا نوشته می‌شود.
             |
             | @see docs/ACCOUNTING.md بخش ۴ — docs/DECISIONS.md تصمیم ۱۹
             */
            $table->boolean('is_tax_exempt')->default(false);

            // واحد پایه محصول؛ واحدهای دیگر در product_units
            $table->foreignId('unit_id')->nullable()->constrained()->restrictOnDelete();

            // قیمت گروه «عمومی» برای تعداد ۱، شامل مالیات
            $table->bigInteger('base_price_rial')->default(0);

            /*
             | سقف اعتبار هر واحد. null یعنی این کالا اعتبار نمی‌دهد.
             |
             | @see docs/ACCOUNTING.md بخش ۶
             */
            $table->bigInteger('credit_cap_per_unit_rial')->nullable();

            /*
             | روش کسر موجودی بین مالک‌ها و جای چرخش.
             | `allocation_cursor` ذخیره می‌شود تا روش «مساوی با چرخش» در
             | درازمدت عادلانه بماند.
             |
             | @see docs/SPEC.md بخش ۱۰ — docs/DECISIONS.md تصمیم ۱۴
             */
            $table->string('allocation_strategy', 32)->default('equal_round_robin');
            $table->unsignedInteger('allocation_cursor')->default(0);

            /*
             | تعدادی که در فروش تکی قابل فروش نیست و فقط در پکیج‌ها مصرف
             | می‌شود. روی ظرفیت پکیج اثری ندارد.
             |
             | @see docs/ACCOUNTING.md بخش ۲
             */
            $table->unsignedInteger('reserved_for_packages')->default(0);

            // آستانه هشدار کمبود موجودی
            $table->unsignedInteger('low_stock_threshold')->default(0);

            // مقدار مشخصه‌ها، با کلید تعریف‌شده در attribute_definitions
            $table->jsonb('attributes')->default('{}');

            // شناسه‌های اختیاری کالای پزشکی
            $table->string('irc_code', 32)->nullable();
            $table->string('brand', 120)->nullable();
            $table->string('origin_country', 80)->nullable();

            $table->timestamps();

            // فهرست محصولات یک دسته در فروشگاه
            $table->index(['category_id', 'status']);
            $table->index('status');
        });

        // فیلتر مشخصات در فروشگاه روی همین ستون jsonb اجرا می‌شود.
        DB::statement('CREATE INDEX products_attributes_gin ON products USING gin (attributes jsonb_path_ops)');

        /*
         | فقط پیش‌نویس می‌تواند بی‌دسته یا بی‌واحد باشد. این قاعده در خود
         | دیتابیس می‌ماند تا هیچ مسیری — حتی اکسل یا اسکریپت — نتواند
         | محصول فعالِ ناقص بسازد که در فروشگاه یا فاکتور بشکند.
         */
        DB::statement(<<<'SQL'
            ALTER TABLE products ADD CONSTRAINT products_complete_unless_draft
            CHECK (
                status = 'draft'
                OR (category_id IS NOT NULL AND unit_id IS NOT NULL)
            )
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
