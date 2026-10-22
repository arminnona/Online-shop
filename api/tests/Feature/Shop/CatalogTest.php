<?php

declare(strict_types=1);

use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Catalog\ProductStatus;
use App\Models\AttributeDefinition;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Owner;
use App\Models\Package;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

/**
 * کاتالوگ عمومی فروشگاه.
 *
 * سه قاعده‌ای که این فایل می‌سنجد، همان سه‌ای هستند که در هر مسیر
 * کنترلر اعمال می‌شوند: وضعیت، گروه مجاز، و قیمت گروه بیننده.
 *
 * ورود کاربر با `Sanctum::actingAs` انجام می‌شود و نه `$this->actingAs`
 * (تصمیم ۹۰).
 *
 * @see docs/SPEC.md بخش ۴ و ۱۸
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->unit = Unit::query()->where('name', 'عدد')->firstOrFail();
    $this->category = Category::factory()->create(['name' => 'مصرفی', 'slug' => 'masrafi']);
    $this->owner = Owner::factory()->core(100)->create();

    /** ساختن محصولی که در فروشگاه دیده می‌شود، با موجودی. */
    $this->sellable = function (array $overrides = [], int $stock = 20): Product {
        $product = Product::factory()->create(array_merge([
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'status' => ProductStatus::Active,
            'base_price_rial' => 10_000_000,
        ], $overrides));

        if ($stock > 0) {
            StockLot::factory()->of($product)->ownedBy($this->owner)->holding($stock)->create();
        }

        return $product;
    };
});

/* ─── صفحه اصلی و برند ───────────────────────────────────────────── */

it('sends the brand name for the header', function (): void {
    $response = $this->getJson('/api/v1/shop/brand')->assertOk();

    expect($response->json('data.brand'))->toHaveKeys(['name', 'tagline', 'primary_color']);
});

it('shows the newest products on the home page', function (): void {
    ($this->sellable)(['name' => 'سرنگ ۵ سی‌سی']);
    ($this->sellable)(['name' => 'باند کشی']);

    $response = $this->getJson('/api/v1/shop/home')->assertOk();

    expect($response->json('data.newest'))->toHaveCount(2)
        // جدیدترین اول می‌آید.
        ->and($response->json('data.newest.0.name'))->toBe('باند کشی')
        ->and($response->json('data.categories.0.slug'))->toBe('masrafi');
});

it('keeps a draft and a hidden product out of the shop', function (): void {
    ($this->sellable)(['name' => 'فعال']);
    ($this->sellable)(['name' => 'پیش‌نویس', 'status' => ProductStatus::Draft]);
    ($this->sellable)(['name' => 'مخفی', 'status' => ProductStatus::Hidden]);

    $names = array_column($this->getJson('/api/v1/shop/home')->json('data.newest'), 'name');

    expect($names)->toBe(['فعال']);
});

/* ─── ناموجودی ───────────────────────────────────────────────────── */

it('hides an out-of-stock product whose behavior says hide', function (): void {
    ($this->sellable)([
        'name' => 'ناموجود پنهان',
        'out_of_stock_behavior' => OutOfStockBehavior::Hide,
    ], stock: 0);

    expect($this->getJson('/api/v1/shop/home')->json('data.newest'))->toBe([]);
});

it('keeps an out-of-stock product that should show a label', function (): void {
    ($this->sellable)([
        'name' => 'ناموجود با برچسب',
        'out_of_stock_behavior' => OutOfStockBehavior::ShowLabel,
    ], stock: 0);

    $rows = $this->getJson('/api/v1/shop/home')->json('data.newest');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['is_available'])->toBeFalse();
});

it('never leaks the exact stock count in a list', function (): void {
    ($this->sellable)([], stock: 7);

    $row = $this->getJson('/api/v1/shop/home')->json('data.newest.0');

    // رقیب لازم نیست بداند انبار چقدر است.
    expect($row)->not->toHaveKey('available_qty')
        ->and($row['is_available'])->toBeTrue();
});

/* ─── گروه مجاز ──────────────────────────────────────────────────── */

it('hides an item from a group that may not see it', function (): void {
    $groups = CustomerGroup::query()->orderBy('id')->take(2)->get();

    $restricted = ($this->sellable)(['name' => 'ویژه گروه ویژه']);
    $restricted->visibilityRules()->create(['group_id' => $groups[1]->id]);

    // مهمان نمی‌بیند.
    expect($this->getJson('/api/v1/shop/home')->json('data.newest'))->toBe([]);

    // مشتری گروه دیگر هم نمی‌بیند.
    $outsider = Customer::factory()->create(['group_id' => $groups[0]->id]);
    Sanctum::actingAs($outsider->user);

    expect($this->getJson('/api/v1/shop/home')->json('data.newest'))->toBe([]);

    // و مشتری گروه مجاز می‌بیند.
    $insider = Customer::factory()->create(['group_id' => $groups[1]->id]);
    Sanctum::actingAs($insider->user);

    expect($this->getJson('/api/v1/shop/home')->json('data.newest'))->toHaveCount(1);
});

it('answers 404, not 403, for an item the viewer may not see', function (): void {
    /*
     | «اجازه نداری» خودش افشای اطلاعات است: مشتری نباید بفهمد کالای
     | ویژه گروه دیگری وجود دارد.
     */
    $group = CustomerGroup::query()->orderByDesc('id')->value('id');

    $restricted = ($this->sellable)(['slug' => 'vizhe']);
    $restricted->visibilityRules()->create(['group_id' => $group]);

    $this->getJson('/api/v1/shop/products/vizhe')->assertNotFound();
});

it('does not reach a hidden product even by direct link', function (): void {
    ($this->sellable)(['slug' => 'makhfi', 'status' => ProductStatus::Hidden]);

    $this->getJson('/api/v1/shop/products/makhfi')->assertNotFound();
});

/* ─── صفحه محصول ─────────────────────────────────────────────────── */

it('sends what the product page needs', function (): void {
    $product = ($this->sellable)([
        'name' => 'پالس اکسیمتر',
        'slug' => 'pulse',
        'description' => 'توضیح کوتاه',
        'brand_id' => Brand::factory()->create(['name' => 'بیورر'])->id,
    ], stock: 5);

    $response = $this->getJson('/api/v1/shop/products/pulse')->assertOk();
    $payload = $response->json('data.product');

    expect($payload['name'])->toBe('پالس اکسیمتر')
        ->and($payload['brand']['name'])->toBe('بیورر')
        ->and($payload['category']['slug'])->toBe('masrafi')
        ->and($payload['unit_price_rial'])->toBe(10_000_000)
        // عدد دقیق **در صفحه محصول** می‌آید: مشتری باید بداند چند تا
        // می‌تواند بخرد.
        ->and($payload['available_qty'])->toBe(5)
        ->and($payload['sales_units'])->toHaveCount(1);

    unset($product);
});

it('shows the attributes the category defined, with their labels', function (): void {
    AttributeDefinition::query()->create([
        'category_id' => $this->category->id,
        'name' => 'ولتاژ',
        'key' => 'voltage',
        'type' => 'text',
        'unit_label' => 'ولت',
    ]);

    $product = ($this->sellable)(['slug' => 'dastgah']);
    $product->setAttributeValues(['voltage' => '۲۲۰']);
    $product->save();

    $rows = $this->getJson('/api/v1/shop/products/dastgah')->json('data.product.attributes.rows');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['name'])->toBe('ولتاژ')
        ->and($rows[0]['unit_label'])->toBe('ولت');
});

it('promises no credit to a guest, whose rate is unknown', function (): void {
    /*
     | نرخ اعتبار ستون خود مشتری است. وعده دادن اعتبار به مهمان، وعده
     | الکی است.
     */
    ($this->sellable)(['slug' => 'ba-etebar', 'credit_cap_per_unit_rial' => 9_999_999]);

    expect($this->getJson('/api/v1/shop/products/ba-etebar')->json('data.product.credit_per_unit_rial'))
        ->toBeNull();
});

it('reports no credit for a product that gives none', function (): void {
    ($this->sellable)(['slug' => 'bi-etebar', 'credit_cap_per_unit_rial' => null]);

    Sanctum::actingAs(Customer::factory()->create(['credit_rate_bp' => 500])->user);

    expect($this->getJson('/api/v1/shop/products/bi-etebar')->json('data.product.credit_per_unit_rial'))
        ->toBeNull();
});

it('promises the customer their own credit rate', function (): void {
    // ۵٪ از ۱۰٬۰۰۰٬۰۰۰ ریال = ۵۰۰٬۰۰۰ ریال، و سقف بالاتر است.
    ($this->sellable)(['slug' => 'etebar-dar', 'credit_cap_per_unit_rial' => 9_999_999]);

    Sanctum::actingAs(Customer::factory()->create(['credit_rate_bp' => 500])->user);

    expect($this->getJson('/api/v1/shop/products/etebar-dar')->json('data.product.credit_per_unit_rial'))
        ->toBe(500_000);
});

it('caps the credit it promises at the per-unit cap', function (): void {
    // سقف خیلی کم: اعتبار محاسبه‌شده باید به همان بریده شود.
    ($this->sellable)(['slug' => 'saghf-dar', 'credit_cap_per_unit_rial' => 1_000]);

    Sanctum::actingAs(Customer::factory()->create(['credit_rate_bp' => 500])->user);

    expect($this->getJson('/api/v1/shop/products/saghf-dar')->json('data.product.credit_per_unit_rial'))
        ->toBe(1_000);
});

/* ─── دسته و فیلتر ───────────────────────────────────────────────── */

it('lists a category together with its subcategories', function (): void {
    $child = Category::factory()->create([
        'parent_id' => $this->category->id,
        'name' => 'سرنگ',
        'slug' => 'syringe',
    ]);

    ($this->sellable)(['name' => 'در دسته پدر']);
    ($this->sellable)(['name' => 'در زیردسته', 'category_id' => $child->id]);

    $response = $this->getJson('/api/v1/shop/categories/masrafi')->assertOk();

    // مشتری که روی «مصرفی» می‌زند انتظار دارد «سرنگ» را هم ببیند.
    expect($response->json('data.items'))->toHaveCount(2)
        ->and($response->json('meta.total'))->toBe(2);
});

it('offers only the filterable attributes as filters', function (): void {
    AttributeDefinition::query()->create([
        'category_id' => $this->category->id,
        'name' => 'ولتاژ',
        'key' => 'voltage',
        'type' => 'select',
        'options' => ['۲۲۰', '۱۱۰'],
        'is_filterable' => true,
    ]);

    AttributeDefinition::query()->create([
        'category_id' => $this->category->id,
        'name' => 'یادداشت داخلی',
        'key' => 'internal',
        'type' => 'text',
        'is_filterable' => false,
    ]);

    $filters = $this->getJson('/api/v1/shop/categories/masrafi')->json('data.filters');

    expect($filters)->toHaveCount(1)
        ->and($filters[0]['key'])->toBe('voltage')
        ->and($filters[0]['options'])->toBe(['۲۲۰', '۱۱۰']);
});

it('filters the list by an attribute value', function (): void {
    AttributeDefinition::query()->create([
        'category_id' => $this->category->id,
        'name' => 'ولتاژ',
        'key' => 'voltage',
        'type' => 'select',
        'options' => ['۲۲۰', '۱۱۰'],
        'is_filterable' => true,
    ]);

    $matching = ($this->sellable)(['name' => 'دستگاه ۲۲۰']);
    $matching->setAttributeValues(['voltage' => '۲۲۰']);
    $matching->save();

    $other = ($this->sellable)(['name' => 'دستگاه ۱۱۰']);
    $other->setAttributeValues(['voltage' => '۱۱۰']);
    $other->save();

    $items = $this->getJson('/api/v1/shop/categories/masrafi?attr[voltage]=۲۲۰')
        ->json('data.items');

    expect($items)->toHaveCount(1)
        ->and($items[0]['name'])->toBe('دستگاه ۲۲۰');
});

it('ignores a filter on an attribute that is not filterable', function (): void {
    AttributeDefinition::query()->create([
        'category_id' => $this->category->id,
        'name' => 'یادداشت داخلی',
        'key' => 'internal',
        'type' => 'text',
        'is_filterable' => false,
    ]);

    ($this->sellable)();

    // پارامتر دلخواه نباید به پرسش راه پیدا کند.
    $items = $this->getJson('/api/v1/shop/categories/masrafi?attr[internal]=چیزی')
        ->json('data.items');

    expect($items)->toHaveCount(1);
});

it('answers 404 for a category that is switched off', function (): void {
    Category::factory()->create(['slug' => 'khamoosh', 'is_active' => false]);

    $this->getJson('/api/v1/shop/categories/khamoosh')->assertNotFound();
});

/* ─── پکیج ───────────────────────────────────────────────────────── */

it('sends the package components and how many are left', function (): void {
    $inside = ($this->sellable)(['name' => 'جزء الف'], stock: 9);

    $package = Package::factory()->create([
        'name' => 'پکیج آزمون',
        'slug' => 'bundle',
        'status' => ProductStatus::Active,
        'base_price_rial' => 30_000_000,
    ]);
    $package->items()->create(['product_id' => $inside->id, 'qty' => 2]);

    $payload = $this->getJson('/api/v1/shop/packages/bundle')->assertOk()->json('data.package');

    expect($payload['items'])->toHaveCount(1)
        ->and($payload['items'][0]['product_name'])->toBe('جزء الف')
        ->and($payload['items'][0]['qty'])->toBe(2)
        // ۹ عدد موجودی و هر پکیج ۲ عدد می‌خواهد ⇒ ۴ پکیج.
        ->and($payload['available_qty'])->toBe(4)
        ->and($payload['is_available'])->toBeTrue();
});

it('puts the images of the components in the package gallery too', function (): void {
    $inside = ($this->sellable)(['name' => 'جزء الف'], stock: 9);
    $inside->media()->create([
        'path' => 'products/alef.jpg',
        'alt' => null,
        'is_primary' => true,
        'sort' => 0,
    ]);

    $package = Package::factory()->create([
        'name' => 'پکیج آزمون',
        'slug' => 'bundle-gallery',
        'status' => ProductStatus::Active,
        'base_price_rial' => 30_000_000,
    ]);
    $package->items()->create(['product_id' => $inside->id, 'qty' => 1]);
    $package->media()->create([
        'path' => 'packages/box.jpg',
        'alt' => 'جعبه پکیج',
        'is_primary' => true,
        'sort' => 0,
    ]);

    $gallery = $this->getJson('/api/v1/shop/packages/bundle-gallery')
        ->assertOk()
        ->json('data.package.gallery');

    expect($gallery)->toHaveCount(2)
        // عکس خودِ پکیج اول می‌ماند و اصلی هم همان است.
        ->and($gallery[0]['alt'])->toBe('جعبه پکیج')
        ->and($gallery[0]['is_primary'])->toBeTrue()
        // عکس جزء می‌آید ولی هیچ‌وقت عکس اصلی پکیج نمی‌شود، و بدون
        // توضیح، نام محصول را به عنوان `alt` می‌گیرد.
        ->and($gallery[1]['is_primary'])->toBeFalse()
        ->and($gallery[1]['alt'])->toBe('جزء الف');
});

/* ─── جستجو ──────────────────────────────────────────────────────── */

it('finds a product however the search term is typed', function (): void {
    ($this->sellable)(['name' => 'کیف کمک‌های اولیه']);

    // «كيف» با «ی» و «ک» عربی نوشته شده است.
    $items = $this->getJson('/api/v1/shop/search?q=كيف')->json('data.items');

    expect($items)->toHaveCount(1);
});

it('searches packages too', function (): void {
    $inside = ($this->sellable)([], stock: 4);

    $package = Package::factory()->create([
        'name' => 'بسته ویزیت',
        'slug' => 'visit',
        'status' => ProductStatus::Active,
        'base_price_rial' => 20_000_000,
    ]);
    $package->items()->create(['product_id' => $inside->id, 'qty' => 1]);

    $items = $this->getJson('/api/v1/shop/search?q=ویزیت')->json('data.items');

    expect($items)->toHaveCount(1)
        ->and($items[0]['type'])->toBe('package');
});

it('returns nothing for an empty search', function (): void {
    ($this->sellable)();

    expect($this->getJson('/api/v1/shop/search?q=')->json('data.items'))->toBe([]);
});

/* ─── قیمت گروه ──────────────────────────────────────────────────── */

it('prices the card for the group of whoever is looking', function (): void {
    $group = CustomerGroup::query()->orderByDesc('id')->firstOrFail();

    $product = ($this->sellable)(['base_price_rial' => 10_000_000]);
    $product->priceRows()->create([
        'group_id' => $group->id,
        'min_qty' => 1,
        'price_rial' => 8_000_000,
    ]);

    // مهمان قیمت پایه را می‌بیند.
    expect($this->getJson('/api/v1/shop/home')->json('data.newest.0.unit_price_rial'))
        ->toBe(10_000_000);

    // مشتری آن گروه قیمت گروهی را می‌بیند، با قیمت پایه خط‌خورده.
    $customer = Customer::factory()->create(['group_id' => $group->id]);
    Sanctum::actingAs($customer->user);

    $card = $this->getJson('/api/v1/shop/home')->json('data.newest.0');

    expect($card['unit_price_rial'])->toBe(8_000_000)
        ->and($card['compare_at_rial'])->toBe(10_000_000);
});

it('lists products without a query per product', function (): void {
    for ($i = 0; $i < 8; $i++) {
        ($this->sellable)(['name' => "کالای {$i}"]);
    }

    $before = 0;
    DB::listen(function () use (&$before): void {
        $before++;
    });

    $this->getJson('/api/v1/shop/home')->assertOk();

    // عدد دقیق شکننده است؛ مهم این است که با تعداد کالا رشد نکند.
    expect($before)->toBeLessThan(20);
});

/* ─── مرتب‌سازی ──────────────────────────────────────────────────── */

it('sorts a category by the price the viewer actually sees', function (): void {
    ($this->sellable)(['name' => 'گران', 'base_price_rial' => 90_000_000]);
    ($this->sellable)(['name' => 'ارزان', 'base_price_rial' => 10_000_000]);
    ($this->sellable)(['name' => 'میانه', 'base_price_rial' => 50_000_000]);

    $up = $this->getJson('/api/v1/shop/categories/masrafi?sort=price_asc');
    $up->assertOk();
    expect(array_column($up->json('data.items'), 'unit_price_rial'))
        ->toBe([10_000_000, 50_000_000, 90_000_000]);

    $down = $this->getJson('/api/v1/shop/categories/masrafi?sort=price_desc');
    expect(array_column($down->json('data.items'), 'unit_price_rial'))
        ->toBe([90_000_000, 50_000_000, 10_000_000]);
});

it('sorts a category by name', function (): void {
    ($this->sellable)(['name' => 'ب']);
    ($this->sellable)(['name' => 'الف']);

    $response = $this->getJson('/api/v1/shop/categories/masrafi?sort=name');

    expect(array_column($response->json('data.items'), 'name'))->toBe(['الف', 'ب']);
});

it('falls back to newest for an unknown sort instead of failing', function (): void {
    ($this->sellable)();

    $response = $this->getJson('/api/v1/shop/categories/masrafi?sort=رقص');

    $response->assertOk();
    expect($response->json('data.sort'))->toBe('newest');
});

it('tells the shop which sorts it may offer', function (): void {
    ($this->sellable)();

    $response = $this->getJson('/api/v1/shop/categories/masrafi');

    expect($response->json('data.sorts'))
        ->toBe(['newest', 'name', 'price_asc', 'price_desc']);
});

it('counts only the items it really shows when sorting by price', function (): void {
    ($this->sellable)(['name' => 'هست']);
    ($this->sellable)([
        'name' => 'نیست',
        'out_of_stock_behavior' => OutOfStockBehavior::Hide,
    ], stock: 0);

    $response = $this->getJson('/api/v1/shop/categories/masrafi?sort=price_asc');

    // کالای مخفی‌شونده نه در فهرست می‌آید و نه در شمارش.
    expect($response->json('data.items'))->toHaveCount(1)
        ->and($response->json('meta.total'))->toBe(1);
});

it('keeps the price sort working across pages', function (): void {
    foreach ([30, 10, 20] as $price) {
        ($this->sellable)(['base_price_rial' => $price * 1_000_000]);
    }

    $first = $this->getJson('/api/v1/shop/categories/masrafi?sort=price_asc&per_page=6&page=1');
    $second = $this->getJson('/api/v1/shop/categories/masrafi?sort=price_asc&per_page=6&page=2');

    expect($first->json('meta.last_page'))->toBe(1)
        ->and($second->json('data.items'))->toBe([]);
});

it('suggests a few light products while typing', function (): void {
    foreach (range(1, 7) as $number) {
        ($this->sellable)(['name' => "ویلچر مدل {$number}", 'slug' => "wheelchair-{$number}"]);
    }

    $products = $this->getJson('/api/v1/shop/search/suggest?q=ویلچر')->json('data.products');

    expect($products)->toHaveCount(5)
        ->and(array_keys($products[0]))->toBe(['id', 'name', 'slug', 'thumb_url', 'cheque']);
});

it('suggests nothing for a single letter', function (): void {
    ($this->sellable)(['name' => 'ویلچر']);

    expect($this->getJson('/api/v1/shop/search/suggest?q=و')->json('data.products'))->toBe([]);
});

it('lists what is inside a package on its card', function (): void {
    $inside = ($this->sellable)(['name' => 'گاز استریل'], stock: 40);

    $package = Package::factory()->create([
        'name' => 'بسته پانسمان',
        'slug' => 'dressing',
        'status' => ProductStatus::Active,
        'base_price_rial' => 20_000_000,
    ]);
    $package->items()->create(['product_id' => $inside->id, 'qty' => 3]);

    $items = $this->getJson('/api/v1/shop/search?q=پانسمان')->json('data.items');

    expect($items[0]['contents'])->toBe([['name' => 'گاز استریل', 'qty' => 3]]);
});
