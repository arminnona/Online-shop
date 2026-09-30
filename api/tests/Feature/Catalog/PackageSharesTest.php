<?php

declare(strict_types=1);

use App\Domain\Catalog\PackageShares;
use App\Models\Package;
use App\Models\Product;
use Database\Seeders\UnitSeeder;

beforeEach(function (): void {
    $this->seed(UnitSeeder::class);
    $this->shares = app(PackageShares::class);
});

/**
 * پکیجی با اجزای داده‌شده.
 *
 * @param  list<array{price: int, qty: int, share_bp?: int, exempt?: bool}>  $items
 */
function packageWith(array $items, bool $manual = false): Package
{
    $package = Package::factory()->when($manual, fn ($f) => $f->manualShares())->create();

    foreach ($items as $sort => $item) {
        $product = Product::factory()
            ->priced($item['price'])
            ->when($item['exempt'] ?? false, fn ($f) => $f->taxExempt())
            ->create();

        $package->items()->create([
            'product_id' => $product->id,
            'qty' => $item['qty'],
            'manual_share_bp' => $item['share_bp'] ?? null,
            'sort' => $sort,
        ]);
    }

    return $package->fresh();
}

it('weights each component by base price times quantity', function (): void {
    // وزن‌ها: 1,000,000×5 = 5,000,000 و 5,000,000×1 = 5,000,000 → نصف‌نصف
    $package = packageWith([
        ['price' => 1_000_000, 'qty' => 5],
        ['price' => 5_000_000, 'qty' => 1],
    ]);

    $split = $this->shares->split($package, lineGrossRial: 12_000_000, packageQty: 1, vatRateBp: 0);

    expect(array_column($split, 'gross_rial'))->toBe([6_000_000, 6_000_000]);
});

it('splits in proportion to unequal weights', function (): void {
    // وزن‌ها: 2,000,000 و 8,000,000 → یک‌پنجم و چهار‌پنجم
    $package = packageWith([
        ['price' => 2_000_000, 'qty' => 1],
        ['price' => 8_000_000, 'qty' => 1],
    ]);

    $split = $this->shares->split($package, lineGrossRial: 10_000_000, packageQty: 1, vatRateBp: 0);

    expect(array_column($split, 'gross_rial'))->toBe([2_000_000, 8_000_000]);
});

it('keeps the component shares adding up to the line total, to the rial', function (): void {
    // مبلغی که به هیچ نسبتی گرد نمی‌شود.
    $package = packageWith([
        ['price' => 333, 'qty' => 1],
        ['price' => 333, 'qty' => 1],
        ['price' => 333, 'qty' => 1],
    ]);

    $split = $this->shares->split($package, lineGrossRial: 1_000_000, packageQty: 1, vatRateBp: 0);

    expect(array_sum(array_column($split, 'gross_rial')))->toBe(1_000_000);
});

it('splits each component share across its own units, to the rial', function (): void {
    // ۳ پکیج × ۵ عدد = ۱۵ واحد از یک جزء
    $package = packageWith([
        ['price' => 1_000_000, 'qty' => 5],
    ]);

    $split = $this->shares->split($package, lineGrossRial: 1_000_000, packageQty: 3, vatRateBp: 0);

    expect($split[0]['qty'])->toBe(15);
    expect($split[0]['per_unit_rial'])->toHaveCount(15);
    expect(array_sum($split[0]['per_unit_rial']))->toBe(1_000_000);
});

it('uses the manual share when the package says so', function (): void {
    // سهم دستی ۳۰٪ و ۷۰٪، مستقل از قیمت پایه اجزا.
    $package = packageWith([
        ['price' => 9_000_000, 'qty' => 1, 'share_bp' => 3000],
        ['price' => 1_000_000, 'qty' => 1, 'share_bp' => 7000],
    ], manual: true);

    $split = $this->shares->split($package, lineGrossRial: 10_000_000, packageQty: 1, vatRateBp: 0);

    expect(array_column($split, 'gross_rial'))->toBe([3_000_000, 7_000_000]);
});

it('gives nothing to a component whose manual share was left unset', function (): void {
    // بی‌صدا به روش خودکار برنمی‌گردیم: آن کار تقسیم را برای بقیه اجزا
    // هم عوض می‌کرد.
    $package = packageWith([
        ['price' => 1_000_000, 'qty' => 1, 'share_bp' => 10000],
        ['price' => 1_000_000, 'qty' => 1],
    ], manual: true);

    $split = $this->shares->split($package, lineGrossRial: 10_000_000, packageQty: 1, vatRateBp: 0);

    expect(array_column($split, 'gross_rial'))->toBe([10_000_000, 0]);
});

it('computes vat per component, honouring each one exemption', function (): void {
    // نرخ ۱۰٪. جزء اول مشمول، جزء دوم معاف.
    $package = packageWith([
        ['price' => 1_000_000, 'qty' => 1],
        ['price' => 1_000_000, 'qty' => 1, 'exempt' => true],
    ]);

    $split = $this->shares->split($package, lineGrossRial: 2_200_000, packageQty: 1, vatRateBp: 1000);

    // مشمول: 1,100,000 شامل مالیات → 1,000,000 + 100,000
    expect($split[0]['net_rial'])->toBe(1_000_000);
    expect($split[0]['vat_rial'])->toBe(100_000);

    // معاف: مالیات صفر و net برابر gross
    expect($split[1]['is_tax_exempt'])->toBeTrue();
    expect($split[1]['net_rial'])->toBe(1_100_000);
    expect($split[1]['vat_rial'])->toBe(0);
});

it('applies the same rule to a single product, as one component', function (): void {
    $package = packageWith([
        ['price' => 1_000_000, 'qty' => 1],
    ]);

    $split = $this->shares->split($package, lineGrossRial: 3_300_000, packageQty: 3, vatRateBp: 1000);

    expect($split)->toHaveCount(1);
    expect($split[0]['gross_rial'])->toBe(3_300_000);
    expect($split[0]['per_unit_rial'])->toBe([1_100_000, 1_100_000, 1_100_000]);
});

it('returns nothing for a package with no components', function (): void {
    $package = Package::factory()->create();

    expect($this->shares->split($package, 1_000_000, 1, 1000))->toBe([]);
});

it('returns nothing when the quantity is zero', function (): void {
    $package = packageWith([['price' => 1_000_000, 'qty' => 1]]);

    expect($this->shares->split($package, 1_000_000, 0, 1000))->toBe([]);
});

it('splits every component share exactly, whatever the numbers', function (int $gross, int $qty): void {
    $package = packageWith([
        ['price' => 777, 'qty' => 3],
        ['price' => 1_333, 'qty' => 7],
        ['price' => 11, 'qty' => 1],
    ]);

    $split = $this->shares->split($package, $gross, $qty, 900);

    expect(array_sum(array_column($split, 'gross_rial')))->toBe($gross);

    foreach ($split as $component) {
        expect(array_sum($component['per_unit_rial']))->toBe($component['gross_rial']);
        expect($component['net_rial'] + $component['vat_rial'])->toBe($component['gross_rial']);
    }
})->with([
    [1_000_000, 1],
    [1, 1],
    [7, 3],
    [999_999_937, 13],
    [12_345_679, 2],
]);
