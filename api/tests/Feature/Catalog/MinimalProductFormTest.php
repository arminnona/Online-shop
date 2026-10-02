<?php

declare(strict_types=1);

use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Identity\Roles;
use App\Domain\Inventory\AllocationStrategyType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;

/**
 * ثبت محصول با **کمترین ورودی**.
 *
 * فرم چهار فیلد می‌پرسد و بس. این تست‌ها تثبیت می‌کنند که بقیه ستون‌ها
 * خودکار یا از تنظیم‌های سراسری پر می‌شوند، نه این‌که خالی بمانند.
 *
 * @see docs/SPEC.md بخش ۴ — docs/DECISIONS.md تصمیم ۶۲ و ۶۶ و ۶۷
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole(Roles::SUPER_ADMIN);
    $this->actingAs($admin);

    $this->category = Category::factory()->create();
    $this->unit = Unit::query()->firstOrFail();
});

/** @return array<string, mixed> */
function minimalProduct(Category $category, Unit $unit): array
{
    return [
        'name' => 'دستگاه فشارسنج دیجیتال',
        'category_id' => $category->id,
        'unit_id' => $unit->id,
        'base_price_rial' => 4_500_000,
        'status' => 'active',
    ];
}

it('publishes a product from four fields alone', function (): void {
    $response = $this->postJson(
        '/api/v1/admin/products',
        minimalProduct($this->category, $this->unit),
    );

    $response->assertCreated();

    $product = Product::query()->firstOrFail();

    expect($product->name)->toBe('دستگاه فشارسنج دیجیتال');
    expect($product->status->value)->toBe('active');

    // کد کالا و نامک پرسیده نشدند و باید خودکار ساخته شده باشند.
    expect($product->sku)->toBe('P-000001');
    expect($product->slug)->not->toBe('');
});

it('fills the fields the form no longer asks from the global settings', function (): void {
    $settings = app(Settings::class);
    $settings->set('catalog.default_out_of_stock_behavior', 'hide');
    $settings->set('catalog.default_low_stock_threshold', 7);

    $this->postJson('/api/v1/admin/products', minimalProduct($this->category, $this->unit))
        ->assertCreated();

    $product = Product::query()->firstOrFail();

    expect($product->out_of_stock_behavior)->toBe(OutOfStockBehavior::Hide);
    expect($product->low_stock_threshold)->toBe(7);
    expect($product->allocation_strategy)->toBe(AllocationStrategyType::EqualRoundRobin);
});

/**
 * داده فرم بر پیش‌فرض می‌چربد، نه برعکس.
 *
 * فرم این فیلد را نمی‌فرستد، ولی ورود اکسل و ویرایش گروهی می‌فرستند و
 * نباید با پیش‌فرض بازنویسی شوند.
 */
it('lets an explicit value win over the default', function (): void {
    app(Settings::class)->set('catalog.default_out_of_stock_behavior', 'hide');

    $this->postJson('/api/v1/admin/products', [
        ...minimalProduct($this->category, $this->unit),
        'out_of_stock_behavior' => 'show_label',
    ])->assertCreated();

    expect(Product::query()->firstOrFail()->out_of_stock_behavior)
        ->toBe(OutOfStockBehavior::ShowLabel);
});

it('ignores a broken setting instead of refusing the product', function (): void {
    app(Settings::class)->set('inventory.default_allocation_strategy', 'made-up');
    app(Settings::class)->set('catalog.default_out_of_stock_behavior', 'made-up');

    $this->postJson('/api/v1/admin/products', minimalProduct($this->category, $this->unit))
        ->assertCreated();

    $product = Product::query()->firstOrFail();

    // به پیش‌فرض محافظه‌کارانه برمی‌گردد، چون کالا را از فروشگاه حذف نمی‌کند.
    expect($product->out_of_stock_behavior)->toBe(OutOfStockBehavior::ShowLabel);
    expect($product->allocation_strategy)->toBe(AllocationStrategyType::EqualRoundRobin);
});

/*
|--------------------------------------------------------------------------
| یادداشت‌های آزاد
|--------------------------------------------------------------------------
*/

it('stores free form notes the admin titled themselves', function (): void {
    $this->postJson('/api/v1/admin/products', [
        ...minimalProduct($this->category, $this->unit),
        'notes' => [
            ['title' => 'گارانتی', 'body' => 'دو سال، شرکت پخش'],
            ['title' => 'کشور سازنده', 'body' => 'آلمان'],
        ],
    ])->assertCreated();

    $notes = Product::query()->firstOrFail()->notes;

    expect($notes)->toHaveCount(2);
    expect($notes[0]['title'])->toBe('گارانتی');
    expect($notes[1]['body'])->toBe('آلمان');
});

it('refuses a note without a title', function (): void {
    $response = $this->postJson('/api/v1/admin/products', [
        ...minimalProduct($this->category, $this->unit),
        'notes' => [['title' => '', 'body' => 'توضیحی بی‌عنوان']],
    ]);

    // یادداشت بی‌عنوان در صفحه محصول قابل نمایش نیست.
    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKey('notes.0.title');
});

it('starts a product with an empty note list, not null', function (): void {
    $this->postJson('/api/v1/admin/products', minimalProduct($this->category, $this->unit))
        ->assertCreated();

    // فراخوان نباید مجبور باشد null را جدا مدیریت کند.
    expect(Product::query()->firstOrFail()->notes)->toBe([]);
});

/*
|--------------------------------------------------------------------------
| تغییر وضعیت از فهرست
|--------------------------------------------------------------------------
*/

/**
 * فیلد «وضعیت» از فرم برداشته شد، پس فهرست آن را با یک درخواست تک‌فیلدی
 * عوض می‌کند. نام محصول در آن درخواست نیست و نباید اجباری باشد.
 */
it('changes status alone, without resending the name', function (): void {
    $product = Product::factory()->create(['status' => 'active']);

    $this->putJson("/api/v1/admin/products/{$product->id}", ['status' => 'hidden'])
        ->assertOk();

    expect($product->fresh()->status->value)->toBe('hidden');
    expect($product->fresh()->name)->toBe($product->name);
});

it('still demands a name when creating', function (): void {
    $response = $this->postJson('/api/v1/admin/products', [
        'category_id' => $this->category->id,
        'unit_id' => $this->unit->id,
        'base_price_rial' => 1000,
        'status' => 'draft',
    ]);

    /*
     | پیش‌نویس از «اجباری» معاف است، ولی نام نه: ستون `name` در دیتابیس
     | NOT NULL است و پیش‌نویس بی‌نام پاسخ ۵۰۰ می‌داد نه خطای
     | اعتبارسنجی.
     */
    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKey('name');
});

it('refuses to publish an incomplete draft with a readable error', function (): void {
    $draft = Product::factory()->draft()->create([
        'category_id' => null,
        'unit_id' => null,
    ]);

    $response = $this->putJson("/api/v1/admin/products/{$draft->id}", ['status' => 'active']);

    // قاعده CHECK دیتابیس همین را رد می‌کرد، ولی با پاسخ ۵۰۰.
    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKey('category_id');
});
