<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Identity\Roles;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * برند: مدیریت در ادمین، اتصال به کالا، جستجو، فیلتر و صفحهٔ برند.
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->category = Category::factory()->create(['name' => 'فشارسنج']);
    $this->owner = Owner::factory()->core(100)->create();

    $this->sellable = function (array $overrides = []): Product {
        $product = Product::factory()->create(array_merge([
            'category_id' => $this->category->id,
            'unit_id' => Unit::query()->value('id'),
            'status' => ProductStatus::Active,
            'base_price_rial' => 10_000_000,
        ], $overrides));

        StockLot::factory()->of($product)->ownedBy($this->owner)->holding(10)->create();

        return $product;
    };
});

describe('admin', function (): void {
    beforeEach(function (): void {
        $admin = User::factory()->staff()->create();
        $admin->assignRole(Roles::SUPER_ADMIN);
        $this->actingAs($admin);
    });

    it('creates a brand with a slug from the english name and rejects a duplicate name', function (): void {
        $response = $this->postJson('/api/v1/admin/brands', [
            'name' => 'امرن',
            'name_en' => 'Omron',
            'country' => 'ژاپن',
        ])->assertCreated();

        expect($response->json('data.brand.slug'))->toBe('omron')
            ->and($response->json('data.brand.products_count'))->toBe(0);

        $this->postJson('/api/v1/admin/brands', ['name' => 'امرن'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'برندی با همین نام هست.');
    });

    it('lists brands with their product counts and logo', function (): void {
        Storage::fake('media');
        $brand = Brand::factory()->create(['name' => 'بیورر']);
        ($this->sellable)(['brand_id' => $brand->id]);

        $this->post("/api/v1/admin/media/brand/{$brand->id}", [
            'images' => [UploadedFile::fake()->image('logo.png', 200, 200)],
        ], ['Accept' => 'application/json'])->assertCreated();

        $row = collect($this->getJson('/api/v1/admin/brands')->assertOk()->json('data.brands'))
            ->firstWhere('id', $brand->id);

        expect($row['products_count'])->toBe(1)
            ->and($row['logo'])->not->toBeNull();
    });

    it('sets the brand of a product and keeps the product when the brand is deleted', function (): void {
        $brand = Brand::factory()->create();
        $product = ($this->sellable)();

        $this->putJson("/api/v1/admin/products/{$product->id}", [
            'name' => $product->name,
            'status' => 'active',
            'brand_id' => $brand->id,
        ])->assertOk()
            ->assertJsonPath('data.product.brand.name', $brand->name);

        $this->deleteJson("/api/v1/admin/brands/{$brand->id}")->assertOk();

        expect($product->fresh()->brand_id)->toBeNull();
    });
});

describe('shop', function (): void {
    beforeEach(function (): void {
        $this->omron = Brand::factory()->create(['name' => 'امرن', 'name_en' => 'Omron', 'slug' => 'omron', 'country' => 'ژاپن']);
        $this->beurer = Brand::factory()->create(['name' => 'بیورر', 'name_en' => 'Beurer', 'slug' => 'beurer']);

        $this->a = ($this->sellable)(['name' => 'فشارسنج بازویی M3', 'brand_id' => $this->omron->id]);
        $this->b = ($this->sellable)(['name' => 'فشارسنج مچی', 'brand_id' => $this->omron->id, 'base_price_rial' => 5_000_000]);
        $this->c = ($this->sellable)(['name' => 'فشارسنج بیورر', 'brand_id' => $this->beurer->id]);
    });

    it('finds products by the english brand name', function (): void {
        $names = collect($this->getJson('/api/v1/shop/search?q=omron')->assertOk()->json('data.items'))->pluck('name');

        expect($names->sort()->values()->all())->toBe(['فشارسنج بازویی M3', 'فشارسنج مچی']);
    });

    it('filters search results by brand name and counts each brand', function (): void {
        $response = $this->getJson('/api/v1/shop/search?q=فشارسنج&brands=بیورر')->assertOk();

        expect($response->json('data.items'))->toHaveCount(1)
            ->and(collect($response->json('data.facets.brands'))->pluck('count', 'name')->all())
            ->toBe(['امرن' => 2, 'بیورر' => 1]);
    });

    it('filters a category page by brand with the same facets as search', function (): void {
        $slug = $this->category->slug;

        $all = $this->getJson("/api/v1/shop/categories/{$slug}")->assertOk();
        expect(collect($all->json('data.facets.brands'))->pluck('count', 'name')->all())->toBe(['امرن' => 2, 'بیورر' => 1])
            ->and($all->json('data.sorts'))->toContain('price_asc');

        $one = $this->getJson("/api/v1/shop/categories/{$slug}?brands=بیورر&sort=price_asc")->assertOk();
        expect($one->json('meta.total'))->toBe(1)
            ->and($one->json('data.items.0.name'))->toBe('فشارسنج بیورر');
    });

    it('shows the brand on the product page', function (): void {
        $brand = $this->getJson("/api/v1/shop/products/{$this->a->slug}")->assertOk()->json('data.product.brand');

        expect($brand['name'])->toBe('امرن')
            ->and($brand['slug'])->toBe('omron')
            ->and($brand['country'])->toBe('ژاپن');
    });

    it('lists active brands with products, and a brand page with its products', function (): void {
        Brand::factory()->create(['name' => 'برند بی‌کالا']);
        Brand::factory()->inactive()->create(['name' => 'برند خاموش']);

        $names = collect($this->getJson('/api/v1/shop/brands')->assertOk()->json('data.brands'))->pluck('name')->all();
        expect($names)->toBe(['امرن', 'بیورر']);

        $page = $this->getJson('/api/v1/shop/brands/omron?sort=price_asc')->assertOk();

        expect($page->json('data.brand.name'))->toBe('امرن')
            ->and(collect($page->json('data.items'))->pluck('name')->all())->toBe(['فشارسنج مچی', 'فشارسنج بازویی M3'])
            ->and($page->json('meta.total'))->toBe(2);

        $this->getJson('/api/v1/shop/brands/missing')->assertNotFound();
    });
});
