<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * پکیج: مجموعه‌ای از محصولات با یک قیمت.
 *
 * **ظرفیت ذخیره نمی‌شود** و هر بار از موجودی آزاد اجزا حساب می‌شود
 * (ACCOUNTING §۲). ستون ظرفیت داشتن یعنی عددی که با هر فروش و هر رسید
 * کهنه می‌شود و باید همه‌جا به‌روز شود.
 *
 * پکیج دسته ندارد و مشخصه هم ندارد: آن‌ها متعلق به محصول‌اند.
 *
 * @see docs/SPEC.md بخش ۵
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table): void {
            $table->id();

            $table->string('sku', 64)->unique();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();

            $table->enum('status', ['draft', 'active', 'hidden', 'archived'])->default('draft');
            $table->enum('out_of_stock_behavior', ['hide', 'show_label'])->default('show_label');

            // قیمت پایه پکیج، شامل مالیات
            $table->bigInteger('base_price_rial')->default(0);

            $table->bigInteger('credit_cap_per_unit_rial')->nullable();

            /*
             | روش سهم اجزا از قیمت:
             |   auto   → به نسبت قیمت پایه هر جزء × تعداد
             |   manual → سهم تعیین‌شده برای هر جزء در package_items
             |
             | @see docs/ACCOUNTING.md بخش ۳ — docs/DECISIONS.md تصمیم ۱۳
             */
            $table->enum('share_mode', ['auto', 'manual'])->default('auto');

            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packages');
    }
};
