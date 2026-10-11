<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نام کاربر اختیاری می‌شود (ثبت‌نام با پیامک دیگر «مشتری 0912***2154» نمی‌سازد)
 * و یادداشت داخلی مشتری اضافه می‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users ALTER COLUMN name DROP NOT NULL');

        Schema::table('customers', function ($table): void {
            $table->text('note')->nullable();
        });

        // نام‌های خودکار قدیمی (ماسک موبایل) پاک می‌شوند.
        $pattern = '^مشتری [0-9]{4}\*{3}[0-9]{4}$';
        DB::statement('UPDATE users SET name = NULL WHERE name ~ ?', [$pattern]);
        DB::statement('UPDATE orders SET ship_to_name = NULL WHERE ship_to_name ~ ?', [$pattern]);
    }

    public function down(): void
    {
        Schema::table('customers', function ($table): void {
            $table->dropColumn('note');
        });
    }
};
