<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * فیلتر و مرتب‌سازی و صفحه‌بندی نتیجهٔ جستجو.
 */
beforeEach(function (): void {
    $this->withCredentials();
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $owner = Owner::factory()->core(100)->create();
    $this->category = Category::factory()->create(['name' => 'مصرفی', 'slug' => 'consumables']);

    $this->make = function (string $name, int $price, int $stock = 10, array $extra = []) use ($owner): Product {
        $product = Product::factory()->create([
            'name' => $name,
            'unit_id' => Unit::query()->value('id'),
            'status' => ProductStatus::Active,
            'base_price_rial' => $price,
            'cheque_mode' => 'off',
            ...$extra,
        ]);

        if ($stock > 0) {
            StockLot::factory()->of($product)->ownedBy($owner)->holding($stock)->create(['unit_cost_rial' => 1_000]);
        }

        return $product;
    };

    ($this->make)('ماسک ارزان', 1_000_000);
    ($this->make)('ماسک گران', 9_000_000);
    ($this->make)('ماسک ناموجود', 3_000_000, 0);
    ($this->make)('ماسک چکی', 5_000_000, 10, ['cheque_mode' => 'default']);
    ($this->make)('ماسک دسته‌دار', 2_000_000, 10, ['category_id' => $this->category->id]);

    $this->names = fn (array $query) => collect($this->getJson('/api/v1/shop/search?'.http_build_query(['q' => 'ماسک', ...$query]))
        ->assertOk()->json('data.items'))->pluck('name')->all();
});

it('returns everything matching when no filter is set', function (): void {
    expect(($this->names)([]))->toHaveCount(5);
});

it('keeps only what is in stock', function (): void {
    expect(($this->names)(['in_stock' => 1]))->not->toContain('ماسک ناموجود')->toHaveCount(4);
});

it('keeps only cheque products', function (): void {
    expect(($this->names)(['cheque' => 1]))->toBe(['ماسک چکی']);
});

it('filters by price range', function (): void {
    expect(($this->names)(['min_price' => 2_000_000, 'max_price' => 5_000_000]))
        ->toContain('ماسک ناموجود', 'ماسک چکی', 'ماسک دسته‌دار')
        ->not->toContain('ماسک ارزان', 'ماسک گران');
});

it('filters by category and its subcategories', function (): void {
    expect(($this->names)(['category' => 'consumables']))->toBe(['ماسک دسته‌دار']);
    expect(($this->names)(['category' => 'no-such-category']))->toBe([]);
});

it('sorts by price', function (): void {
    $asc = ($this->names)(['sort' => 'price_asc']);
    $desc = ($this->names)(['sort' => 'price_desc']);

    expect($asc[0])->toBe('ماسک ارزان')
        ->and($desc[0])->toBe('ماسک گران');
});

it('paginates and reports the total', function (): void {
    $response = $this->getJson('/api/v1/shop/search?'.http_build_query(['q' => 'ماسک', 'per_page' => 6, 'page' => 1]))->assertOk();

    expect($response->json('meta.total'))->toBe(5)
        ->and($response->json('meta.last_page'))->toBe(1)
        ->and($response->json('data.items'))->toHaveCount(5);
});

it('sends a price histogram that ignores the price filter itself', function (): void {
    $facets = $this->getJson('/api/v1/shop/search?'.http_build_query(['q' => 'ماسک', 'min_price' => 5_000_000]))
        ->assertOk()->json('data.facets');

    // هیستوگرام روی همهٔ قیمت‌هاست، نه فقط آن‌هایی که در بازهٔ انتخابی‌اند.
    expect($facets['price']['min'])->toBe(1_000_000)
        ->and($facets['price']['max'])->toBe(9_000_000)
        ->and(array_sum($facets['price']['buckets']))->toBe(5);
});

it('counts categories without applying the category filter to them', function (): void {
    $facets = $this->getJson('/api/v1/shop/search?'.http_build_query(['q' => 'ماسک', 'category' => 'consumables']))
        ->assertOk()->json('data.facets');

    // کارخانه به بقیهٔ کالاها دستهٔ دیگری می‌دهد؛ آن‌ها هم با وجود فیلتر دسته شمرده می‌شوند.
    expect($facets['categories'])->toContain(['slug' => 'consumables', 'name' => 'مصرفی', 'count' => 1])
        ->and(count($facets['categories']))->toBeGreaterThan(1);
});

it('counts the toggles with the other filters applied', function (): void {
    $facets = $this->getJson('/api/v1/shop/search?'.http_build_query(['q' => 'ماسک', 'max_price' => 4_000_000]))
        ->assertOk()->json('data.facets');

    // زیر ۴ میلیون: ارزان، ناموجود و دسته‌دار؛ از این سه، دو تا موجودند و هیچ‌کدام چکی نیست.
    expect($facets['counts']['in_stock'])->toBe(2)
        ->and($facets['counts']['cheque'])->toBe(0);
});

it('filters by brand and lists brands with counts', function (): void {
    ($this->make)('ماسک برنددار', 4_000_000, 10, ['brand_id' => Brand::factory()->create(['name' => 'سپید'])->id]);

    expect(($this->names)(['brands' => 'سپید']))->toBe(['ماسک برنددار']);

    $brands = $this->getJson('/api/v1/shop/search?'.http_build_query(['q' => 'ماسک', 'brands' => 'سپید']))
        ->assertOk()->json('data.facets.brands');

    expect($brands)->toContain(['name' => 'سپید', 'count' => 1]);
});
