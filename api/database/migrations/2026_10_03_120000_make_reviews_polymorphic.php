<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نظرات روی پکیج هم باز می‌شود، نه فقط محصول — همان الگوی چندریختی
 * `mediable` که تصویر دارد (خواسته کاربر، ۱۴۰۵/۰۷/۱۲).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropUnique(['product_id', 'customer_id']);
            $table->dropIndex(['product_id', 'status']);
            $table->dropForeign(['product_id']);
        });

        Schema::table('reviews', function (Blueprint $table): void {
            $table->renameColumn('product_id', 'reviewable_id');
        });

        // ستون اول nullable ساخته می‌شود تا روی جدولی که ردیف دارد نشکند؛
        // بعد پر می‌شود و آن‌گاه NOT NULL می‌شود.
        Schema::table('reviews', function (Blueprint $table): void {
            // نام کوتاه («product» / «package») از همان نقشه چندریختی
            // سراسری می‌آید (`AppServiceProvider::configureMorphMap`).
            $table->string('reviewable_type')->nullable()->after('id');
        });

        // ردیف‌های قبلی (اگر باشند) همه روی محصول بودند.
        DB::table('reviews')->whereNull('reviewable_type')->update(['reviewable_type' => 'product']);

        Schema::table('reviews', function (Blueprint $table): void {
            $table->string('reviewable_type')->nullable(false)->change();

            $table->unique(['reviewable_type', 'reviewable_id', 'customer_id']);
            $table->index(['reviewable_type', 'reviewable_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropUnique(['reviewable_type', 'reviewable_id', 'customer_id']);
            $table->dropIndex(['reviewable_type', 'reviewable_id', 'status']);
            $table->dropColumn('reviewable_type');
        });

        Schema::table('reviews', function (Blueprint $table): void {
            $table->renameColumn('reviewable_id', 'product_id');
        });

        Schema::table('reviews', function (Blueprint $table): void {
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->unique(['product_id', 'customer_id']);
            $table->index(['product_id', 'status']);
        });
    }
};
