<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Owner;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockLot;
use App\Models\Unit;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * سبد خرید: مهمان، مشتری، واحد فروش و ادغام در ورود.
 *
 * @see docs/SPEC.md بخش ۱ و ۱۲
 */
beforeEach(function (): void {
    /*
     | بدون این، Laravel کوکی را همراه درخواست JSON **نمی‌فرستد**
     | (`prepareCookiesForJsonRequest`). مرورگر می‌فرستد، چون فرانت و
     | API روی یک دامنه‌اند و کلاینت `credentials: "include"` می‌دهد؛
     | پس تست باید همان رفتار را صریح اعلام کند.
     */
    $this->withCredentials();

    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->unit = Unit::query()->firstOrFail();

    $this->product = Product::factory()->create([
        'name' => 'نوار تست قند خون',
        'unit_id' => $this->unit->id,
        'base_price_rial' => 1_200_000,
        'status' => ProductStatus::Active,
    ]);

    // کالا باید موجود باشد، وگرنه هر ردیف سبد «ناموجود» می‌شود.
    $this->stock = function (int $qty): StockLot {
        return StockLot::factory()
            ->of($this->product)
            ->ownedBy(Owner::factory()->create())
            ->holding($qty)
            ->create();
    };

    ($this->stock)(100);
});

/** @return array<string, mixed> */
function addItem(array $overrides = []): array
{
    return array_merge([
        'item_type' => 'product',
        'qty' => 2,
    ], $overrides);
}

it('lets a guest fill a cart and hands back a cookie', function (): void {
    $response = $this->postJson('/api/v1/shop/cart/items', addItem([
        'item_id' => $this->product->id,
    ]));

    $response->assertCreated();

    // مهمان با کوکی شناسایی می‌شود؛ بدون آن سبدش قابل بازیابی نیست.
    $cookie = $response->getCookie('cart_token');

    expect($cookie)->not->toBeNull()
        ->and($cookie->isHttpOnly())->toBeTrue();

    expect($response->json('data.cart.lines.0.qty'))->toBe(2)
        ->and($response->json('data.cart.totals.total_rial'))->toBe(2_400_000);
});

it('creates no cart when the cart is merely read', function (): void {
    // یک GET روی سبد خالی نباید ردیف بسازد، وگرنه هر خزنده یک سبد
    // جا می‌گذاشت.
    $this->getJson('/api/v1/shop/cart')->assertOk();

    expect(Cart::query()->count())->toBe(0);
});

it('adds to the quantity instead of replacing it', function (): void {
    $first = $this->postJson('/api/v1/shop/cart/items', addItem([
        'item_id' => $this->product->id,
        'qty' => 3,
    ]));

    $token = $first->getCookie('cart_token')->getValue();

    $second = $this->withCookie('cart_token', $token)
        ->postJson('/api/v1/shop/cart/items', addItem([
            'item_id' => $this->product->id,
            'qty' => 2,
        ]));

    expect($second->json('data.cart.lines'))->toHaveCount(1)
        ->and($second->json('data.cart.lines.0.qty'))->toBe(5);
});

it('sets the quantity exactly on update, and deletes it at zero', function (): void {
    $cart = Cart::query()->create(['token' => 'tok-1', 'last_activity_at' => now()]);
    $row = CartItem::query()->create([
        'cart_id' => $cart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 5,
    ]);

    $this->withCookie('cart_token', 'tok-1')
        ->putJson("/api/v1/shop/cart/items/{$row->id}", ['qty' => 2])
        ->assertOk()
        ->assertJsonPath('data.cart.lines.0.qty', 2);

    $this->withCookie('cart_token', 'tok-1')
        ->putJson("/api/v1/shop/cart/items/{$row->id}", ['qty' => 0])
        ->assertOk()
        ->assertJsonPath('data.cart.lines', []);
});

it('will not let one guest touch another guest cart', function (): void {
    $theirs = Cart::query()->create(['token' => 'theirs', 'last_activity_at' => now()]);
    $row = CartItem::query()->create([
        'cart_id' => $theirs->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 1,
    ]);

    $this->withCookie('cart_token', 'mine')
        ->deleteJson("/api/v1/shop/cart/items/{$row->id}")
        ->assertStatus(422);

    expect(CartItem::query()->count())->toBe(1);
});

it('counts a sales unit by its factor', function (): void {
    /*
     | «۳ جعبه» با ضریب ۱۲ یعنی ۳۶ عدد. قیمت پله‌ای و سقف و موجودی همه
     | با همین ۳۶ سنجیده می‌شوند، و قیمتی که مشتری می‌بیند قیمت یک
     | جعبه است.
     */
    $box = Unit::query()->where('name', 'جعبه')->firstOrFail();
    ProductUnit::query()->create([
        'product_id' => $this->product->id,
        'unit_id' => $box->id,
        'factor' => 12,
    ]);

    $response = $this->postJson('/api/v1/shop/cart/items', addItem([
        'item_id' => $this->product->id,
        'qty' => 3,
        'unit_id' => $box->id,
    ]));

    $response->assertCreated();

    expect($response->json('data.cart.lines.0.base_qty'))->toBe(36)
        ->and($response->json('data.cart.lines.0.unit_price_rial'))->toBe(14_400_000)
        ->and($response->json('data.cart.lines.0.gross_rial'))->toBe(43_200_000);
});

it('refuses a sales unit that belongs to no product', function (): void {
    $stray = Unit::query()->create(['name' => 'پالت آزمون', 'symbol' => 'pal']);

    // بدون این بررسی، واحد دلخواه ضریب ۱ می‌گرفت و مشتری «۱ پالت» را
    // به قیمت «۱ عدد» می‌خرید.
    $this->postJson('/api/v1/shop/cart/items', addItem([
        'item_id' => $this->product->id,
        'unit_id' => $stray->id,
    ]))->assertStatus(422);
});

it('keeps a draft product out of the cart', function (): void {
    $draft = Product::factory()->create(['status' => ProductStatus::Draft]);

    $response = $this->postJson('/api/v1/shop/cart/items', addItem(['item_id' => $draft->id]));

    expect($response)->toBeApiError('ITEM_NOT_PURCHASABLE', 422);
});

it('reports a row that became unbuyable without hiding the cart', function (): void {
    $cart = Cart::query()->create(['token' => 'tok-2', 'last_activity_at' => now()]);
    CartItem::query()->create([
        'cart_id' => $cart->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 500,
    ]);

    $response = $this->withCookie('cart_token', 'tok-2')->getJson('/api/v1/shop/cart');

    $response->assertOk();

    // ردیف نشان داده می‌شود، با دلیلش — ولی در جمع نمی‌آید.
    expect($response->json('data.cart.lines.0.problem'))->toContain('100')
        ->and($response->json('data.cart.totals.total_rial'))->toBe(0)
        ->and($response->json('data.cart.totals.has_problem'))->toBeTrue();
});

it('splits the VAT out of a tax-inclusive price', function (): void {
    // قیمت‌های سایت شامل مالیات‌اند: ۱۰٪ از ۲٬۴۰۰٬۰۰۰ بیرون کشیده
    // می‌شود، نه به آن اضافه.
    app(Settings::class)->set('tax.vat_rate_bp', 1000);

    $response = $this->postJson('/api/v1/shop/cart/items', addItem([
        'item_id' => $this->product->id,
    ]));

    expect($response->json('data.cart.totals.items_gross_rial'))->toBe(2_400_000)
        ->and($response->json('data.cart.totals.items_net_rial'))->toBe(2_181_818)
        ->and($response->json('data.cart.totals.vat_rial'))->toBe(218_182);
});

it('charges no VAT on an exempt product', function (): void {
    $this->product->update(['is_tax_exempt' => true]);

    $response = $this->postJson('/api/v1/shop/cart/items', addItem([
        'item_id' => $this->product->id,
    ]));

    expect($response->json('data.cart.totals.vat_rial'))->toBe(0)
        ->and($response->json('data.cart.totals.items_net_rial'))->toBe(2_400_000);
});

it('adds the flat shipping fee only to a cart with something in it', function (): void {
    app(Settings::class)->set('shipping.flat_rial', 500_000);

    $this->getJson('/api/v1/shop/cart')
        ->assertJsonPath('data.cart.totals.shipping_rial', 0);

    $response = $this->postJson('/api/v1/shop/cart/items', addItem([
        'item_id' => $this->product->id,
    ]));

    expect($response->json('data.cart.totals.shipping_rial'))->toBe(500_000)
        ->and($response->json('data.cart.totals.total_rial'))->toBe(2_900_000);
});

it('flags a cart below the minimum order total', function (): void {
    app(Settings::class)->set('orders.min_total_rial', 10_000_000);

    $response = $this->postJson('/api/v1/shop/cart/items', addItem([
        'item_id' => $this->product->id,
    ]));

    expect($response->json('data.cart.totals.below_minimum'))->toBeTrue();
});

it('moves a guest cart into the account on login', function (): void {
    $guest = Cart::query()->create(['token' => 'tok-3', 'last_activity_at' => now()]);
    CartItem::query()->create([
        'cart_id' => $guest->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 4,
    ]);

    $customer = Customer::factory()->create();

    $response = $this->actingAs($customer->user)
        ->withCookie('cart_token', 'tok-3')
        ->postJson('/api/v1/shop/cart/adopt');

    $response->assertOk();

    expect($response->json('data.cart.lines.0.qty'))->toBe(4)
        // سبد مهمان نباید با همان توکن دوباره قابل استفاده بماند،
        // وگرنه کالاها در هر ورود یک بار دیگر جمع می‌شوند.
        ->and(Cart::query()->where('token', 'tok-3')->exists())->toBeFalse()
        ->and(Cart::query()->where('customer_id', $customer->id)->exists())->toBeTrue();
});

it('adds the quantities when both carts hold the same item', function (): void {
    $customer = Customer::factory()->create();

    $mine = Cart::query()->create([
        'customer_id' => $customer->id,
        'last_activity_at' => now(),
    ]);
    CartItem::query()->create([
        'cart_id' => $mine->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 3,
    ]);

    $guest = Cart::query()->create(['token' => 'tok-4', 'last_activity_at' => now()]);
    CartItem::query()->create([
        'cart_id' => $guest->id,
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'qty' => 2,
    ]);

    $response = $this->actingAs($customer->user)
        ->withCookie('cart_token', 'tok-4')
        ->postJson('/api/v1/shop/cart/adopt');

    // مشتری دو بار خواسته است؛ تعداد جمع می‌شود نه جایگزین.
    expect($response->json('data.cart.lines.0.qty'))->toBe(5);
});

it('prices the cart for the customer group, not the base price', function (): void {
    $customer = Customer::factory()->create();

    // `priceable_*` به عمد در fillable نیست؛ از خود رابطه ساخته می‌شود.
    $this->product->priceRows()->create([
        'group_id' => $customer->group_id,
        'min_qty' => 1,
        'price_rial' => 900_000,
    ]);

    $response = $this->actingAs($customer->user)
        ->postJson('/api/v1/shop/cart/items', addItem([
            'item_id' => $this->product->id,
        ]));

    expect($response->json('data.cart.lines.0.unit_price_rial'))->toBe(900_000)
        ->and($response->json('data.cart.lines.0.compare_at_rial'))->toBe(1_200_000);
});

it('empties the whole cart on request', function (): void {
    $first = $this->postJson('/api/v1/shop/cart/items', addItem([
        'item_id' => $this->product->id,
    ]));
    $token = $first->getCookie('cart_token')->getValue();

    $this->withCookie('cart_token', $token)
        ->deleteJson('/api/v1/shop/cart')
        ->assertOk()
        ->assertJsonPath('data.cart.lines', []);
});
