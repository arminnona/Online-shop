<?php

declare(strict_types=1);

use App\Domain\Pricing\DiscountType;
use App\Domain\Pricing\PaymentType;
use App\Domain\Pricing\PriceSource;
use App\Domain\Pricing\ResolvePrice;
use App\Models\CustomerGroup;
use App\Models\Package;
use App\Models\Product;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * قیمت چکی به‌عنوان نوع دوم قیمت (پلن وفاداری، فاز ۲).
 *
 * @see docs/LOYALTY_PLAN.md فاز ۲
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $this->resolver = app(ResolvePrice::class);

    $this->defaultGroup = CustomerGroup::default();
    $this->wholesale = CustomerGroup::factory()->create(['name' => 'عمده']);

    $this->product = Product::factory()->create(['base_price_rial' => 1_000_000]);
});

/** ردیف قیمتی از نوع دلخواه می‌سازد. */
function typedTier(Product $product, CustomerGroup $group, PaymentType $type, int $minQty, int $price, ?int $days = null): void
{
    $product->priceRows()->create([
        'group_id' => $group->id,
        'payment_type' => $type,
        'min_qty' => $minQty,
        'price_rial' => $price,
        'max_cheque_days' => $type === PaymentType::Cheque ? ($days ?? 30) : null,
    ]);
}

it('keeps cash resolution unchanged when cheque data exists', function (): void {
    typedTier($this->product, $this->wholesale, PaymentType::Cash, 10, 900_000);
    typedTier($this->product, $this->wholesale, PaymentType::Cheque, 1, 500_000, 45);
    $this->product->update(['base_cheque_price_rial' => 400_000, 'base_cheque_max_days' => 30]);

    $price = $this->resolver->for($this->product->refresh(), $this->wholesale->id, 10);

    expect($price->unitPriceRial)->toBe(900_000)
        ->and($price->source)->toBe(PriceSource::GroupTier)
        ->and($price->paymentType)->toBe(PaymentType::Cash)
        ->and($price->maxChequeDays)->toBeNull();

    // یک قیمت چکی ارزان‌تر هرگز به نقدی نشت نمی‌کند.
    expect($this->resolver->for($this->product, $this->wholesale->id, 1)->unitPriceRial)->toBe(1_000_000);
});

it('returns null (unavailable) when the item has no cheque price at all', function (): void {
    expect($this->resolver->for($this->product, $this->wholesale->id, 1, PaymentType::Cheque))->toBeNull();

    // پله نقدی هم جایگزین قیمت چکی نمی‌شود.
    typedTier($this->product, $this->wholesale, PaymentType::Cash, 1, 800_000);

    expect($this->resolver->for($this->product->refresh(), $this->wholesale->id, 1, PaymentType::Cheque))->toBeNull();
});

it('uses the base cheque price and its days', function (): void {
    $this->product->update(['base_cheque_price_rial' => 1_200_000, 'base_cheque_max_days' => 60]);

    $price = $this->resolver->for($this->product->refresh(), $this->wholesale->id, 1, PaymentType::Cheque);

    expect($price->unitPriceRial)->toBe(1_200_000)
        ->and($price->source)->toBe(PriceSource::Base)
        ->and($price->paymentType)->toBe(PaymentType::Cheque)
        ->and($price->maxChequeDays)->toBe(60);
});

it('picks the cheaper of base cheque and group cheque tier, with that price days', function (): void {
    $this->product->update(['base_cheque_price_rial' => 1_200_000, 'base_cheque_max_days' => 60]);
    typedTier($this->product, $this->wholesale, PaymentType::Cheque, 1, 1_100_000, 45);

    $price = $this->resolver->for($this->product->refresh(), $this->wholesale->id, 1, PaymentType::Cheque);

    expect($price->unitPriceRial)->toBe(1_100_000)
        ->and($price->source)->toBe(PriceSource::GroupTier)
        ->and($price->maxChequeDays)->toBe(45)
        ->and($price->compareAtRial())->toBe(1_200_000);
});

it('falls back to the default group cheque tier independently of cash rows', function (): void {
    // گروه عمده فقط پله نقدی دارد؛ برای چکی باید به گروه پیش‌فرض برسد.
    typedTier($this->product, $this->wholesale, PaymentType::Cash, 1, 950_000);
    typedTier($this->product, $this->defaultGroup, PaymentType::Cheque, 1, 1_050_000, 30);

    $price = $this->resolver->for($this->product->refresh(), $this->wholesale->id, 1, PaymentType::Cheque);

    expect($price->unitPriceRial)->toBe(1_050_000)
        ->and($price->source)->toBe(PriceSource::DefaultTier);

    // و گروهی که پله چکی خودش را دارد، به پیش‌فرض نمی‌افتد.
    typedTier($this->product, $this->wholesale, PaymentType::Cheque, 5, 990_000, 90);

    expect($this->resolver->for($this->product->refresh(), $this->wholesale->id, 1, PaymentType::Cheque))->toBeNull();
    expect($this->resolver->for($this->product, $this->wholesale->id, 5, PaymentType::Cheque)->unitPriceRial)->toBe(990_000);
});

it('does not apply or compare the festival for cheque prices', function (): void {
    $this->product->festival()->create([
        'discount_type' => DiscountType::Percent,
        'percent_bp' => 5000,
        'is_active' => true,
    ]);
    $this->product->update(['base_cheque_price_rial' => 1_300_000, 'base_cheque_max_days' => 30]);
    $this->product->refresh();

    // نقدی: جشنواره برنده است.
    expect($this->resolver->for($this->product, null, 1)->source)->toBe(PriceSource::Festival);

    // چکی: جشنواره نادیده گرفته می‌شود.
    $cheque = $this->resolver->for($this->product, null, 1, PaymentType::Cheque);

    expect($cheque->unitPriceRial)->toBe(1_300_000)
        ->and($cheque->source)->toBe(PriceSource::Base);
});

it('selects min-qty tiers per payment type independently', function (): void {
    typedTier($this->product, $this->wholesale, PaymentType::Cash, 10, 900_000);
    typedTier($this->product, $this->wholesale, PaymentType::Cheque, 5, 1_050_000, 30);
    typedTier($this->product, $this->wholesale, PaymentType::Cheque, 20, 1_000_000, 60);
    $this->product->refresh();

    expect($this->resolver->for($this->product, $this->wholesale->id, 9)->unitPriceRial)->toBe(1_000_000)
        ->and($this->resolver->for($this->product, $this->wholesale->id, 10)->unitPriceRial)->toBe(900_000);

    expect($this->resolver->for($this->product, $this->wholesale->id, 4, PaymentType::Cheque))->toBeNull();
    expect($this->resolver->for($this->product, $this->wholesale->id, 5, PaymentType::Cheque)->unitPriceRial)->toBe(1_050_000);
    expect($this->resolver->for($this->product, $this->wholesale->id, 25, PaymentType::Cheque)->maxChequeDays)->toBe(60);
});

it('resolves many items for cheque, with null for those without a cheque price', function (): void {
    $withCheque = Product::factory()->create(['base_price_rial' => 100, 'base_cheque_price_rial' => 120, 'base_cheque_max_days' => 30]);
    $package = Package::factory()->create(['base_price_rial' => 100]);

    $prices = $this->resolver->forMany(
        Product::query()->whereKey([$withCheque->id, $this->product->id])->get(),
        null,
        1,
        PaymentType::Cheque,
    );

    expect($prices[$withCheque->id]->unitPriceRial)->toBe(120)
        ->and($prices[$this->product->id])->toBeNull()
        ->and($this->resolver->for($package, null, 1, PaymentType::Cheque))->toBeNull();
});

it('lets a cash and a cheque row with the same min_qty coexist but not duplicate within a type', function (): void {
    typedTier($this->product, $this->wholesale, PaymentType::Cash, 1, 900_000);
    typedTier($this->product, $this->wholesale, PaymentType::Cheque, 1, 950_000);

    expect($this->product->priceRows()->count())->toBe(2);

    expect(fn () => DB::transaction(fn () => typedTier($this->product, $this->wholesale, PaymentType::Cheque, 1, 940_000)))
        ->toThrow(QueryException::class);
});

it('enforces the cheque-days check constraint in the database', function (): void {
    $insert = fn (string $type, ?int $days) => fn () => DB::transaction(fn () => DB::table('price_rows')->insert([
        'priceable_type' => $this->product->getMorphClass(),
        'priceable_id' => $this->product->id,
        'group_id' => $this->wholesale->id,
        'payment_type' => $type,
        'min_qty' => 1,
        'price_rial' => 10,
        'max_cheque_days' => $days,
        'created_at' => now(),
        'updated_at' => now(),
    ]));

    expect($insert('cheque', null))->toThrow(QueryException::class);
    expect($insert('cheque', 0))->toThrow(QueryException::class);
    expect($insert('cash', 30))->toThrow(QueryException::class);
    expect($insert('credit', null))->toThrow(QueryException::class);
});

it('requires base cheque price and days together in the database', function (): void {
    expect(fn () => DB::transaction(fn () => $this->product->update(['base_cheque_price_rial' => 100])))->toThrow(QueryException::class);
});
