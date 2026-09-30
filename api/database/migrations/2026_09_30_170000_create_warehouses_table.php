<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * انبار.
 *
 * در این نسخه یک انبار داریم و در رابط کاربری نمایش داده نمی‌شود، ولی
 * جدول و کلید خارجی از همین حالا هست تا چند‌انباری شدن (فاز ۳) به
 * migration سنگین و جابجایی داده نیاز نداشته باشد.
 *
 * @see docs/SPEC.md بخش ۹ — docs/DECISIONS.md تصمیم ۲۶
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // فقط یک انبار می‌تواند پیش‌فرض باشد.
        DB::statement(
            'CREATE UNIQUE INDEX warehouses_single_default
             ON warehouses (is_default) WHERE is_default = true'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
