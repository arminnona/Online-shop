<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نوبت چرخش کسر موجودی.
 *
 * روش «مساوی با چرخش» تعداد را بین مالک‌ها مساوی پخش می‌کند، ولی
 * واحدهای **باقیمانده** بخش‌پذیر نیستند. اگر همیشه به اولین مالک برسند،
 * در درازمدت یک مالک همیشه یک واحد بیشتر می‌فروشد.
 *
 * برای همین آخرین مالکی که واحد باقیمانده گرفت ذخیره می‌شود و پخش بعدی
 * از **بعد از او** شروع می‌شود. SPEC بخش ۱۰: «نوبت ذخیره می‌شود تا در
 * درازمدت عادلانه باشد.»
 *
 * نوبت برای هر محصول جداست: مالک‌های هر محصول با هم تفاوت دارند و یک
 * نوبت سراسری بی‌معنی می‌شد.
 *
 * @see docs/SPEC.md بخش ۱۰ — docs/DECISIONS.md تصمیم ۷۱
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allocation_turns', function (Blueprint $table): void {
            // کلید اصلی خودِ محصول است: هر محصول دقیقاً یک نوبت دارد.
            $table->foreignId('product_id')->primary()->constrained()->cascadeOnDelete();

            // آخرین مالکی که واحد باقیمانده گرفت.
            $table->foreignId('last_owner_id')->nullable()->constrained('owners')->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('allocation_turns');
    }
};
