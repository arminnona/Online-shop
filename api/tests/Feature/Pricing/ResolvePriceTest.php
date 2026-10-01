<?php

declare(strict_types=1);

use App\Domain\Pricing\DiscountType;
use App\Domain\Pricing\PriceSource;
use App\Domain\Pricing\ResolvePrice;
use App\Models\CustomerGroup;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;

/**
 * قیمت‌گذاری: پله، گروه، جشنواره و «کمترین قیمت».
 *
 * @see docs/SPEC.md بخش ۶ و ۷
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $this->resolver = app(ResolvePrice::class);

    $this->defaultGroup = CustomerGroup::default();
    $this->wholesale = CustomerGroup::factory()->create(['name' => 'عمده']);

    $this->product = Product::factory()->create(['base_price_rial' => 1_000_000]);
});

/** پله‌ای برای یک گروه می‌سازد. */
function tier(Product $product, CustomerGroup $group, int $minQty, int $priceRial): void
{
    $product->priceRows()->create([
        'group_id' => $group->id,
        'min_qty' => $minQty,
        'price_rial' => $priceRial,
    ]);
}

it('falls back to the base price when nothing else is set', function (): void {
    $price = $this->resolver->for($this->product, $this->wholesale->id, 1);

    expect($price->unitPriceRial)->toBe(1_000_000);
    expect($price->source)->toBe(PriceSource::Base);
    expect($price->compareAtRial())->toBeNull();
});

it('picks the largest tier that does not exceed the quantity', function (): void {
    tier($this->product, $this->wholesale, 1, 950_000);
    tier($this->product, $this->wholesale, 10, 900_000);
    tier($this->product, $this->wholesale, 50, 850_000);

    expect($this->resolver->for($this->product, $this->wholesale->id, 1)->unitPriceRial)->toBe(950_000);
    expect($this->resolver->for($this->product, $this->wholesale->id, 9)->unitPriceRial)->toBe(950_000);
    expect($this->resolver->for($this->product, $this->wholesale->id, 10)->unitPriceRial)->toBe(900_000);
    expect($this->resolver->for($this->product, $this->wholesale->id, 49)->unitPriceRial)->toBe(900_000);
    expect($this->resolver->for($this->product, $this->wholesale->id, 500)->unitPriceRial)->toBe(850_000);
});

it('uses the default group rows when the customer group has none', function (): void {
    tier($this->product, $this->defaultGroup, 1, 980_000);

    $price = $this->resolver->for($this->product, $this->wholesale->id, 1);

    expect($price->unitPriceRial)->toBe(980_000);
    expect($price->source)->toBe(PriceSource::DefaultTier);
});

/**
 * شرط سقوط به گروه پیش‌فرض «گروه ردیفی نداشت» است، نه «پله‌ای برای این
 * تعداد پیدا نشد». این دو یکی نیستند و قاطی کردنشان، مشتری عمده را به
 * قیمت گروه عمومی می‌رساند.
 */
it('does not borrow default group rows when the group has rows of its own', function (): void {
    tier($this->product, $this->defaultGroup, 1, 500_000);
    tier($this->product, $this->wholesale, 100, 400_000);

    // گروه عمده پله دارد، ولی هیچ‌کدام برای تعداد ۵ نیست → قیمت پایه.
    $price = $this->resolver->for($this->product, $this->wholesale->id, 5);

    expect($price->unitPriceRial)->toBe(1_000_000);
    expect($price->source)->toBe(PriceSource::Base);
});

it('treats a guest as the default group', function (): void {
    tier($this->product, $this->defaultGroup, 1, 970_000);

    $price = $this->resolver->for($this->product, null, 1);

    expect($price->unitPriceRial)->toBe(970_000);
    expect($price->source)->toBe(PriceSource::DefaultTier);
});

it('never charges more than the base price, even if every tier is dearer', function (): void {
    tier($this->product, $this->wholesale, 1, 1_200_000);

    $price = $this->resolver->for($this->product, $this->wholesale->id, 1);

    expect($price->unitPriceRial)->toBe(1_000_000);
    expect($price->source)->toBe(PriceSource::Base);
});

it('computes a percent festival off the base price', function (): void {
    $this->product->festival()->create([
        'discount_type' => DiscountType::Percent,
        'percent_bp' => 1500, // ۱۵٪
    ]);

    $price = $this->resolver->for($this->product, $this->wholesale->id, 1);

    expect($price->unitPriceRial)->toBe(850_000);
    expect($price->source)->toBe(PriceSource::Festival);
    expect($price->compareAtRial())->toBe(1_000_000);
});

it('computes a fixed festival discount and never goes below zero', function (): void {
    $this->product->festival()->create([
        'discount_type' => DiscountType::Fixed,
        'amount_rial' => 1_500_000,
    ]);

    expect($this->resolver->for($this->product, null, 1)->unitPriceRial)->toBe(0);
});

/**
 * قیمت جشنواره از **قیمت پایه** حساب می‌شود، نه از قیمت گروه — وگرنه
 * تخفیف روی تخفیف می‌نشست. پس گروهی که پله ارزان‌تری دارد، همان پله را
 * می‌گیرد و جشنواره برایش گران‌تر است.
 */
it('takes the cheapest of tier and festival', function (): void {
    tier($this->product, $this->wholesale, 1, 700_000);

    $this->product->festival()->create([
        'discount_type' => DiscountType::Percent,
        'percent_bp' => 1000, // ۱۰٪ → ۹۰۰٬۰۰۰
    ]);

    $price = $this->resolver->for($this->product, $this->wholesale->id, 1);

    expect($price->unitPriceRial)->toBe(700_000);
    expect($price->source)->toBe(PriceSource::GroupTier);
    expect($price->compareAtRial())->toBe(1_000_000);
});

it('ignores a festival outside its window', function (): void {
    $this->product->festival()->create([
        'discount_type' => DiscountType::Percent,
        'percent_bp' => 5000,
        'starts_at' => CarbonImmutable::now()->addDay(),
        'ends_at' => CarbonImmutable::now()->addDays(3),
    ]);

    expect($this->resolver->for($this->product, null, 1)->source)->toBe(PriceSource::Base);
});

it('ignores a festival that was switched off', function (): void {
    $this->product->festival()->create([
        'discount_type' => DiscountType::Percent,
        'percent_bp' => 5000,
        'is_active' => false,
    ]);

    expect($this->resolver->for($this->product, null, 1)->source)->toBe(PriceSource::Base);
});

it('prices many items without a query per item', function (): void {
    $products = Product::factory()->count(5)->create(['base_price_rial' => 800_000]);

    foreach ($products as $product) {
        tier($product, $this->defaultGroup, 1, 750_000);
    }

    $fresh = Product::query()->whereIn('id', $products->modelKeys())->get();

    // دو پرسش برای بارگذاری رابطه‌ها و یکی برای گروه پیش‌فرض؛ تعداد
    // محصول‌ها اثری ندارد.
    DB::enableQueryLog();
    $prices = $this->resolver->forMany($fresh, null, 1);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($prices)->toHaveCount(5);
    expect(array_values($prices)[0]->unitPriceRial)->toBe(750_000);
    expect($queries)->toBeLessThanOrEqual(3);
});

it('reports a discount whenever the final price is under the base price', function (): void {
    tier($this->product, $this->defaultGroup, 1, 900_000);

    $price = $this->resolver->for($this->product, null, 1);

    // خط‌خوردگی به جشنواره گره نخورده: قیمت پله هم قیمت پایه را خط می‌زند.
    expect($price->hasDiscount())->toBeTrue();
    expect($price->compareAtRial())->toBe(1_000_000);
    expect($price->totalRial(3))->toBe(2_700_000);
});
