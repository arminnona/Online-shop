<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\AttributeDefinition;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $this->admin = User::factory()->staff()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);
    $this->actingAs($this->admin);

    $this->category = Category::factory()->create(['name' => 'نوار تست']);
    $this->unit = Unit::query()->where('name', 'عدد')->firstOrFail();
});

function productPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'نوار تست قند خون',
        'category_id' => test()->category->id,
        'unit_id' => test()->unit->id,
        'status' => 'active',
        'base_price_rial' => 12_500_000,
    ], $overrides);
}

it('creates a product, deriving the slug and the sku', function (): void {
    $response = $this->postJson('/api/v1/admin/products', productPayload())
        ->assertCreated();

    expect($response->json('data.product.slug'))->toBe('نوار-تست-قند-خون');
    // کد کالا اجباری است ولی ادمین لازم نیست خودش بسازد.
    expect($response->json('data.product.sku'))->toStartWith('P-');
    expect($response->json('data.product.base_price_rial'))->toBe(12_500_000);
});

it('accepts a price written with Persian digits and thousand separators', function (): void {
    // ادمین مبلغ را از صفحه‌کلید فارسی و با جداکننده می‌نویسد.
    $response = $this->postJson('/api/v1/admin/products', productPayload([
        'base_price_rial' => '۱۲٬۵۰۰٬۰۰۰',
    ]))->assertCreated();

    expect($response->json('data.product.base_price_rial'))->toBe(12_500_000);
});

it('requires the fields an active product cannot go without', function (): void {
    $response = $this->postJson('/api/v1/admin/products', [
        'name' => 'محصول ناقص',
        'status' => 'active',
    ]);

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
    expect($response->json('errors'))
        ->toHaveKeys(['category_id', 'unit_id', 'base_price_rial']);
});

it('saves an incomplete draft, which is what a stepped form needs', function (): void {
    // فرم مرحله‌ای باید بتواند کار نیمه‌تمام را ذخیره کند.
    $this->postJson('/api/v1/admin/products', [
        'name' => 'محصول نیمه‌تمام',
        'status' => 'draft',
    ])->assertCreated()
        ->assertJsonPath('data.product.status', 'draft');
});

it('saves the credit cap per unit, and clears it when sent empty', function (): void {
    $response = $this->postJson('/api/v1/admin/products', productPayload([
        'credit_cap_per_unit_rial' => 20_000,
    ]))->assertCreated();

    expect($response->json('data.product.credit_cap_per_unit_rial'))->toBe(20_000);

    $product = Product::find($response->json('data.product.id'));

    $this->putJson('/api/v1/admin/products/'.$product->id, [
        ...productPayload(),
        'credit_cap_per_unit_rial' => null,
    ])->assertOk()
        ->assertJsonPath('data.product.credit_cap_per_unit_rial', null);

    expect($product->fresh()->credit_cap_per_unit_rial)->toBeNull();
});

it('does not wipe fields the form step left out', function (): void {
    $brand = Brand::factory()->create(['name' => 'برند اول']);
    $product = Product::factory()->inCategory($this->category)->create([
        'brand_id' => $brand->id,
        'base_price_rial' => 9_000_000,
    ]);

    // مرحله بعدی فرم فقط قیمت را می‌فرستد.
    $this->putJson('/api/v1/admin/products/'.$product->id, [
        'name' => $product->name,
        'status' => 'active',
        'base_price_rial' => 11_000_000,
    ])->assertOk();

    $product->refresh();

    expect($product->base_price_rial)->toBe(11_000_000);
    expect($product->brand_id)->toBe($brand->id);
});

it('stores attribute values the category defines', function (): void {
    AttributeDefinition::factory()->for($this->category)->create([
        'key' => 'brand', 'name' => 'برند',
    ]);
    AttributeDefinition::factory()->for($this->category)->number('میلی‌متر')->create([
        'key' => 'size', 'name' => 'اندازه',
    ]);

    $response = $this->postJson('/api/v1/admin/products', productPayload([
        'attributes' => ['brand' => 'اکیومتر', 'size' => '۲۵'],
    ]))->assertCreated();

    expect($response->json('data.product.attributes'))
        ->toBe(['brand' => 'اکیومتر', 'size' => 25]);
});

it('drops attribute values the category never defined', function (): void {
    AttributeDefinition::factory()->for($this->category)->create(['key' => 'brand']);

    // با عوض شدن دسته محصول، مقدارهای بی‌صاحب جمع می‌شدند.
    $response = $this->postJson('/api/v1/admin/products', productPayload([
        'attributes' => ['brand' => 'اکیومتر', 'unknown' => 'چیزی'],
    ]))->assertCreated();

    expect($response->json('data.product.attributes'))->toBe(['brand' => 'اکیومتر']);
});

it('refuses an active product missing a required attribute', function (): void {
    AttributeDefinition::factory()->for($this->category)->required()->create([
        'key' => 'brand', 'name' => 'برند',
    ]);

    $response = $this->postJson('/api/v1/admin/products', productPayload([
        'attributes' => [],
    ]));

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
    expect($response->json('errors'))->toHaveKey('attributes.brand');
});

it('lets a draft skip a required attribute', function (): void {
    AttributeDefinition::factory()->for($this->category)->required()->create(['key' => 'brand']);

    $this->postJson('/api/v1/admin/products', productPayload([
        'status' => 'draft',
        'attributes' => [],
    ]))->assertCreated();
});

it('refuses a value outside the options of a select attribute, even in a draft', function (): void {
    AttributeDefinition::factory()->for($this->category)->select(['پلاستیک', 'فلز'])->create([
        'key' => 'material', 'name' => 'جنس',
    ]);

    // مقدار نامعتبر حتی در پیش‌نویس رد می‌شود: داده خراب بعداً سخت‌تر
    // پیدا می‌شود.
    $response = $this->postJson('/api/v1/admin/products', productPayload([
        'status' => 'draft',
        'attributes' => ['material' => 'چوب'],
    ]));

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
});

it('accepts attributes inherited from a parent category', function (): void {
    $parent = Category::factory()->create();
    $child = Category::factory()->under($parent)->create();
    AttributeDefinition::factory()->for($parent)->required()->create([
        'key' => 'brand', 'name' => 'برند',
    ]);

    $this->postJson('/api/v1/admin/products', productPayload([
        'category_id' => $child->id,
        'attributes' => ['brand' => 'اکیومتر'],
    ]))->assertCreated()
        ->assertJsonPath('data.product.attributes.brand', 'اکیومتر');
});

it('stores the groups allowed to see the product', function (): void {
    $group = CustomerGroup::query()->where('name', 'عمده سطح ۱')->firstOrFail();

    $response = $this->postJson('/api/v1/admin/products', productPayload([
        'visible_group_ids' => [$group->id],
    ]))->assertCreated();

    expect($response->json('data.product.visible_group_ids'))->toBe([$group->id]);

    $product = Product::query()->findOrFail($response->json('data.product.id'));
    expect($product->isVisibleToGroup($group->id))->toBeTrue();
    expect($product->isVisibleToGroup(CustomerGroup::default()->id))->toBeFalse();
});

it('treats an empty group list as visible to everyone', function (): void {
    $response = $this->postJson('/api/v1/admin/products', productPayload([
        'visible_group_ids' => [],
    ]))->assertCreated();

    $product = Product::query()->findOrFail($response->json('data.product.id'));

    // نبودن ردیف یعنی «همه گروه‌ها»، نه «هیچ گروه».
    expect($product->isVisibleToGroup(CustomerGroup::default()->id))->toBeTrue();
    expect($product->isVisibleToGroup(null))->toBeTrue();
});

it('stores extra sales units with their conversion factor', function (): void {
    $box = Unit::query()->where('name', 'جعبه')->firstOrFail();

    $response = $this->postJson('/api/v1/admin/products', productPayload([
        'sales_units' => [['unit_id' => $box->id, 'factor' => 50]],
    ]))->assertCreated();

    expect($response->json('data.product.sales_units'))
        ->toBe([['unit_id' => $box->id, 'unit_name' => 'جعبه', 'factor' => 50]]);
});

it('refuses the base unit in the list of extra sales units', function (): void {
    // واحد پایه ضریب ندارد؛ آوردنش یعنی دو ضریب متفاوت برای یک واحد.
    $response = $this->postJson('/api/v1/admin/products', productPayload([
        'sales_units' => [['unit_id' => $this->unit->id, 'factor' => 2]],
    ]));

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
});

it('refuses the same unit twice', function (): void {
    $box = Unit::query()->where('name', 'جعبه')->firstOrFail();

    $response = $this->postJson('/api/v1/admin/products', productPayload([
        'sales_units' => [
            ['unit_id' => $box->id, 'factor' => 50],
            ['unit_id' => $box->id, 'factor' => 24],
        ],
    ]));

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
});

it('refuses a duplicate sku', function (): void {
    Product::factory()->inCategory($this->category)->create(['sku' => 'ABC-1']);

    $response = $this->postJson('/api/v1/admin/products', productPayload(['sku' => 'ABC-1']));

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
});

it('archives instead of deleting', function (): void {
    $product = Product::factory()->inCategory($this->category)->create();

    // فاکتورهای قبلی و ردیف‌های دفتر مالی به محصول ارجاع دارند.
    $this->deleteJson('/api/v1/admin/products/'.$product->id)
        ->assertOk()
        ->assertJsonPath('data.product.status', 'archived');

    expect(Product::query()->whereKey($product->id)->exists())->toBeTrue();
});

it('says so when the product is already archived', function (): void {
    $product = Product::factory()->inCategory($this->category)->archived()->create();

    expect($this->deleteJson('/api/v1/admin/products/'.$product->id))
        ->toBeApiError(ErrorCode::CONFLICT, 409);
});

it('keeps archived products out of the working list', function (): void {
    Product::factory()->inCategory($this->category)->create(['name' => 'فعال']);
    Product::factory()->inCategory($this->category)->archived()->create(['name' => 'بایگانی']);

    $names = collect($this->getJson('/api/v1/admin/products')->assertOk()->json('data'))
        ->pluck('name');

    expect($names)->toContain('فعال')->not->toContain('بایگانی');
});

it('lists products of a category together with its subcategories', function (): void {
    $child = Category::factory()->under($this->category)->create();
    Product::factory()->inCategory($this->category)->create(['name' => 'در دسته والد']);
    Product::factory()->inCategory($child)->create(['name' => 'در زیرمجموعه']);
    Product::factory()->create(['name' => 'در دسته دیگر']);

    $names = collect(
        $this->getJson('/api/v1/admin/products?category_id='.$this->category->id)
            ->assertOk()->json('data')
    )->pluck('name');

    // وگرنه ادمین فکر می‌کند دسته والد خالی است.
    expect($names)->toContain('در دسته والد', 'در زیرمجموعه')
        ->not->toContain('در دسته دیگر');
});

it('finds a product however the search term is typed', function (string $term): void {
    Product::factory()->inCategory($this->category)->create(['name' => 'کیف کمک‌های اولیه']);

    $names = collect($this->getJson('/api/v1/admin/products?q='.urlencode($term))->assertOk()->json('data'))
        ->pluck('name');

    expect($names)->toContain('کیف کمک‌های اولیه');
})->with([
    'کیف',
    'كيف',   // با «ک» و «ی» عربی
    'کمک‌های',
]);

it('finds a product by sku and by IRC code', function (): void {
    Product::factory()->inCategory($this->category)->create([
        'name' => 'گاز استریل',
        'sku' => 'GZ-100',
        'irc_code' => '1234567890',
    ]);

    expect(collect($this->getJson('/api/v1/admin/products?q=GZ-100')->json('data')))->toHaveCount(1);
    expect(collect($this->getJson('/api/v1/admin/products?q=۱۲۳۴۵۶۷۸۹۰')->json('data')))->toHaveCount(1);
});

it('sends the attribute definitions the form needs', function (): void {
    AttributeDefinition::factory()->for($this->category)->create(['key' => 'brand']);
    $product = Product::factory()->inCategory($this->category)->create();

    $response = $this->getJson('/api/v1/admin/products/'.$product->id)->assertOk();

    expect(collect($response->json('data.attribute_definitions'))->pluck('key')->all())
        ->toBe(['brand']);
});
