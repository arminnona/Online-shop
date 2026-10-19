<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Festival;
use App\Models\Media;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\PriceRow;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Unit;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * نسخهٔ کش پاسخ‌های عمومی فروشگاه.
 *
 * کلید هر پاسخ شامل «نسخه» است؛ بالا بردن نسخه همهٔ پاسخ‌های قبلی را
 * یک‌جا بی‌اعتبار می‌کند، بی‌آنکه کلیدها را یکی‌یکی پیدا و پاک کنیم.
 * نسخه‌های کهنه خودشان با TTL از Redis می‌روند.
 *
 * @see App\Http\Middleware\CacheShopResponse
 */
final class ShopCache
{
    private const VERSION_KEY = 'shop:cache:version';

    /** مدل‌هایی که ذخیره یا حذفشان پاسخ‌های عمومی را عوض می‌کند. */
    public const WATCHED = [
        Product::class,
        Package::class,
        PackageItem::class,
        Category::class,
        // رشته است نه ::class: این مدل ممکن است در نسخه‌ای از برنامه هنوز نباشد (listen() آن را رد می‌کند).
        'App\Models\Banner',
        Setting::class,
        PriceRow::class,
        Festival::class,
        Media::class,
        CustomerGroup::class,
        ProductUnit::class,
        Review::class,
        Unit::class,
    ];

    public static function store(): Repository
    {
        return Cache::store();
    }

    public static function version(): int
    {
        return (int) self::store()->get(self::VERSION_KEY, 1);
    }

    /** همهٔ پاسخ‌های کش‌شده را کهنه می‌کند. */
    public static function bump(): void
    {
        $store = self::store();

        // add: اگر کلید نبود می‌سازد؛ increment روی کلید نبوده در همهٔ درایورها یک‌جور رفتار نمی‌کند.
        $store->add(self::VERSION_KEY, 1, null);
        $store->increment(self::VERSION_KEY);
    }

    public static function key(string $path, string $query, string $viewer): string
    {
        return 'shop:resp:v'.self::version().':'.$viewer.':'.md5($path.'?'.$query);
    }

    /** رویدادهای مدل‌های کاتالوگ را به بالا بردن نسخه وصل می‌کند. */
    public static function listen(): void
    {
        foreach (self::WATCHED as $class) {
            // مدلی که هنوز در این نسخه از برنامه نیست (مثل Banner پیش از ساخته شدنش)
            // نباید راه‌اندازی برنامه را بشکند.
            if (! class_exists($class)) {
                continue;
            }

            $handler = static function (Model $model): void {
                self::bump();
            };
            $class::saved($handler);
            $class::deleted($handler);
        }
    }
}
