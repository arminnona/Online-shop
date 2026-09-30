<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * یک جزء پکیج: یک محصول و تعداد آن در هر پکیج.
 *
 * @see docs/SPEC.md بخش ۵ — docs/ACCOUNTING.md بخش ۲ و ۳
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('package_items', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('package_id')->constrained()->cascadeOnDelete();

            // محصولی که در پکیجی آمده حذف نمی‌شود؛ بایگانی می‌شود.
            $table->foreignId('product_id')->constrained()->restrictOnDelete();

            // تعداد این محصول در **یک** پکیج، به واحد پایه محصول
            $table->unsignedInteger('qty');

            /*
             | سهم دستی این جزء، به واحد صدم درصد. فقط وقتی معنا دارد که
             | `share_mode` پکیج «manual» باشد. جمع سهم‌های دستی همه اجزا
             | باید ۱۰۰٪ (یعنی ۱۰۰۰۰) باشد؛ این قاعده بین چند ردیف است و
             | در لایه منطق بررسی می‌شود.
             |
             | @see docs/ACCOUNTING.md بخش ۳
             */
            $table->unsignedInteger('manual_share_bp')->nullable();

            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            // یک محصول دو بار در یک پکیج نمی‌آید؛ تعدادش زیاد می‌شود.
            $table->unique(['package_id', 'product_id']);

            $table->index(['package_id', 'sort']);
        });

        // جزء با تعداد صفر یعنی ردیفی که در ظرفیت و سهم اثری ندارد ولی
        // در فاکتور دیده می‌شود.
        DB::statement(
            'ALTER TABLE package_items ADD CONSTRAINT package_items_qty_positive
             CHECK (qty > 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('package_items');
    }
};
