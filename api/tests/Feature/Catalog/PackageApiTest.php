<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\Owner;
use App\Models\Package;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\User;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Database\QueryException;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->admin = User::factory()->staff()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);
    $this->actingAs($this->admin);

    $this->owner = Owner::factory()->core()->create();
});

function productWithStock(int $onHand, int $price = 1_000_000): Product
{
    $product = Product::factory()->priced($price)->create();

    StockLot::factory()->of($product)->ownedBy(test()->owner)->holding($onHand)->create();

    return $product;
}

it('creates a package with its components', function (): void {
    $strips = productWithStock(18);
    $device = productWithStock(10);

    $response = $this->postJson('/api/v1/admin/packages', [
        'name' => 'پکیج تست قند خون',
        'status' => 'active',
        'base_price_rial' => 20_000_000,
        'items' => [
            ['product_id' => $strips->id, 'qty' => 5],
            ['product_id' => $device->id, 'qty' => 1],
        ],
    ])->assertCreated();

    expect($response->json('data.package.slug'))->toBe('پکیج-تست-قند-خون');
    // پیشوند PK تا در فاکتور از محصول قابل تشخیص باشد.
    expect($response->json('data.package.sku'))->toStartWith('PK-');
    // ظرفیت: min(floor(18/5), floor(10/1)) = 3
    expect($response->json('data.capacity'))->toBe(3);
});

it('saves a credit cap independent of its components, and clears it when sent empty', function (): void {
    $product = productWithStock(10);

    $response = $this->postJson('/api/v1/admin/packages', [
        'name' => 'پکیج تست قند خون',
        'status' => 'active',
        'base_price_rial' => 20_000_000,
        'credit_cap_per_unit_rial' => 50_000,
        'items' => [['product_id' => $product->id, 'qty' => 1]],
    ])->assertCreated();

    expect($response->json('data.package.credit_cap_per_unit_rial'))->toBe(50_000);

    $package = Package::find($response->json('data.package.id'));

    $this->putJson('/api/v1/admin/packages/'.$package->id, [
        'name' => $package->name,
        'status' => 'active',
        'base_price_rial' => 20_000_000,
        'credit_cap_per_unit_rial' => null,
        'items' => [['product_id' => $product->id, 'qty' => 1]],
    ])->assertOk()
        ->assertJsonPath('data.package.credit_cap_per_unit_rial', null);

    expect($package->fresh()->credit_cap_per_unit_rial)->toBeNull();
});

it('reports capacity in the list without storing it', function (): void {
    $product = productWithStock(7);
    $package = Package::factory()->create();
    $package->items()->create(['product_id' => $product->id, 'qty' => 2]);

    $rows = $this->getJson('/api/v1/admin/packages')->assertOk()->json('data');

    expect($rows[0]['capacity'])->toBe(3);
    // ستونی به نام capacity در دیتابیس نیست.
    expect(Schema::hasColumn('packages', 'capacity'))->toBeFalse();
});

it('shows capacity dropping as stock is reserved', function (): void {
    $product = productWithStock(10);
    $package = Package::factory()->create();
    $package->items()->create(['product_id' => $product->id, 'qty' => 2]);

    expect($this->getJson('/api/v1/admin/packages/'.$package->id)->json('data.capacity'))->toBe(5);

    StockLot::query()->where('product_id', $product->id)->update(['qty_reserved' => 6]);

    // ظرفیت ذخیره نشده، پس بدون هیچ کار اضافه‌ای به‌روز است.
    expect($this->getJson('/api/v1/admin/packages/'.$package->id)->json('data.capacity'))->toBe(2);
});

it('refuses an active package with no components', function (): void {
    $response = $this->postJson('/api/v1/admin/packages', [
        'name' => 'پکیج خالی',
        'status' => 'active',
        'base_price_rial' => 1_000_000,
    ]);

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
    expect($response->json('errors'))->toHaveKey('items');
});

it('lets a draft package have no components yet', function (): void {
    $this->postJson('/api/v1/admin/packages', [
        'name' => 'پکیج نیمه‌تمام',
        'status' => 'draft',
    ])->assertCreated()
        ->assertJsonPath('data.capacity', 0);
});

it('refuses the same product twice in one package', function (): void {
    $product = productWithStock(10);

    // یک محصول دو بار در یک پکیج نمی‌آید؛ تعدادش زیاد می‌شود.
    $response = $this->postJson('/api/v1/admin/packages', [
        'name' => 'پکیج تکراری',
        'status' => 'active',
        'base_price_rial' => 1_000_000,
        'items' => [
            ['product_id' => $product->id, 'qty' => 1],
            ['product_id' => $product->id, 'qty' => 2],
        ],
    ]);

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
});

it('refuses manual shares that do not add up to a hundred percent', function (): void {
    $a = productWithStock(10);
    $b = productWithStock(10);

    // اگر جمع سهم‌ها ۱۰۰٪ نباشد، تقسیم مبلغ ردیف با کل ردیف نمی‌خواند
    // و سود شرکا اشتباه حساب می‌شود.
    $response = $this->postJson('/api/v1/admin/packages', [
        'name' => 'پکیج سهم دستی',
        'status' => 'active',
        'base_price_rial' => 10_000_000,
        'share_mode' => 'manual',
        'items' => [
            ['product_id' => $a->id, 'qty' => 1, 'manual_share_bp' => 3000],
            ['product_id' => $b->id, 'qty' => 1, 'manual_share_bp' => 6000],
        ],
    ]);

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
    expect($response->json('errors.items.0'))->toContain('۱۰۰');
});

it('accepts manual shares that add up exactly', function (): void {
    $a = productWithStock(10);
    $b = productWithStock(10);

    $this->postJson('/api/v1/admin/packages', [
        'name' => 'پکیج سهم دستی درست',
        'status' => 'active',
        'base_price_rial' => 10_000_000,
        'share_mode' => 'manual',
        'items' => [
            ['product_id' => $a->id, 'qty' => 1, 'manual_share_bp' => 3000],
            ['product_id' => $b->id, 'qty' => 1, 'manual_share_bp' => 7000],
        ],
    ])->assertCreated();
});

it('requires a share for every component in manual mode', function (): void {
    $a = productWithStock(10);
    $b = productWithStock(10);

    $response = $this->postJson('/api/v1/admin/packages', [
        'name' => 'پکیج سهم ناقص',
        'status' => 'active',
        'base_price_rial' => 10_000_000,
        'share_mode' => 'manual',
        'items' => [
            ['product_id' => $a->id, 'qty' => 1, 'manual_share_bp' => 10000],
            ['product_id' => $b->id, 'qty' => 1],
        ],
    ]);

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
    expect($response->json('errors'))->toHaveKey('items.1.manual_share_bp');
});

it('does not keep a manual share while the mode is automatic', function (): void {
    $product = productWithStock(10);

    // عددی که در محاسبه نقشی ندارد و در فرم گمراه‌کننده است.
    $response = $this->postJson('/api/v1/admin/packages', [
        'name' => 'پکیج خودکار',
        'status' => 'active',
        'base_price_rial' => 10_000_000,
        'share_mode' => 'auto',
        'items' => [['product_id' => $product->id, 'qty' => 1, 'manual_share_bp' => 5000]],
    ])->assertCreated();

    expect($response->json('data.package.items.0.manual_share_bp'))->toBeNull();
});

it('previews how the price is split between components', function (): void {
    $cheap = productWithStock(10, price: 2_000_000);
    $dear = productWithStock(10, price: 8_000_000);

    $package = Package::factory()->priced(11_000_000)->create();
    $package->items()->create(['product_id' => $cheap->id, 'qty' => 1, 'sort' => 0]);
    $package->items()->create(['product_id' => $dear->id, 'qty' => 1, 'sort' => 1]);

    $preview = $this->getJson('/api/v1/admin/packages/'.$package->id)
        ->assertOk()->json('data.share_preview');

    // وزن‌ها ۲ و ۸ میلیون → یک‌پنجم و چهار‌پنجم
    expect(array_column($preview, 'gross_rial'))->toBe([2_200_000, 8_800_000]);
    // جمع سهم‌ها دقیقاً برابر قیمت پکیج است.
    expect(array_sum(array_column($preview, 'gross_rial')))->toBe(11_000_000);
});

it('archives instead of deleting', function (): void {
    $package = Package::factory()->create();

    $this->deleteJson('/api/v1/admin/packages/'.$package->id)
        ->assertOk()
        ->assertJsonPath('data.package.status', 'archived');

    expect(Package::query()->whereKey($package->id)->exists())->toBeTrue();
});

it('will not delete a product that a package uses', function (): void {
    $product = productWithStock(10);
    $package = Package::factory()->create();
    $package->items()->create(['product_id' => $product->id, 'qty' => 1]);

    expect(fn () => $product->delete())->toThrow(QueryException::class);
});

it('removes the components when a package is deleted outright', function (): void {
    $product = productWithStock(10);
    $package = Package::factory()->create();
    $package->items()->create(['product_id' => $product->id, 'qty' => 1]);

    $package->delete();

    expect(DB::table('package_items')->count())->toBe(0);
});

it('rejects a component with zero quantity at the database level', function (): void {
    $product = productWithStock(10);
    $package = Package::factory()->create();

    expect(fn () => DB::table('package_items')->insert([
        'package_id' => $package->id,
        'product_id' => $product->id,
        'qty' => 0,
        'sort' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});
