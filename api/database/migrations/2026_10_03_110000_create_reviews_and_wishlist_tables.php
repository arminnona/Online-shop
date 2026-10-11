<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نظرات مشتری روی محصول (با تأیید ادمین) و علاقه‌مندی‌ها (لایک).
 *
 * هر دو **ساده** نگه داشته شده‌اند: نظرات تاریخچه ندارند (یک ردیف در
 * ازای هر مشتری-محصول، با ویرایش جایگزین می‌شود و دوباره در انتظار
 * تأیید می‌رود)، و علاقه‌مندی فقط یک رابطه چندبه‌چند است، نه دفتر
 * فقط-درج مثل جدول‌های مالی.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();

            $table->unsignedTinyInteger('rating');
            $table->text('body')->nullable();
            $table->string('status', 20)->default('pending');

            $table->timestamps();

            // یک نظر برای هر مشتری روی هر محصول؛ ویرایش جای ثبت تازه را
            // می‌گیرد، نه اینکه نظر دومی کنار اولی بنشیند.
            $table->unique(['product_id', 'customer_id']);
            $table->index(['product_id', 'status']);
        });

        DB::statement(
            'ALTER TABLE reviews ADD CONSTRAINT reviews_rating_range CHECK (rating BETWEEN 1 AND 5)',
        );

        Schema::create('wishlist_items', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();

            $table->timestamp('created_at')->useCurrent();

            $table->unique(['customer_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wishlist_items');
        Schema::dropIfExists('reviews');
    }
};
