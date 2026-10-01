<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * یادداشت‌های آزاد کالا: فهرستی از «عنوان + توضیح» که خود ادمین می‌سازد.
 *
 * چرا جدا از `attributes`:
 *
 * ستون `attributes` مقدار **مشخصه‌های تعریف‌شده دسته** است و اعتبارسنجی
 * می‌شود؛ کلیدی که دسته تعریف نکرده ذخیره نمی‌شود، تا با عوض شدن دسته
 * مقدارهای بی‌صاحب جمع نشوند. یادداشت آزاد عمداً هیچ تعریفی ندارد، پس
 * ریختنش در همان ستون آن قاعده را خراب می‌کرد.
 *
 * چرا اصلاً وجود دارد: به‌جای ستون‌هایی مثل «کشور سازنده» و «گارانتی» که
 * برای بیشتر کالاها خالی می‌ماندند ولی در هر فرم یک ردیف می‌گرفتند،
 * ادمین هر چه لازم داشت را خودش با دکمه + اضافه می‌کند.
 *
 * شکل مقدار: `[{"title": "...", "body": "..."}, ...]`
 *
 * @see docs/DECISIONS.md تصمیم ۶۶
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['products', 'packages'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                // پیش‌فرض آرایه خالی و نه null، تا خواننده شرط اضافه نخواهد.
                $blueprint->jsonb('notes')->default('[]');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('notes');
            });
        }
    }
};
