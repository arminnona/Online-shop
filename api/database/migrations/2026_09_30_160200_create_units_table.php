<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * واحدهای فروش: عدد، جعبه، کارتن و…
 *
 * واحدها مشترک بین محصول‌ها هستند. ضریب تبدیل هر واحد به واحد پایه
 * **برای هر محصول جدا** است (جدول `product_units`)، چون «جعبه» برای یک
 * محصول ۱۰ عدد و برای دیگری ۲۴ عدد است.
 *
 * @see docs/SPEC.md بخش ۴
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 64)->unique();

            // نماد کوتاه برای جدول و فاکتور، مثل «ع» یا «bx»
            $table->string('symbol', 16)->nullable();

            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
