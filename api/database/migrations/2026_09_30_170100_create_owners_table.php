<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * شریک (مالک کالا).
 *
 * دو نوع دارد:
 *   • **اصلی** (core): کارمزد نمی‌دهد، درصد سهم دارد، و هزینه اعتبار
 *     مشتری از سود او کم می‌شود.
 *   • **عادی** (regular): درصدی از سودش را به‌عنوان کارمزد می‌دهد.
 *
 * جمع درصد سهم همه شرکای اصلی باید ۱۰۰٪ باشد. این قاعده در لایه منطق
 * بررسی می‌شود، نه با CHECK، چون بین چند ردیف است.
 *
 * @see docs/SPEC.md بخش ۹ — docs/DECISIONS.md تصمیم ۲۰ و ۲۱
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owners', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->enum('type', ['core', 'regular']);

            // درصدها به واحد صدم درصد: ۱۲٪ یعنی ۱۲۰۰.
            $table->unsignedInteger('commission_rate_bp')->default(0);
            $table->unsignedInteger('core_share_bp')->default(0);

            // حساب کاربری برای پنل شریک؛ اختیاری است.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owners');
    }
};
