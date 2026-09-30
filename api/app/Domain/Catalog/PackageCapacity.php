<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Inventory\FreeStock;
use App\Models\Package;
use App\Models\PackageItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * ظرفیت پکیج: چند پکیج از موجودی فعلی اجزا در می‌آید.
 *
 * ```
 * capacity(pkg) = min over components c: floor( free(c.product) / c.qty )
 * ```
 *
 * ظرفیت ذخیره نمی‌شود و هر بار حساب می‌شود؛ عدد ذخیره‌شده با هر فروش و
 * هر رسید کهنه می‌شد.
 *
 * `reservedForPackages` اینجا کم نمی‌شود: آن عدد فقط فروش تکی را محدود
 * می‌کند و برای همین کنار گذاشته شده است.
 *
 * @see docs/ACCOUNTING.md بخش ۲
 */
final readonly class PackageCapacity
{
    public function __construct(private FreeStock $freeStock) {}

    /**
     * ظرفیت یک پکیج.
     */
    public function for(Package $package): int
    {
        return $this->forMany(new Collection([$package]))[$package->id] ?? 0;
    }

    /**
     * ظرفیت چند پکیج، با یک پرسش موجودی.
     *
     * فهرست پکیج‌ها در فروشگاه و پنل با هم نشان داده می‌شود، پس گرفتن
     * موجودی برای هر پکیج جدا یعنی N پرسش.
     *
     * @param  Collection<int, Package>  $packages
     * @return array<int, int> شناسه پکیج ← ظرفیت
     */
    public function forMany(Collection $packages): array
    {
        $packages->loadMissing('items');

        $productIds = $packages
            ->flatMap(fn (Package $package): array => $package->items->pluck('product_id')->all())
            ->unique()
            ->values()
            ->all();

        $free = $this->freeStock->forPackages(array_map('intval', $productIds));

        $capacity = [];

        foreach ($packages as $package) {
            $capacity[$package->id] = $this->fromFreeStock($package->items, $free);
        }

        return $capacity;
    }

    /**
     * ظرفیت، از موجودی آزادی که از قبل گرفته شده است.
     *
     * جدا نگه داشته شده تا قاعده بدون دیتابیس هم قابل تست باشد.
     *
     * @param  Collection<int, PackageItem>  $items
     * @param  array<int, int>  $free  شناسه محصول ← موجودی آزاد
     */
    public function fromFreeStock(Collection $items, array $free): int
    {
        // پکیج بدون جزء ظرفیت ندارد. صفر می‌دهیم، نه بی‌نهایت: پکیج
        // نیمه‌ساخته نباید بی‌نهایت قابل فروش به نظر برسد.
        if ($items->isEmpty()) {
            return 0;
        }

        $capacity = null;

        foreach ($items as $item) {
            if ($item->qty <= 0) {
                continue;
            }

            $available = intdiv($free[$item->product_id] ?? 0, $item->qty);

            $capacity = $capacity === null ? $available : min($capacity, $available);
        }

        return $capacity ?? 0;
    }
}
