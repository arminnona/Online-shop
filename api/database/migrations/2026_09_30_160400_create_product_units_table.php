<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * واحدهای فروش اضافی هر محصول، با ضریب تبدیل به واحد پایه.
 *
 * مثال: محصول «نوار تست» واحد پایه «عدد» دارد و یک ردیف اینجا می‌گوید
 * «جعبه = ۵۰ عدد». موجودی همیشه به واحد پایه شمرده می‌شود.
 *
 * @see docs/SPEC.md بخش ۴
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();

            // چند واحد پایه در یک واحد این ردیف جا می‌گیرد
            $table->unsignedInteger('factor');

            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            // یک واحد برای یک محصول فقط یک ضریب دارد.
            $table->unique(['product_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_units');
    }
};
