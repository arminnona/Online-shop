<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * آدرس‌های مشتری. سفارش هنگام ثبت، یک تصویر (snapshot) از آدرس را در
 * خودش نگه می‌دارد، پس تغییر بعدی آدرس فاکتورهای قبلی را عوض نمی‌کند.
 *
 * @see docs/SPEC.md بخش ۲ — docs/ARCHITECTURE.md بخش ۴
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();

            $table->string('province');
            $table->string('city');
            $table->text('address');
            $table->string('postal_code', 10)->nullable();

            // تلفن این آدرس؛ ممکن است با موبایل حساب یکی نباشد.
            $table->string('phone', 15)->nullable();

            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index('customer_id');
        });

        // هر مشتری حداکثر یک آدرس پیش‌فرض دارد.
        DB::statement(
            'CREATE UNIQUE INDEX addresses_single_default_per_customer
             ON addresses (customer_id) WHERE is_default = true'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('addresses');
    }
};
