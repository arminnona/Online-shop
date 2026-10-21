<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Identity\Roles;
use App\Domain\Pricing\PaymentType;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\LoyaltyLevel;
use App\Models\Owner;
use App\Models\Package;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\LoyaltyLevelSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * قیمت چکی در API ادمین و فروشگاه (پلن وفاداری، فاز ۲).
 *
 * @see docs/LOYALTY_PLAN.md فاز ۲
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    // این فایل قاعدهٔ «فقط مشتری مجاز قیمت چکی را می‌بیند» را می‌سنجد (حالت `eligible`)؛
    // پیش‌فرض سامانه حالا `public` است و در `PriceListTest` سنجیده می‌شود.
    app(Settings::class)->set('cheque.price_visibility', 'eligible');

    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->group = CustomerGroup::default();
    $this->product = Product::factory()->create(['base_price_rial' => 1_000_000]);
});

/** @return array<string, mixed> */
function adminPricingUrl(Product $product): string
{
    return "/api/v1/admin/pricing/products/{$product->id}";
}

describe('admin pricing API', function (): void {
    beforeEach(function (): void {
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Roles::SUPER_ADMIN);
        Sanctum::actingAs($this->admin);
    });

    it('saves a base cheque price and cheque tiers next to cash tiers', function (): void {
        $response = $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'base_cheque_price_rial' => 1_200_000,
            'base_cheque_max_days' => 60,
            'groups' => [[
                'group_id' => $this->group->id,
                'rows' => [['min_qty' => 10, 'price_rial' => 900_000]],
                'cheque_rows' => [['min_qty' => 10, 'price_rial' => 1_100_000, 'max_cheque_days' => 45]],
            ]],
        ])->assertOk();

        expect($response->json('data.base_cheque_price_rial'))->toBe(1_200_000)
            ->and($response->json('data.base_cheque_max_days'))->toBe(60)
            ->and($response->json('data.groups.0.rows'))->toBe([['min_qty' => 10, 'price_rial' => 900_000]])
            ->and($response->json('data.groups.0.cheque_rows'))
            ->toBe([['min_qty' => 10, 'price_rial' => 1_100_000, 'max_cheque_days' => 45]]);

        $preview = collect($response->json('data.groups.0.cheque_preview'))->keyBy('qty');

        // قیمت چکی از پله‌ی نقدی می‌آید: ۹۰۰ هزار × ۱٫۲ (طرح قدیمی ۲۰٪ در ۶۰ روز)
        expect($preview[1]['unit_price_rial'])->toBe(1_200_000)
            ->and($preview[10]['unit_price_rial'])->toBe(1_080_000)
            ->and($preview[10]['max_cheque_days'])->toBe(60);
    });

    it('keeps cheque rows and the base cheque price when a cash-only payload is saved', function (): void {
        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'base_cheque_price_rial' => 1_200_000,
            'base_cheque_max_days' => 60,
            'groups' => [[
                'group_id' => $this->group->id,
                'rows' => [['min_qty' => 10, 'price_rial' => 900_000]],
                'cheque_rows' => [['min_qty' => 10, 'price_rial' => 1_100_000, 'max_cheque_days' => 45]],
            ]],
        ])->assertOk();

        // کلاینت قدیمی: نه base_cheque_* و نه cheque_rows می‌فرستد و پله نقدی را عوض می‌کند.
        $response = $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'groups' => [[
                'group_id' => $this->group->id,
                'rows' => [['min_qty' => 20, 'price_rial' => 850_000]],
            ]],
        ])->assertOk();

        expect($response->json('data.groups.0.rows'))->toBe([['min_qty' => 20, 'price_rial' => 850_000]])
            ->and($response->json('data.groups.0.cheque_rows'))
            ->toBe([['min_qty' => 10, 'price_rial' => 1_100_000, 'max_cheque_days' => 45]])
            ->and($response->json('data.base_cheque_price_rial'))->toBe(1_200_000);

        // و ذخیره آرایه خالی نقدی هم ردیف چکی را پاک نمی‌کند.
        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'groups' => [['group_id' => $this->group->id, 'rows' => []]],
        ])->assertOk();

        expect($this->product->priceRows()->where('payment_type', 'cheque')->count())->toBe(1);
    });

    it('removes cheque rows only when an empty cheque_rows list is sent', function (): void {
        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'groups' => [[
                'group_id' => $this->group->id,
                'rows' => [],
                'cheque_rows' => [['min_qty' => 5, 'price_rial' => 1_100_000, 'max_cheque_days' => 30]],
            ]],
        ])->assertOk();

        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'groups' => [['group_id' => $this->group->id, 'rows' => [], 'cheque_rows' => []]],
        ])->assertOk();

        expect($this->product->priceRows()->count())->toBe(0);
    });

    it('clears the base cheque price with both fields null', function (): void {
        $this->product->update(['base_cheque_price_rial' => 1_200_000, 'base_cheque_max_days' => 60]);

        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'base_cheque_price_rial' => null,
            'base_cheque_max_days' => null,
        ])->assertOk();

        $this->product->refresh();

        expect($this->product->base_cheque_price_rial)->toBeNull()
            ->and($this->product->base_cheque_max_days)->toBeNull();
    });

    it('rejects a cheque price without days, zero days and duplicate cheque tiers', function (): void {
        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'base_cheque_price_rial' => 1_200_000,
        ])->assertUnprocessable();

        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'base_cheque_price_rial' => 1_200_000,
            'base_cheque_max_days' => 0,
        ])->assertUnprocessable();

        // سقف مدت چک ۳۶۵ روز است: ۳۶۵ مجاز، ۳۶۶ رد.
        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'base_cheque_price_rial' => 1_200_000,
            'base_cheque_max_days' => 366,
        ])->assertUnprocessable();

        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'base_cheque_price_rial' => 1_200_000,
            'base_cheque_max_days' => 365,
        ])->assertOk();

        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'groups' => [[
                'group_id' => $this->group->id,
                'rows' => [],
                'cheque_rows' => [
                    ['min_qty' => 5, 'price_rial' => 1, 'max_cheque_days' => 30],
                    ['min_qty' => 5, 'price_rial' => 2, 'max_cheque_days' => 30],
                ],
            ]],
        ])->assertUnprocessable();

        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'groups' => [[
                'group_id' => $this->group->id,
                'rows' => [],
                'cheque_rows' => [['min_qty' => 5, 'price_rial' => 1]],
            ]],
        ])->assertUnprocessable();
    });

    it('records cheque price history separately from cash history', function (): void {
        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'base_cheque_price_rial' => 1_200_000,
            'base_cheque_max_days' => 60,
            'groups' => [[
                'group_id' => $this->group->id,
                'rows' => [],
                'cheque_rows' => [['min_qty' => 5, 'price_rial' => 1_100_000, 'max_cheque_days' => 30]],
            ]],
        ])->assertOk();

        $this->putJson(adminPricingUrl($this->product), [
            'base_price_rial' => 1_000_000,
            'base_cheque_price_rial' => 1_250_000,
            'base_cheque_max_days' => 60,
        ])->assertOk();

        $cheque = PriceChange::query()->where('payment_type', 'cheque')->orderBy('id')->get();

        expect($cheque)->toHaveCount(3)
            ->and([$cheque[0]->old_price_rial, $cheque[0]->new_price_rial])->toBe([null, 1_200_000])
            ->and($cheque[0]->group_id)->toBeNull()
            ->and([$cheque[1]->min_qty, $cheque[1]->new_price_rial])->toBe([5, 1_100_000])
            ->and([$cheque[2]->old_price_rial, $cheque[2]->new_price_rial])->toBe([1_200_000, 1_250_000])
            ->and(PriceChange::query()->where('payment_type', 'cash')->count())->toBe(0);
    });

    it('refuses cheque price changes without prices.edit', function (): void {
        $editor = User::factory()->create();
        $editor->givePermissionTo('limits.edit');
        Sanctum::actingAs($editor);

        $this->putJson(adminPricingUrl($this->product), [
            'base_cheque_price_rial' => 1_200_000,
            'base_cheque_max_days' => 60,
        ])->assertForbidden();
    });
});

describe('shop read side', function (): void {
    beforeEach(function (): void {
        $unit = Unit::query()->where('name', 'عدد')->firstOrFail();
        $category = Category::factory()->create(['name' => 'مصرفی', 'slug' => 'masrafi']);
        $owner = Owner::factory()->core(100)->create();

        $this->sellable = Product::factory()->create([
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'status' => ProductStatus::Active,
            'slug' => 'chequey',
            'base_price_rial' => 10_000_000,
            'base_cheque_price_rial' => 11_000_000,
            'base_cheque_max_days' => 45,
        ]);
        StockLot::factory()->of($this->sellable)->ownedBy($owner)->holding(20)->create();

        $this->chequeGroup = CustomerGroup::factory()->create(['allow_cheque' => true]);
        $this->cashGroup = CustomerGroup::factory()->create(['allow_cheque' => false]);
    });

    it('shows the cheque price only to customers whose group allows cheques', function (): void {
        // مهمان
        expect($this->getJson('/api/v1/shop/home')->json('data.newest.0.cheque_price'))->toBeNull();
        expect($this->getJson('/api/v1/shop/products/chequey')->json('data.product.cheque_price'))->toBeNull();

        // گروه بدون چک
        Sanctum::actingAs(Customer::factory()->create(['group_id' => $this->cashGroup->id])->user);
        expect($this->getJson('/api/v1/shop/home')->json('data.newest.0.cheque_price'))->toBeNull();
        expect($this->getJson('/api/v1/shop/products/chequey')->json('data.product.cheque_price'))->toBeNull();

        // گروه چکی
        Sanctum::actingAs(Customer::factory()->create(['group_id' => $this->chequeGroup->id])->user);

        $card = $this->getJson('/api/v1/shop/home')->json('data.newest.0');
        $page = $this->getJson('/api/v1/shop/products/chequey')->json('data.product');

        expect($card['cheque_price']['unit_price_rial'])->toBe(11_000_000)
            ->and($card['cheque_price']['max_cheque_days'])->toBe(45)
            // قیمت نقدی دست‌نخورده می‌ماند.
            ->and($card['unit_price_rial'])->toBe(10_000_000)
            ->and($page['cheque_price']['unit_price_rial'])->toBe(11_000_000);
    });

    it('returns no cheque price for an item without one, even for a cheque group', function (): void {
        $this->sellable->update(['base_cheque_price_rial' => null, 'base_cheque_max_days' => null]);

        Sanctum::actingAs(Customer::factory()->create(['group_id' => $this->chequeGroup->id])->user);

        expect($this->getJson('/api/v1/shop/home')->json('data.newest.0.cheque_price'))->toBeNull();
    });

    it('shows the cheque price in the cart only for cheque groups and leaves totals cash', function (): void {
        $customer = Customer::factory()->create(['group_id' => $this->chequeGroup->id]);
        Sanctum::actingAs($customer->user);

        $this->postJson('/api/v1/shop/cart/items', [
            'item_type' => 'product',
            'item_id' => $this->sellable->id,
            'qty' => 2,
        ])->assertSuccessful();

        $cart = $this->getJson('/api/v1/shop/cart')->assertOk();
        $line = $cart->json('data.cart.lines.0');

        expect($line['cheque_price']['unit_price_rial'])->toBe(11_000_000)
            ->and($line['unit_price_rial'])->toBe(10_000_000);

        $customer->update(['group_id' => $this->cashGroup->id]);

        $cart = $this->getJson('/api/v1/shop/cart')->assertOk();
        $line = $cart->json('data.cart.lines.0');

        expect($line['cheque_price'])->toBeNull();
    });

    it('snapshots the cash price type on order lines', function (): void {
        $order = placeTestOrder()['order'];

        expect($order->lines->first()->price_type)->toBe(PaymentType::Cash);
    });
});

/**
 * بخش «خرید چکی» صفحه اصلی و فهرست کاملش.
 *
 * @see app/Http/Controllers/Api/V1/Shop/ChequeShopController.php
 */
describe('cheque shop section', function (): void {
    beforeEach(function (): void {
        $unit = Unit::query()->where('name', 'عدد')->firstOrFail();
        $category = Category::factory()->create(['name' => 'مصرفی', 'slug' => 'masrafi-cheque']);
        $owner = Owner::factory()->core(100)->create();

        $this->chequeGroup = CustomerGroup::factory()->create(['allow_cheque' => true]);
        $this->cashGroup = CustomerGroup::factory()->create(['allow_cheque' => false]);

        // یکی چکی، یکی نه — تا معلوم شود فیلتر واقعاً کار می‌کند.
        $this->chequeItem = Product::factory()->create([
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'status' => ProductStatus::Active,
            'slug' => 'cheque-item',
            'base_price_rial' => 10_000_000,
            'base_cheque_price_rial' => 11_000_000,
            'base_cheque_max_days' => 45,
        ]);
        StockLot::factory()->of($this->chequeItem)->ownedBy($owner)->holding(20)->create();

        $this->cashOnly = Product::factory()->create([
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'status' => ProductStatus::Active,
            'slug' => 'cash-only-item',
            'base_price_rial' => 5_000_000,
        ]);
        StockLot::factory()->of($this->cashOnly)->ownedBy($owner)->holding(20)->create();
    });

    it('shows guests the list but not the prices', function (): void {
        $response = $this->getJson('/api/v1/shop/cheque')->assertOk();

        expect($response->json('data.is_visible'))->toBeTrue()
            ->and($response->json('data.can_see_prices'))->toBeFalse()
            ->and($response->json('data.signed_in'))->toBeFalse();

        $card = collect($response->json('data.items'))->firstWhere('slug', 'cheque-item');

        // عدد چکی از خودِ پاسخ بیرون کشیده می‌شود و نه در فرانت پنهان.
        expect($card)->not->toBeNull()
            ->and($card['cheque_price'])->toBeNull();
    });

    it('shows a group that may not pay by cheque the list without prices', function (): void {
        Sanctum::actingAs(Customer::factory()->create(['group_id' => $this->cashGroup->id])->user);

        $response = $this->getJson('/api/v1/shop/cheque')->assertOk();

        expect($response->json('data.is_visible'))->toBeTrue()
            ->and($response->json('data.can_see_prices'))->toBeFalse()
            ->and($response->json('data.signed_in'))->toBeTrue();

        $card = collect($response->json('data.items'))->firstWhere('slug', 'cheque-item');

        expect($card['cheque_price'])->toBeNull();
    });

    it('lists only items that have a cheque price, with that price attached', function (): void {
        Sanctum::actingAs(Customer::factory()->create(['group_id' => $this->chequeGroup->id])->user);

        $response = $this->getJson('/api/v1/shop/cheque')->assertOk();

        expect($response->json('data.is_visible'))->toBeTrue()
            ->and($response->json('data.can_see_prices'))->toBeTrue();

        $slugs = collect($response->json('data.items'))->pluck('slug');

        expect($slugs)->toContain('cheque-item')
            // کالای بدون قیمت چکی نامزد هم نبود.
            ->and($slugs)->not->toContain('cash-only-item');

        $card = collect($response->json('data.items'))->firstWhere('slug', 'cheque-item');

        expect($card['cheque_price']['unit_price_rial'])->toBe(11_000_000)
            ->and($card['cheque_price']['max_cheque_days'])->toBe(45)
            // قیمت نقدی دست‌نخورده می‌ماند.
            ->and($card['unit_price_rial'])->toBe(10_000_000);
    });

    it('includes packages next to products', function (): void {
        $package = Package::factory()->create([
            'status' => ProductStatus::Active,
            'slug' => 'cheque-package',
            'base_price_rial' => 20_000_000,
            'base_cheque_price_rial' => 22_000_000,
            'base_cheque_max_days' => 60,
        ]);

        // ظرفیت پکیج از اجزایش می‌آید، پس بدون جزء، ناموجود حساب می‌شد.
        $package->items()->create(['product_id' => $this->chequeItem->id, 'qty' => 1]);

        Sanctum::actingAs(Customer::factory()->create(['group_id' => $this->chequeGroup->id])->user);

        $items = collect($this->getJson('/api/v1/shop/cheque')->json('data.items'));

        expect($items->pluck('slug'))->toContain('cheque-package')
            ->and($items->firstWhere('slug', 'cheque-package')['type'])->toBe('package');
    });

    it('paginates so the full list has its own page', function (): void {
        Sanctum::actingAs(Customer::factory()->create(['group_id' => $this->chequeGroup->id])->user);

        $response = $this->getJson('/api/v1/shop/cheque?per_page=1&page=1')->assertOk();

        expect($response->json('meta.per_page'))->toBe(1)
            ->and($response->json('meta.total'))->toBe(1)
            ->and($response->json('data.items'))->toHaveCount(1);
    });
});

/**
 * صفحهٔ «شرایط خرید چکی».
 *
 * مسیر عمومی است چون نادانستنِ شرایط، خودش مانع ثبت‌نام است؛ ولی وضعیت
 * شخصیِ مشتری فقط با نشست بیرون می‌آید.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۳ و ۵
 */
describe('cheque terms', function (): void {
    beforeEach(function (): void {
        $this->seed(LoyaltyLevelSeeder::class);

        LoyaltyLevel::factory()->atPoints(100)->withChequeLimit(500_000_000)->create([
            'name' => 'پایه چکی',
        ]);
    });

    it('tells a guest the ladder but nothing personal', function (): void {
        $response = $this->getJson('/api/v1/shop/cheque/terms')->assertOk();

        expect($response->json('data.me'))->toBeNull()
            ->and($response->json('data.points_per_million_rial'))->toBeGreaterThan(0);

        $names = collect($response->json('data.levels'))->pluck('name');

        expect($names)->toContain('پایه چکی');
    });

    it('converts each level into the purchase it takes to reach it', function (): void {
        // نرخ پیش‌فرض ۱۰ امتیاز در هر میلیون ریال، پس ۱۰۰ امتیاز = ۱۰ میلیون ریال.
        $response = $this->getJson('/api/v1/shop/cheque/terms')->assertOk();

        $level = collect($response->json('data.levels'))->firstWhere('name', 'پایه چکی');

        expect($level['purchase_rial'])->toBe(10_000_000);
    });

    it('places the signed-in customer on the ladder', function (): void {
        $customer = Customer::factory()->create(['group_id' => $this->group->id]);
        Sanctum::actingAs($customer->user);

        $response = $this->getJson('/api/v1/shop/cheque/terms')->assertOk();

        expect($response->json('data.me.points'))->toBe(0)
            ->and($response->json('data.me.level.name'))->toBe('پایه')
            ->and($response->json('data.me.next_level.name'))->toBe('پایه چکی')
            // بدون امتیاز، تمام راه تا پلهٔ بعد مانده است.
            ->and($response->json('data.me.next_level.purchase_to_go_rial'))->toBe(10_000_000)
            ->and($response->json('data.me.eligible'))->toBeFalse();
    });
});
