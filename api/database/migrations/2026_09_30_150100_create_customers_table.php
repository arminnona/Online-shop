<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * پروفایل خرید یک کاربر: گروه، درصد اعتبار و اطلاعات فاکتور.
 *
 * از `users` جدا است چون کارمند و شریک این فیلدها را ندارند.
 *
 * @see docs/SPEC.md بخش ۲ — docs/ACCOUNTING.md بخش ۶
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();

            // هر کاربر حداکثر یک پروفایل مشتری دارد.
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();

            // گروه حذف نمی‌شود تا مشتری بی‌گروه نماند.
            $table->foreignId('group_id')->constrained('customer_groups')->restrictOnDelete();

            /*
             | درصد اعتبار به واحد صدم درصد (basis point): ۲٪ یعنی ۲۰۰.
             | مبنای محاسبه، مبلغ خرید بدون مالیات است و سود شرکای اصلی
             | همان ردیف سقف آن است.
             |
             | @see docs/DECISIONS.md تصمیم ۲۴ و ۳۱
             */
            $table->unsignedInteger('credit_rate_bp')->default(0);

            // اطلاعات فاکتور؛ تا اولین فاکتور رسمی خالی می‌مانند.
            $table->string('invoice_name')->nullable();
            $table->string('national_id', 20)->nullable();
            $table->string('economic_code', 20)->nullable();

            $table->timestamps();

            // گزارش فروش به تفکیک گروه مشتری با همین ایندکس کار می‌کند.
            $table->index('group_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
