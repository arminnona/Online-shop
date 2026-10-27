<?php

declare(strict_types=1);

use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Catalog\PriceListPdf;
use App\Domain\Catalog\ProductStatus;
use App\Domain\Loyalty\ChequeEligibility;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Owner;
use App\Models\Package;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * «لیست کالا»: قیمت نقد، قیمت چکیِ ماهانه، موجودی و پیوند؛ و اینکه چه کسی
 * قیمت چکی را می‌بیند (`cheque.price_visibility`).
 *
 * قیمت چکی ۱٬۲۰۰٬۰۰۰ در ۶۰ روز (۲۰٪) و خطی از صفر ⟵ ماه اول ۱٬۱۰۰٬۰۰۰ و ماه دوم ۱٬۲۰۰٬۰۰۰.
 */
beforeEach(function (): void {
    $this->withCredentials();
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->owner = Owner::factory()->core(100)->create();
    // همه در یک دسته، تا ترتیب نام و برند درون دسته سنجیده شود.
    $this->category = Category::factory()->create(['name' => 'ب دستهٔ اصلی', 'sort' => 1]);

    $this->make = function (string $name, array $attributes = [], int $stock = 40): Product {
        $product = Product::factory()->create([
            'name' => $name,
            'unit_id' => Unit::query()->value('id'),
            'status' => ProductStatus::Active,
            'base_price_rial' => 1_000_000,
            'category_id' => $this->category->id,
            ...$attributes,
        ]);

        StockLot::factory()->of($product)->ownedBy($this->owner)->holding($stock)->create(['unit_cost_rial' => 500_000]);

        return $product;
    };

    $this->chequeable = ($this->make)('الف کالای چکی‌دار', ['base_cheque_price_rial' => 1_200_000, 'base_cheque_max_days' => 60]);
    $this->cashOnly = ($this->make)('ب کالای نقدی', ['cheque_mode' => 'off'], 7);

    $this->eligible = Customer::factory()->inGroup(CustomerGroup::factory()->allowingCheque()->create())->create();
    $this->plain = Customer::factory()->inGroup(CustomerGroup::factory()->create(['allow_cheque' => false]))->create();

    $this->rows = fn ($response) => collect($response->json('data.items'))->keyBy('name');
});

it('lists every product with cash price, stock and a month-by-month cheque ladder', function (): void {
    $response = $this->getJson('/api/v1/shop/price-list')->assertOk();
    $rows = ($this->rows)($response);

    expect($rows['الف کالای چکی‌دار']['cash_rial'])->toBe(1_000_000)
        ->and($rows['الف کالای چکی‌دار']['stock'])->toBe(40)
        ->and($rows['الف کالای چکی‌دار']['cheque_available'])->toBeTrue()
        ->and($rows['الف کالای چکی‌دار']['cheque']['months'])->toBe([
            ['days' => 30, 'price_rial' => 1_100_000],
            ['days' => 60, 'price_rial' => 1_200_000],
        ])
        ->and($rows['الف کالای چکی‌دار']['cheque']['max_days'])->toBe(60)
        ->and($rows['ب کالای نقدی']['cheque'])->toBeNull()
        ->and($rows['ب کالای نقدی']['cheque_available'])->toBeFalse()
        ->and($rows['ب کالای نقدی']['stock'])->toBe(7)
        ->and($response->json('data.max_months'))->toBe(2)
        ->and($response->json('meta.total'))->toBe(2);
});

it('links to the product page and orders by name', function (): void {
    $items = $this->getJson('/api/v1/shop/price-list')->json('data.items');

    expect(collect($items)->pluck('name')->all())->toBe(['الف کالای چکی‌دار', 'ب کالای نقدی'])
        ->and($items[0]['slug'])->toBe($this->chequeable->slug)
        ->and($items[0]['type'])->toBe('product');
});

it('filters to cheque products and searches by name', function (): void {
    $only = $this->getJson('/api/v1/shop/price-list?only_cheque=1')->json('data.items');

    expect(collect($only)->pluck('name')->all())->toBe(['الف کالای چکی‌دار']);

    $found = $this->getJson('/api/v1/shop/price-list?q='.urlencode('نقدی'))->json('data.items');

    expect(collect($found)->pluck('name')->all())->toBe(['ب کالای نقدی']);
});

it('filters by cash price with the same price facet as search', function (): void {
    ($this->make)('ج کالای گران', ['base_price_rial' => 9_000_000]);

    $all = $this->getJson('/api/v1/shop/price-list')->assertOk();
    expect($all->json('data.facets.price.min'))->toBe(1_000_000)
        ->and($all->json('data.facets.price.max'))->toBe(9_000_000);

    $cheap = $this->getJson('/api/v1/shop/price-list?max_price=2000000')->json('data.items');
    expect(collect($cheap)->pluck('name')->all())->toBe(['الف کالای چکی‌دار', 'ب کالای نقدی']);
});

it('prices a package and a product sharing an id each on its own', function (): void {
    $package = Package::factory()->create([
        'id' => $this->chequeable->id, 'name' => 'ت پکیج هم‌شناسه', 'status' => ProductStatus::Active, 'base_price_rial' => 4_000_000,
    ]);
    $package->items()->create(['product_id' => $this->cashOnly->id, 'qty' => 1]);

    $rows = ($this->rows)($this->getJson('/api/v1/shop/price-list')->assertOk());

    expect($rows['الف کالای چکی‌دار']['cash_rial'])->toBe(1_000_000)
        ->and($rows['ت پکیج هم‌شناسه']['cash_rial'])->toBe(4_000_000);
});

it('paginates', function (): void {
    $response = $this->getJson('/api/v1/shop/price-list?per_page=1&page=2')->assertOk();

    expect(collect($response->json('data.items'))->pluck('name')->all())->toBe(['ب کالای نقدی'])
        ->and($response->json('meta.last_page'))->toBe(2);
});

it('includes packages and drops hidden out-of-stock items', function (): void {
    ($this->make)('پ کالای مخفی', ['out_of_stock_behavior' => OutOfStockBehavior::Hide], 0);

    $inside = ($this->make)('جزء پکیج');
    $package = Package::factory()->create([
        'name' => 'ت پکیج آزمون', 'status' => ProductStatus::Active, 'base_price_rial' => 3_000_000,
    ]);
    $package->items()->create(['product_id' => $inside->id, 'qty' => 2]);

    $rows = ($this->rows)($this->getJson('/api/v1/shop/price-list')->assertOk());

    expect($rows->has('پ کالای مخفی'))->toBeFalse()
        ->and($rows['ت پکیج آزمون']['type'])->toBe('package')
        ->and($rows['ت پکیج آزمون']['cash_rial'])->toBe(3_000_000)
        // اجزای پکیج زیر نامش نوشته می‌شوند؛ کالای تکی محتوا ندارد.
        ->and($rows['ت پکیج آزمون']['contents'])->toBe([['name' => 'جزء پکیج', 'qty' => 2]])
        ->and($rows['جزء پکیج']['contents'])->toBeNull();
});

describe('who sees the cheque prices', function (): void {
    it('shows everyone, guests included, by default', function (): void {
        $response = $this->getJson('/api/v1/shop/price-list')->assertOk();

        expect($response->json('data.can_view_cheque_prices'))->toBeTrue()
            ->and($response->json('data.can_buy_cheque'))->toBeFalse()
            ->and($response->json('data.signed_in'))->toBeFalse();

        $product = $this->getJson("/api/v1/shop/products/{$this->chequeable->slug}")->assertOk();

        // مهمانی که قیمت چکی را می‌بیند می‌تواند چکی به سبد بیندازد؛ بعد از ورود سبد دوباره می‌سنجد.
        expect($product->json('data.product.cheque_price.unit_price_rial'))->toBe(1_200_000)
            ->and($product->json('data.product.cheque_can_buy'))->toBeTrue();
    });

    it('hides the ladder from guests when set to login', function (): void {
        app(Settings::class)->set('cheque.price_visibility', 'login');

        $rows = ($this->rows)($this->getJson('/api/v1/shop/price-list'));

        expect($rows['الف کالای چکی‌دار']['cheque'])->toBeNull()
            ->and($rows['الف کالای چکی‌دار']['cheque_available'])->toBeTrue();
    });

    it('lets any signed-in customer see the ladder when set to login, without letting them buy', function (): void {
        app(Settings::class)->set('cheque.price_visibility', 'login');

        $response = $this->actingAs($this->plain->user)->getJson('/api/v1/shop/price-list')->assertOk();

        expect(($this->rows)($response)['الف کالای چکی‌دار']['cheque']['months'])->toHaveCount(2)
            ->and($response->json('data.can_buy_cheque'))->toBeFalse();
    });

    it('hides the ladder from guests and plain customers when set to eligible', function (): void {
        app(Settings::class)->set('cheque.price_visibility', 'eligible');

        $guest = ($this->rows)($this->getJson('/api/v1/shop/price-list'));

        expect($guest['الف کالای چکی‌دار']['cheque'])->toBeNull()
            ->and($guest['الف کالای چکی‌دار']['cheque_available'])->toBeTrue();

        $this->getJson("/api/v1/shop/products/{$this->chequeable->slug}")
            ->assertJsonPath('data.product.cheque_price', null);
    });

    it('shows the ladder to an eligible customer when set to eligible', function (): void {
        app(Settings::class)->set('cheque.price_visibility', 'eligible');

        $response = $this->actingAs($this->eligible->user)->getJson('/api/v1/shop/price-list')->assertOk();

        expect(($this->rows)($response)['الف کالای چکی‌دار']['cheque']['months'])->toHaveCount(2)
            ->and($response->json('data.can_buy_cheque'))->toBeTrue();
    });

    it('never lets a non-eligible customer buy on cheque, whatever the visibility', function (): void {
        // قیمت دیده می‌شود، ولی سبد و ثبت سفارش همان قاعدهٔ همیشگی را دارند.
        $this->actingAs($this->plain->user)->getJson('/api/v1/shop/checkout')->assertOk();

        expect(app(ChequeEligibility::class)->canSeeChequePrices($this->plain))->toBeFalse();
    });
});

describe('the PDF', function (): void {
    it('renders the rows grouped by category then brand, like the page, with the shop header', function (): void {
        app(Settings::class)->set('brand.name', 'فروشگاه آزمون');
        $brand = Brand::factory()->create(['name' => 'امرن']);
        ($this->make)('ج فشارسنج', ['brand_id' => $brand->id, 'sku' => 'BP-1']);

        $html = app(PriceListPdf::class)->html(null, '', false, true);

        expect($html)->toContain('لیست قیمت')
            ->and($html)->toContain('فروشگاه آزمون')
            ->and($html)->toContain('اعتباری')
            ->and($html)->toContain('امرن')
            ->and($html)->not->toContain('BP-1')
            ->and($html)->toContain('ب دستهٔ اصلی')
            ->and($html)->toContain('الف کالای چکی‌دار')
            ->and(mb_strpos($html, 'ج فشارسنج'))->toBeLessThan(mb_strpos($html, 'الف کالای چکی‌دار'))
            ->and($html)->not->toContain('ماهه');
    });

    it('serves a real PDF', function (): void {
        $response = $this->get('/api/v1/shop/price-list/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');

        expect(substr($response->getContent(), 0, 5))->toBe('%PDF-');
    });

    it('shows only whether a product sells on cheque, never cheque prices', function (): void {
        app(Settings::class)->set('cheque.price_visibility', 'eligible');

        $html = app(PriceListPdf::class)->html(null, '', false, false);

        expect($html)->toContain('✓')
            ->and($html)->toContain('✗')
            ->and($html)->not->toContain('سقف مدت');
    });

    it('can be limited to cheque products', function (): void {
        $html = app(PriceListPdf::class)->html(null, '', true, true);

        expect($html)->toContain('الف کالای چکی‌دار')
            ->and($html)->not->toContain('ب کالای نقدی')
            ->and($html)->toContain('فقط کالاهای خرید اعتباری');
    });
});

it('groups the rows by brand, in brand order, with each brand count and logo slot', function (): void {
    $samsung = Brand::factory()->create(['name' => 'سامسونگ', 'sort' => 1]);
    $apple = Brand::factory()->create(['name' => 'اپل', 'sort' => 2]);

    ($this->make)('ج گوشی سامسونگ', ['brand_id' => $samsung->id]);
    ($this->make)('الف تبلت سامسونگ', ['brand_id' => $samsung->id]);
    ($this->make)('د هدفون اپل', ['brand_id' => $apple->id]);

    $items = collect($this->getJson('/api/v1/shop/price-list')->assertOk()->json('data.items'));

    expect($items->pluck('name')->all())->toBe([
        'الف تبلت سامسونگ', 'ج گوشی سامسونگ', 'د هدفون اپل',
        // بی‌برندها بعد از برندها
        'الف کالای چکی‌دار', 'ب کالای نقدی',
    ])
        ->and($items[0]['brand']['name'])->toBe('سامسونگ')
        ->and($items[0]['brand']['count'])->toBe(2)
        ->and($items[2]['brand']['count'])->toBe(1)
        ->and($items[3]['brand'])->toBeNull()
        ->and($items[0])->toHaveKey('image');
});

it('groups the rows by category first, in category order, and lists the brands for the strip', function (): void {
    $first = Category::factory()->create(['name' => 'الف فشارسنج', 'sort' => 0]);
    $omron = Brand::factory()->create(['name' => 'امرون']);
    ($this->make)('ی فشارسنج بازویی', ['category_id' => $first->id, 'brand_id' => $omron->id]);

    $data = $this->getJson('/api/v1/shop/price-list')->assertOk()->json('data');

    expect(collect($data['items'])->pluck('name')->all())->toBe(['ی فشارسنج بازویی', 'الف کالای چکی‌دار', 'ب کالای نقدی'])
        ->and($data['items'][0]['category'])->toBe(['id' => $first->id, 'name' => 'الف فشارسنج'])
        ->and($data['items'][1]['category']['name'])->toBe('ب دستهٔ اصلی')
        ->and($data['brands'])->toHaveCount(1)
        ->and($data['brands'][0]['name'])->toBe('امرون')
        ->and($data['brands'][0]['count'])->toBe(1);
});

it('shows the list note under the product, set from the admin product form', function (): void {
    $product = ($this->make)('ه کالای توضیح‌دار', ['price_list_note' => 'بستهٔ ۵۰ عددی']);

    $item = collect($this->getJson('/api/v1/shop/price-list')->json('data.items'))->firstWhere('id', $product->id);

    expect($item['note'])->toBe('بستهٔ ۵۰ عددی')
        ->and(($this->rows)($this->getJson('/api/v1/shop/price-list'))['ب کالای نقدی']['note'])->toBeNull()
        ->and(app(PriceListPdf::class)->html(null, '', false, true))->toContain('بستهٔ ۵۰ عددی');
});
