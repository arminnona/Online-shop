<?php

declare(strict_types=1);

use App\Domain\Catalog\PackageCapacity;
use App\Domain\Inventory\FreeStock;
use App\Models\Owner;
use App\Models\Package;
use App\Models\Product;
use App\Models\StockLot;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;

beforeEach(function (): void {
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->owner = Owner::factory()->core()->create();
    $this->capacity = app(PackageCapacity::class);
});

/** یک محصول با موجودی مشخص. */
function stocked(int $onHand, int $reserved = 0, int $reservedForPackages = 0): Product
{
    $product = Product::factory()->create([
        'reserved_for_packages' => $reservedForPackages,
    ]);

    StockLot::factory()->of($product)->ownedBy(test()->owner)
        ->holding($onHand, $reserved)
        ->create();

    return $product;
}

it('matches the worked example in ACCOUNTING section 2', function (): void {
    // ۱۸ نوار آزاد، ۱۰ دستگاه آزاد، پکیج = ۵ نوار + ۱ دستگاه → min(3, 10) = 3
    $strips = stocked(18);
    $device = stocked(10);

    $package = Package::factory()->create();
    $package->items()->create(['product_id' => $strips->id, 'qty' => 5]);
    $package->items()->create(['product_id' => $device->id, 'qty' => 1]);

    expect($this->capacity->for($package))->toBe(3);
});

it('is limited by the scarcest component', function (): void {
    $plenty = stocked(1000);
    $scarce = stocked(7);

    $package = Package::factory()->create();
    $package->items()->create(['product_id' => $plenty->id, 'qty' => 1]);
    $package->items()->create(['product_id' => $scarce->id, 'qty' => 2]);

    expect($this->capacity->for($package))->toBe(3);
});

it('counts reserved stock as unavailable', function (): void {
    // ۱۰ موجود، ۴ رزرو شده → ۶ آزاد → پکیج ۲ عددی ۳ تا در می‌آید.
    $product = stocked(onHand: 10, reserved: 4);

    $package = Package::factory()->create();
    $package->items()->create(['product_id' => $product->id, 'qty' => 2]);

    expect($this->capacity->for($package))->toBe(3);
});

it('ignores the stock set aside for packages', function (): void {
    // reservedForPackages فقط فروش تکی را محدود می‌کند و روی ظرفیت پکیج
    // اثری ندارد — دقیقاً برای همین کنار گذاشته شده است.
    $product = stocked(onHand: 10, reservedForPackages: 8);

    $package = Package::factory()->create();
    $package->items()->create(['product_id' => $product->id, 'qty' => 1]);

    expect($this->capacity->for($package))->toBe(10);
});

it('subtracts the package reserve from single sales', function (): void {
    $product = stocked(onHand: 10, reservedForPackages: 8);

    $free = app(FreeStock::class);

    expect($free->forSingleSale([$product->id])[$product->id])->toBe(2);
    expect($free->forPackages([$product->id])[$product->id])->toBe(10);
});

it('never reports negative free stock for single sales', function (): void {
    // اگر کنارگذاشته‌شده از موجودی بیشتر شد، فروش تکی صفر است نه منفی.
    $product = stocked(onHand: 3, reservedForPackages: 10);

    expect(app(FreeStock::class)->forSingleSale([$product->id])[$product->id])->toBe(0);
});

it('adds up the stock a product has across owners', function (): void {
    $other = Owner::factory()->regular(10)->create();
    $product = Product::factory()->create();

    StockLot::factory()->of($product)->ownedBy($this->owner)->holding(6)->create();
    StockLot::factory()->of($product)->ownedBy($other)->holding(4)->create();

    $package = Package::factory()->create();
    $package->items()->create(['product_id' => $product->id, 'qty' => 5]);

    expect($this->capacity->for($package))->toBe(2);
});

it('reports zero when a component has no stock at all', function (): void {
    $withStock = stocked(50);
    $withoutStock = Product::factory()->create();

    $package = Package::factory()->create();
    $package->items()->create(['product_id' => $withStock->id, 'qty' => 1]);
    $package->items()->create(['product_id' => $withoutStock->id, 'qty' => 1]);

    expect($this->capacity->for($package))->toBe(0);
});

it('reports zero for a package with no components', function (): void {
    // پکیج نیمه‌ساخته نباید بی‌نهایت قابل فروش به نظر برسد.
    expect($this->capacity->for(Package::factory()->create()))->toBe(0);
});

it('answers for a product with no stock row rather than leaving it out', function (): void {
    $product = Product::factory()->create();

    // فراخوان نباید مجبور باشد نبودن کلید را جدا مدیریت کند.
    expect(app(FreeStock::class)->forPackages([$product->id]))
        ->toBe([$product->id => 0]);
});

it('computes several packages with one stock query', function (): void {
    $shared = stocked(20);
    $only = stocked(3);

    $first = Package::factory()->create();
    $first->items()->create(['product_id' => $shared->id, 'qty' => 2]);

    $second = Package::factory()->create();
    $second->items()->create(['product_id' => $shared->id, 'qty' => 1]);
    $second->items()->create(['product_id' => $only->id, 'qty' => 1]);

    $packages = new Collection([$first->fresh(), $second->fresh()]);

    // فقط پرسش‌های موجودی شمرده می‌شوند: ادعای این تست این است که برای
    // کل فهرست یک پرسش موجودی می‌رود، نه یکی به ازای هر پکیج.
    $stockQueries = 0;
    DB::listen(function (QueryExecuted $query) use (&$stockQueries): void {
        if (str_contains($query->sql, 'stock_lots')) {
            $stockQueries++;
        }
    });

    $capacities = $this->capacity->forMany($packages);

    expect($capacities[$first->id])->toBe(10);
    expect($capacities[$second->id])->toBe(3);
    expect($stockQueries)->toBe(1);
});
