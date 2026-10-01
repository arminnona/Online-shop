<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Festival;
use App\Models\PriceChange;
use App\Models\PriceRow;
use App\Models\PurchaseLimit;
use App\Models\VisibilityRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * چیزی که قیمت و سقف و جشنواره دارد: محصول یا پکیج.
 *
 * قیمت پکیج مستقل از اجزای آن است و دقیقاً همین ساختار را دارد — پس
 * رابطه‌ها یک جا نوشته می‌شوند. بدون این، پنج رابطه در دو مدل تکرار
 * می‌شد و اولین جایی که یکی از آن‌ها عوض می‌شد، دو مدل از هم فاصله
 * می‌گرفتند.
 *
 * دارنده این صفت باید ستون `base_price_rial` داشته باشد؛ قیمت پایه
 * ردیف جدول قیمت نیست و همیشه وجود دارد.
 *
 * @see docs/SPEC.md بخش ۶ و ۷ و ۸
 *
 * @phpstan-require-extends Model
 */
trait HasPricing
{
    /**
     * پله‌های قیمتی، از بزرگ‌ترین حداقل تعداد به کوچک‌ترین.
     *
     * ترتیب نزولی است چون انتخاب پله همیشه «اولین ردیفی که حداقل
     * تعدادش از تعداد خرید بیشتر نیست» است.
     *
     * @return MorphMany<PriceRow, $this>
     */
    public function priceRows(): MorphMany
    {
        return $this->morphMany(PriceRow::class, 'priceable')
            ->orderByDesc('min_qty');
    }

    /**
     * جشنواره این کالا — حداکثر یکی.
     *
     * @return MorphOne<Festival, $this>
     */
    public function festival(): MorphOne
    {
        return $this->morphOne(Festival::class, 'priceable');
    }

    /**
     * @return MorphMany<PurchaseLimit, $this>
     */
    public function purchaseLimits(): MorphMany
    {
        return $this->morphMany(PurchaseLimit::class, 'priceable');
    }

    /**
     * تاریخچه قیمت، تازه‌ترین اول.
     *
     * @return MorphMany<PriceChange, $this>
     */
    public function priceChanges(): MorphMany
    {
        return $this->morphMany(PriceChange::class, 'priceable')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * گروه‌هایی که این کالا را می‌بینند. فهرست خالی یعنی همه گروه‌ها.
     *
     * @return MorphMany<VisibilityRule, $this>
     */
    public function visibilityRules(): MorphMany
    {
        return $this->morphMany(VisibilityRule::class, 'priceable');
    }

    /**
     * این گروه اجازه دیدن دارد.
     *
     * نبودن هیچ قاعده‌ای یعنی «همه گروه‌ها»، نه «هیچ گروه» — وگرنه هر
     * کالای تازه تا تنظیم دستی قاعده، از فروشگاه ناپدید می‌شد.
     */
    public function isVisibleToGroup(?int $groupId): bool
    {
        $allowed = $this->visibilityRules()->pluck('group_id');

        if ($allowed->isEmpty()) {
            return true;
        }

        return $groupId !== null && $allowed->contains($groupId);
    }
}
