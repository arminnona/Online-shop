<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Models\CustomerGroup;
use App\Models\Festival;
use App\Models\PriceRow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * قیمت یک کالا برای یک گروه مشتری و یک تعداد.
 *
 * ترتیب دقیقاً همان SPEC بخش ۶ است:
 *
 *   ۱. **پله گروه مشتری:** ردیفی با بزرگ‌ترین «حداقل تعداد» که از تعداد
 *      خرید بیشتر نباشد.
 *   ۲. اگر گروه **هیچ ردیفی** نداشت، پله‌های گروه پیش‌فرض.
 *   ۳. جشنواره فعال، به عنوان یک گزینه دیگر.
 *   ۴. **قیمت نهایی = کمترین** گزینه.
 *
 * دو نکته‌ای که تفسیر غلطشان آسان است:
 *
 *   • شرط سقوط به گروه پیش‌فرض، «گروه ردیفی نداشت» است، نه «پله‌ای برای
 *     این تعداد پیدا نشد». گروهی که پله ۱۰۰ تایی دارد و مشتری ۵ تا
 *     می‌خرد، به قیمت پایه می‌رسد — نه به پله گروه عمومی.
 *   • قیمت پایه همیشه یک گزینه است. وگرنه کالایی که فقط پله‌های گران‌تر
 *     دارد، گران‌تر از قیمت پایه فروخته می‌شد.
 *
 * @see docs/SPEC.md بخش ۶ و ۷
 */
final class ResolvePrice
{
    /**
     * گروه پیش‌فرض، یک بار در هر نمونه.
     *
     * این سرویس در حلقه سبد و فهرست محصول صدا زده می‌شود و بدون کش،
     * همین یک پرسش به تعداد ردیف‌ها تکرار می‌شد.
     */
    private ?int $defaultGroupId = null;

    /**
     * @param  Model  $item  محصول یا پکیج (دارنده صفت HasPricing)
     * @param  int|null  $groupId  گروه مشتری؛ null یعنی مهمان → گروه پیش‌فرض
     * @param  int  $qty  تعداد خرید، برای انتخاب پله
     */
    public function for(Model $item, ?int $groupId, int $qty = 1): ResolvedPrice
    {
        /** @var int $basePrice */
        $basePrice = $item->getAttribute('base_price_rial');

        $candidates = [PriceSource::Base->value => $basePrice];

        $tier = $this->tierPrice($item, $groupId, $qty);

        if ($tier !== null) {
            $candidates[$tier['source']->value] = $tier['price'];
        }

        $festivalPrice = $this->festivalPrice($item, $basePrice);

        if ($festivalPrice !== null) {
            $candidates[PriceSource::Festival->value] = $festivalPrice;
        }

        /*
         | کمترین قیمت برنده است. اگر دو گزینه مساوی شوند، گزینه‌ای که
         | زودتر در فهرست آمده می‌ماند (asort پایدار است در PHP 8) — پس
         | قیمت پایه بر جشنواره‌ای که تخفیفش صفر است ترجیح داده می‌شود و
         | کالا بی‌دلیل برچسب جشنواره نمی‌گیرد.
         */
        asort($candidates);

        /** @var string $winningSource */
        $winningSource = array_key_first($candidates);

        return ResolvedPrice::make(
            unitPriceRial: $candidates[$winningSource],
            basePriceRial: $basePrice,
            source: PriceSource::from($winningSource),
        );
    }

    /**
     * قیمت چند کالا با هم، برای فهرست فروشگاه.
     *
     * بدون این، صفحه‌ای با ۲۴ محصول ۴۸ پرسش می‌زد. رابطه‌ها یک بار
     * بارگذاری می‌شوند و بعد همان منطق تک‌کالا روی هر کدام اجرا می‌شود:
     * منطق قیمت یک جا می‌ماند و دو نسخه نمی‌شود.
     *
     * @template TModel of Model
     *
     * @param  EloquentCollection<int, TModel>  $items
     * @return array<int, ResolvedPrice> شناسه کالا ← قیمت
     */
    public function forMany(EloquentCollection $items, ?int $groupId, int $qty = 1): array
    {
        $items->loadMissing(['priceRows', 'festival']);

        $resolved = [];

        foreach ($items as $item) {
            /** @var int $id */
            $id = $item->getKey();
            $resolved[$id] = $this->for($item, $groupId, $qty);
        }

        return $resolved;
    }

    /**
     * پله قیمتی، از گروه مشتری یا گروه پیش‌فرض.
     *
     * @return array{price: int, source: PriceSource}|null
     */
    private function tierPrice(Model $item, ?int $groupId, int $qty): ?array
    {
        $rows = $this->priceRows($item);

        if ($rows->isEmpty()) {
            return null;
        }

        $defaultGroupId = $this->defaultGroupId();
        $groupId ??= $defaultGroupId;

        $ownRows = $rows->where('group_id', $groupId);

        if ($ownRows->isNotEmpty()) {
            $price = $this->bestTier($ownRows, $qty);

            return $price === null ? null : [
                'price' => $price,
                'source' => $groupId === $defaultGroupId
                    ? PriceSource::DefaultTier
                    : PriceSource::GroupTier,
            ];
        }

        // گروه مشتری ردیفی ندارد → ردیف‌های گروه پیش‌فرض.
        $price = $this->bestTier($rows->where('group_id', $defaultGroupId), $qty);

        return $price === null ? null : [
            'price' => $price,
            'source' => PriceSource::DefaultTier,
        ];
    }

    /**
     * بزرگ‌ترین «حداقل تعداد» که از تعداد خرید بیشتر نیست.
     *
     * @param  Collection<int, PriceRow>  $rows
     */
    private function bestTier(Collection $rows, int $qty): ?int
    {
        $match = $rows
            ->filter(fn (PriceRow $row): bool => $row->min_qty <= $qty)
            ->sortByDesc('min_qty')
            ->first();

        return $match?->price_rial;
    }

    /**
     * @return Collection<int, PriceRow>
     */
    private function priceRows(Model $item): Collection
    {
        /** @var Collection<int, PriceRow> $rows */
        $rows = $item->relationLoaded('priceRows')
            ? $item->getRelation('priceRows')
            : $item->priceRows()->get(); // @phpstan-ignore method.notFound

        return $rows;
    }

    private function festivalPrice(Model $item, int $basePrice): ?int
    {
        $festival = $item->relationLoaded('festival')
            ? $item->getRelation('festival')
            : $item->festival()->first(); // @phpstan-ignore method.notFound

        if (! $festival instanceof Festival || ! $festival->isRunningAt(CarbonImmutable::now())) {
            return null;
        }

        return $festival->priceFrom($basePrice);
    }

    private function defaultGroupId(): int
    {
        return $this->defaultGroupId ??= CustomerGroup::default()->id;
    }
}
