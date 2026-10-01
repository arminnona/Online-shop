<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Package;
use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * نام کوتاه به‌جای نام کامل کلاس در ستون‌های چندریختی.
 *
 * بدون نقشه‌ی چندریختی، لاراول `App\Models\Product` را در ستون `_type`
 * می‌نویسد. یعنی دیتابیس به ساختار پوشه‌های کد گره می‌خورد: جابجایی یا
 * تغییر نام یک کلاس، ردیف‌های موجود را بی‌معنا می‌کند و نیاز به همین
 * مهاجرت دارد.
 *
 * حالا که با جدول‌های قیمت، جشنواره و سقف، تعداد ستون‌های چندریختی از
 * دو به پنج رسید، همین‌جا به نام کوتاه سوئیچ می‌کنیم — دیرتر، ردیف‌های
 * بیشتری باید بازنویسی می‌شدند.
 *
 * نقشه در `AppServiceProvider::configureMorphMap` ثبت شده.
 *
 * لاگ فعالیت هم ستون چندریختی دارد و باید بازنویسی شود، وگرنه ردیف‌های
 * قدیمی یک محصول با نام کامل کلاس می‌ماندند و ردیف‌های تازه با نام
 * کوتاه — و تاریخچه یک کالا به دو تکه می‌شکست.
 *
 * @see docs/DECISIONS.md تصمیم ۵۷
 */
return new class extends Migration
{
    /**
     * ستون‌هایی که مقدارشان نام کلاس است.
     *
     * جدول‌های تازه‌ی این فاز (price_rows، festivals، purchase_limits،
     * price_changes) خالی ساخته شده‌اند و از اول نام کوتاه می‌گیرند، پس
     * اینجا نیازی به آن‌ها نیست.
     *
     * @var array<string, string>
     */
    private const COLUMNS = [
        'media' => 'mediable_type',
        'visibility_rules' => 'priceable_type',
        'activity_log' => 'subject_type',
    ];

    /**
     * @var array<string, class-string>
     */
    private const ALIASES = [
        'product' => Product::class,
        'package' => Package::class,
        'category' => Category::class,
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            foreach (self::ALIASES as $alias => $class) {
                DB::table($table)->where($column, $class)->update([$column => $alias]);
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            foreach (self::ALIASES as $alias => $class) {
                DB::table($table)->where($column, $alias)->update([$column => $class]);
            }
        }
    }
};
