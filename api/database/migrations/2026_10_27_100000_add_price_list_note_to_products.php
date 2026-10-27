<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «توضیحات لیست»: یک خط کوتاه که فقط زیر نام کالا در «لیست کالا» (صفحه و PDF)
 * می‌آید، جدا از توضیح صفحهٔ کالا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('price_list_note', 300)->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('price_list_note');
        });
    }
};
