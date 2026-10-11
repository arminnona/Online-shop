<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ادامه `use_morph_aliases`: جدول‌های قیمت، جشنواره، سقف خرید و تاریخچه
 * قیمت (و نظرات) هم نام کوتاه بگیرند. اگر ردیفی با نام کامل کلاس مانده
 * باشد (مثلاً ساخته‌شده پیش از ثبت نقشه)، رابطه‌اش خالی برمی‌گشت.
 */
return new class extends Migration
{
    /** @var array<string, string> جدول => ستون */
    private const COLUMNS = [
        'price_rows' => 'priceable_type',
        'festivals' => 'priceable_type',
        'purchase_limits' => 'priceable_type',
        'price_changes' => 'priceable_type',
        'reviews' => 'reviewable_type',
    ];

    /** @var array<string, string> */
    private const ALIASES = [
        'product' => 'App\Models\Product',
        'package' => 'App\Models\Package',
        'category' => 'App\Models\Category',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            foreach (self::ALIASES as $alias => $class) {
                DB::table($table)->where($column, $class)->update([$column => $alias]);
            }
        }
    }

    public function down(): void
    {
        // بازگشت لازم نیست: نام کوتاه همان چیزی است که کد می‌خواند.
    }
};
