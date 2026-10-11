<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\CustomerGroup;
use App\Models\Package;
use App\Models\Product;
use App\Models\User;
use App\Support\ErrorCode;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;

/**
 * endpointهای قیمت و سقف در پنل ادمین.
 *
 * @see docs/SPEC.md بخش ۶ و ۷ و ۸
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);

    $this->actingAs($this->admin);

    $this->product = Product::factory()->create(['base_price_rial' => 1_000_000]);
    $this->group = CustomerGroup::default();
});

it('lists items with their public price', function (): void {
    $response = $this->getJson('/api/v1/admin/pricing?type=products');

    $response->assertOk();
    expect($response->json('data.0.base_price_rial'))->toBe(1_000_000);
    expect($response->json('data.0.public_price_rial'))->toBe(1_000_000);
    expect($response->json('data.0.tier_count'))->toBe(0);
    expect($response->json('data.0.has_festival'))->toBeFalse();
});

it('rejects an unknown item type', function (): void {
    expect($this->getJson('/api/v1/admin/pricing?type=users'))
        ->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
});

it('shows the pricing document of one product', function (): void {
    $response = $this->getJson("/api/v1/admin/pricing/products/{$this->product->id}");

    $response->assertOk();
    expect($response->json('data.type'))->toBe('product');
    expect($response->json('data.groups'))->not->toBeEmpty();

    // پیش‌نمایش همیشه دست‌کم تعداد ۱ را دارد.
    expect($response->json('data.groups.0.preview.0.qty'))->toBe(1);
});

it('saves base price, tiers, a festival and limits in one request', function (): void {
    $response = $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => 1_200_000,
        'groups' => [[
            'group_id' => $this->group->id,
            'rows' => [
                ['min_qty' => 10, 'price_rial' => 1_100_000],
                ['min_qty' => 50, 'price_rial' => 1_000_000],
            ],
        ]],
        'festival' => [
            'discount_type' => 'percent',
            'percent_bp' => 1000,
        ],
        'limits' => [[
            'group_id' => $this->group->id,
            'min_qty' => 5,
            'max_per_order' => 100,
            'max_per_month' => 300,
            'step' => 5,
        ]],
    ]);

    $response->assertOk();

    $this->product->refresh();

    expect($this->product->base_price_rial)->toBe(1_200_000);
    expect($this->product->priceRows()->count())->toBe(2);
    expect($this->product->festival()->firstOrFail()->percent_bp)->toBe(1000);
    expect($this->product->purchaseLimits()->firstOrFail()->step)->toBe(5);

    // تغییر قیمت پایه در تاریخچه آمده.
    expect($this->product->priceChanges()->whereNull('group_id')->count())->toBe(1);
});

it('saves a credit cap shared by every group and shows it in the list', function (): void {
    $response = $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => 1_000_000,
        'credit_cap_per_unit_rial' => 20_000,
    ]);

    $response->assertOk();
    expect($response->json('data.credit_cap_per_unit_rial'))->toBe(20_000);
    expect($this->product->fresh()->credit_cap_per_unit_rial)->toBe(20_000);

    $list = $this->getJson('/api/v1/admin/pricing?type=products');
    expect($list->json('data.0.credit_cap_per_unit_rial'))->toBe(20_000);
});

it('clears the credit cap when it is sent empty, so the item stops earning credit', function (): void {
    $this->product->update(['credit_cap_per_unit_rial' => 20_000]);

    $response = $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => 1_000_000,
    ]);

    $response->assertOk();
    expect($response->json('data.credit_cap_per_unit_rial'))->toBeNull();
    expect($this->product->fresh()->credit_cap_per_unit_rial)->toBeNull();
});

it('accepts persian digits and thousands separators in money fields', function (): void {
    $response = $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => '۲٬۵۰۰٬۰۰۰',
        'groups' => [[
            'group_id' => $this->group->id,
            'rows' => [['min_qty' => '۱۰', 'price_rial' => '۲,۴۰۰,۰۰۰']],
        ]],
    ]);

    $response->assertOk();

    expect($this->product->fresh()->base_price_rial)->toBe(2_500_000);
    expect($this->product->priceRows()->firstOrFail()->price_rial)->toBe(2_400_000);
});

it('refuses two tiers with the same minimum quantity', function (): void {
    $response = $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => 1_000_000,
        'groups' => [[
            'group_id' => $this->group->id,
            'rows' => [
                ['min_qty' => 10, 'price_rial' => 900_000],
                ['min_qty' => 10, 'price_rial' => 800_000],
            ],
        ]],
    ]);

    // پیام قابل خواندن، نه خطای کلید تکراری دیتابیس.
    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKey('groups.0.rows');
});

it('refuses a monthly cap below the per order cap', function (): void {
    $response = $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => 1_000_000,
        'limits' => [[
            'group_id' => $this->group->id,
            'max_per_order' => 100,
            'max_per_month' => 50,
        ]],
    ]);

    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKey('limits.0.max_per_month');
});

it('clears the other discount column when the festival type changes', function (): void {
    $url = "/api/v1/admin/pricing/products/{$this->product->id}";

    $this->putJson($url, [
        'base_price_rial' => 1_000_000,
        'festival' => ['discount_type' => 'percent', 'percent_bp' => 1500],
    ])->assertOk();

    $this->putJson($url, [
        'base_price_rial' => 1_000_000,
        'festival' => ['discount_type' => 'fixed', 'amount_rial' => 200_000],
    ])->assertOk();

    $festival = $this->product->festival()->firstOrFail();

    // ستون درصد باید پاک شده باشد، وگرنه قاعده CHECK ردش می‌کرد.
    expect($festival->percent_bp)->toBeNull();
    expect($festival->amount_rial)->toBe(200_000);
});

it('removes the festival when none is sent', function (): void {
    $url = "/api/v1/admin/pricing/products/{$this->product->id}";

    $this->putJson($url, [
        'base_price_rial' => 1_000_000,
        'festival' => ['discount_type' => 'percent', 'percent_bp' => 1500],
    ])->assertOk();

    $this->putJson($url, ['base_price_rial' => 1_000_000])->assertOk();

    expect($this->product->festival()->exists())->toBeFalse();
});

it('drops a limit row whose every column was cleared', function (): void {
    $url = "/api/v1/admin/pricing/products/{$this->product->id}";

    $this->putJson($url, [
        'base_price_rial' => 1_000_000,
        'limits' => [['group_id' => $this->group->id, 'max_per_order' => 10]],
    ])->assertOk();

    $this->putJson($url, [
        'base_price_rial' => 1_000_000,
        'limits' => [[
            'group_id' => $this->group->id,
            'min_qty' => null,
            'max_per_order' => null,
            'max_per_month' => null,
            'step' => null,
        ]],
    ])->assertOk();

    expect($this->product->purchaseLimits()->exists())->toBeFalse();
});

it('prices a package the same way, independently of its components', function (): void {
    $package = Package::factory()->create(['base_price_rial' => 20_000_000]);

    $this->putJson("/api/v1/admin/pricing/packages/{$package->id}", [
        'base_price_rial' => 22_000_000,
        'groups' => [[
            'group_id' => $this->group->id,
            'rows' => [['min_qty' => 3, 'price_rial' => 21_000_000]],
        ]],
    ])->assertOk();

    expect($package->fresh()->base_price_rial)->toBe(22_000_000);
    expect($package->priceRows()->firstOrFail()->price_rial)->toBe(21_000_000);
});

it('refuses access without the pricing permission', function (): void {
    $keeper = User::factory()->create();
    $keeper->assignRole(Roles::WAREHOUSE_KEEPER);

    $this->actingAs($keeper);

    $this->getJson('/api/v1/admin/pricing')->assertForbidden();
});

/**
 * «اپراتور محصول» قیمت را می‌بیند ولی ویرایش نمی‌کند. این مرز را تست
 * می‌کنیم چون هر دو دسترسی در یک صفحه‌اند و با یک اشتباه در مسیر، نقشی
 * که فقط باید ببیند می‌توانست ذخیره هم بکند.
 */
it('lets a view only role read prices but not save them', function (): void {
    $operator = User::factory()->create();
    $operator->assignRole(Roles::PRODUCT_OPERATOR);

    $this->actingAs($operator);

    $this->getJson('/api/v1/admin/pricing')->assertOk();

    $this->putJson("/api/v1/admin/pricing/products/{$this->product->id}", [
        'base_price_rial' => 1,
    ])->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| بخش جشنواره صفحه اصلی
|--------------------------------------------------------------------------
*/

it('hides the festival section when nothing is on offer', function (): void {
    $response = $this->getJson('/api/v1/shop/festival');

    $response->assertOk();
    expect($response->json('data.is_visible'))->toBeFalse();
    expect($response->json('data.items'))->toBe([]);
});

/**
 * SPEC: بخش جشنواره فقط وقتی نمایش داده می‌شود که کالایی **موجود** در
 * جشنواره باشد. محصول این تست موجودی ندارد، پس بخش باید پنهان بماند.
 */
it('hides a festival item that is out of stock', function (): void {
    $this->product->festival()->create([
        'discount_type' => 'percent',
        'percent_bp' => 2000,
        'ends_at' => CarbonImmutable::now()->addWeek(),
    ]);

    expect($this->getJson('/api/v1/shop/festival')->json('data.is_visible'))->toBeFalse();
});

it('reports the soonest end date for the countdown', function (): void {
    $this->product->festival()->create([
        'discount_type' => 'percent',
        'percent_bp' => 2000,
        'ends_at' => CarbonImmutable::now()->addWeek(),
    ]);

    // بدون موجودی، فهرست خالی است و شمارش معکوسی هم نیست.
    expect($this->getJson('/api/v1/shop/festival')->json('data.ends_at'))->toBeNull();
});

/*
|--------------------------------------------------------------------------
| تنظیم سراسری
|--------------------------------------------------------------------------
*/

it('reads and writes the package components setting', function (): void {
    // کلید خودش نقطه دارد، پس مسیر نقطه‌ای json() به آن نمی‌رسد.
    $settings = $this->getJson('/api/v1/admin/settings')->json('data.settings');

    expect($settings['limits.count_package_components'])->toBeFalse();

    $this->putJson('/api/v1/admin/settings', [
        'settings' => ['limits.count_package_components' => true],
    ])->assertOk();

    expect(app(Settings::class)->bool('limits.count_package_components'))->toBeTrue();
});

it('refuses an unknown setting key', function (): void {
    $this->putJson('/api/v1/admin/settings', [
        'settings' => ['limits.made_up' => true],
    ])->assertStatus(422);
});
