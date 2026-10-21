<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Models\CustomerGroup;
use App\Models\Festival;
use App\Models\PriceRow;
use App\Support\Settings;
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
 * **قیمت چکی** (`PaymentType::Cheque`) از قیمت نقد ساخته می‌شود:
 *
 *   قیمت چکی = قیمت نقد × (۱ + درصدِ طرح چک در آن روز)
 *
 *   • «قیمت نقد» همان پله‌ی گروه یا قیمت پایه است، **بدون جشنواره**:
 *     جشنواره فقط روی خرید نقدی است.
 *   • روز پیش‌فرض، سقف مدت طرح است؛ سبد روز هر ردیف را خودش می‌دهد
 *     (رأس — `ChequeTerms`).
 *   • اگر کالا طرح چک نداشته باشد نتیجه `null` است («در دسترس نیست»).
 *     هرگز بی‌صدا به قیمت نقدی برنمی‌گردد.
 *
 * @see docs/SPEC.md بخش ۶ و ۷ — docs/CHEQUE_PLAN.md
 */
final class ResolvePrice
{
    public function __construct(private readonly Settings $settings) {}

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
     * @param  PaymentType  $paymentType  نوع قیمت؛ پیش‌فرض نقدی، تا همه فراخوان‌های قبلی همان رفتار را داشته باشند
     * @param  int|null  $chequeDays  روزِ قیمت چکی؛ null یعنی سقف مدت طرح
     * @param  float  $coverage  سهمی از سود چک که گرفته می‌شود (`ChequePlan::unitPrice`)
     * @param  float|null  $percentOverride  درصد افزودهٔ ثابت به‌جای طرح کالا (ثبت سفارش برای مشتری)؛ null یعنی طرح
     * @return ($paymentType is PaymentType::Cash ? ResolvedPrice : ResolvedPrice|null)
     */
    public function for(
        Model $item,
        ?int $groupId,
        int $qty = 1,
        PaymentType $paymentType = PaymentType::Cash,
        ?int $chequeDays = null,
        float $coverage = 1.0,
        ?float $percentOverride = null,
    ): ?ResolvedPrice {
        if ($paymentType === PaymentType::Cheque) {
            return $this->forCheque($item, $groupId, $qty, $chequeDays, $coverage, $percentOverride);
        }

        /** @var int $basePrice */
        $basePrice = $item->getAttribute('base_price_rial');

        $candidates = [PriceSource::Base->value => $basePrice];

        $tier = $this->tierPrice($item, $groupId, $qty, PaymentType::Cash);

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

    /** طرح چک این کالا؛ null یعنی با چک فروخته نمی‌شود. */
    public function chequePlan(Model $item): ?ChequePlan
    {
        return ChequePlan::for($item, $this->settings);
    }

    /**
     * قیمت نقدیِ پایه‌ی قیمت چکی: کمترینِ قیمت پایه و پله‌ی گروه، بدون
     * جشنواره.
     */
    public function chequeBase(Model $item, ?int $groupId, int $qty): ResolvedPrice
    {
        /** @var int $basePrice */
        $basePrice = $item->getAttribute('base_price_rial');

        $tier = $this->tierPrice($item, $groupId, $qty, PaymentType::Cash);

        if ($tier !== null && $tier['price'] < $basePrice) {
            return ResolvedPrice::make($tier['price'], $basePrice, $tier['source']);
        }

        return ResolvedPrice::make($basePrice, $basePrice, PriceSource::Base);
    }

    /**
     * قیمت چکی؛ `null` یعنی این کالا طرح چک ندارد.
     *
     * قیمت خط‌خورده‌ای ندارد (`basePriceRial` همان قیمت چکی است): مقایسه‌ی
     * قیمت چکی با قیمت پایه‌ی نقدی، «تخفیف» منفی نشان می‌داد.
     */
    private function forCheque(Model $item, ?int $groupId, int $qty, ?int $days, float $coverage, ?float $percentOverride = null): ?ResolvedPrice
    {
        $plan = $this->chequePlan($item);

        if ($plan === null) {
            return null;
        }

        $days = $days === null ? $plan->maxDays() : max(0, min($plan->maxDays(), $days));
        $cash = $this->chequeBase($item, $groupId, $qty);
        $percent = ($percentOverride === null ? $plan->percentAt($days) : max(0.0, $percentOverride))
            * max(0.0, min(1.0, $coverage));
        $unit = ChequePlan::unitPrice($cash->unitPriceRial, $percent);

        return ResolvedPrice::make(
            unitPriceRial: $unit,
            basePriceRial: $unit,
            source: $cash->source,
            paymentType: PaymentType::Cheque,
            maxChequeDays: $plan->maxDays(),
            chequeDays: $days,
            chequePercent: $percent,
            cashUnitRial: $cash->unitPriceRial,
            chequeStep: $plan->step,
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
     * @return ($paymentType is PaymentType::Cash ? array<int, ResolvedPrice> : array<int, ResolvedPrice|null>) شناسه کالا ← قیمت
     */
    public function forMany(
        EloquentCollection $items,
        ?int $groupId,
        int $qty = 1,
        PaymentType $paymentType = PaymentType::Cash,
    ): array {
        $items->loadMissing(['priceRows', 'festival']);

        $resolved = [];

        foreach ($items as $item) {
            /** @var int $id */
            $id = $item->getKey();
            $resolved[$id] = $this->for($item, $groupId, $qty, $paymentType);
        }

        return $resolved;
    }

    /**
     * پله قیمتی، از گروه مشتری یا گروه پیش‌فرض.
     *
     * فقط ردیف‌های همین نوع پرداخت دیده می‌شوند، پس «گروه ردیفی نداشت»
     * برای نقدی و چکی جدا سنجیده می‌شود: گروهی که فقط پله نقدی دارد،
     * برای قیمت چکی به پله‌های چکی گروه پیش‌فرض می‌رسد.
     *
     * @return array{price: int, source: PriceSource, days: int|null}|null
     */
    private function tierPrice(Model $item, ?int $groupId, int $qty, PaymentType $paymentType): ?array
    {
        $rows = $this->priceRows($item)
            ->filter(fn (PriceRow $row): bool => $row->payment_type === $paymentType);

        if ($rows->isEmpty()) {
            return null;
        }

        $defaultGroupId = $this->defaultGroupId();
        $groupId ??= $defaultGroupId;

        $ownRows = $rows->where('group_id', $groupId);

        if ($ownRows->isNotEmpty()) {
            $row = $this->bestTier($ownRows, $qty);

            return $row === null ? null : [
                'price' => $row->price_rial,
                'days' => $row->max_cheque_days,
                'source' => $groupId === $defaultGroupId
                    ? PriceSource::DefaultTier
                    : PriceSource::GroupTier,
            ];
        }

        // گروه مشتری ردیفی ندارد → ردیف‌های گروه پیش‌فرض.
        $row = $this->bestTier($rows->where('group_id', $defaultGroupId), $qty);

        return $row === null ? null : [
            'price' => $row->price_rial,
            'days' => $row->max_cheque_days,
            'source' => PriceSource::DefaultTier,
        ];
    }

    /**
     * بزرگ‌ترین «حداقل تعداد» که از تعداد خرید بیشتر نیست.
     *
     * @param  Collection<int, PriceRow>  $rows
     */
    private function bestTier(Collection $rows, int $qty): ?PriceRow
    {
        return $rows
            ->filter(fn (PriceRow $row): bool => $row->min_qty <= $qty)
            ->sortByDesc('min_qty')
            ->first();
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
