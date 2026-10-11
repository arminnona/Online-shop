<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Ordering\PlaceOrder;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Models\User;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

/**
 * پنل مشتری: آدرس، پروفایل و کیف اعتبار.
 *
 * قاعده‌ای که بیشتر تست‌های این فایل می‌سنجند یکی است: **هیچ مسیری
 * شناسه مشتری نمی‌گیرد.** مشتری از نشست درمی‌آید، پس «ردیف دیگری را
 * ببین» با عوض کردن یک عدد در آدرس ممکن نیست.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);

    $this->customer = Customer::factory()->create(['credit_rate_bp' => 500]);
    Sanctum::actingAs($this->customer->user);
});

/* ─── آدرس ───────────────────────────────────────────────────────── */

it('makes the first address the default one without being asked', function (): void {
    $response = $this->postJson('/api/v1/account/addresses', [
        'province' => 'تهران',
        'city' => 'تهران',
        'address' => 'خیابان آزادی، پلاک ۱',
    ])->assertCreated();

    expect($response->json('data.addresses'))->toHaveCount(1)
        ->and($response->json('data.addresses.0.is_default'))->toBeTrue();
});

it('keeps exactly one default address', function (): void {
    $this->postJson('/api/v1/account/addresses', [
        'province' => 'تهران', 'city' => 'تهران', 'address' => 'اولی',
    ])->assertCreated();

    $response = $this->postJson('/api/v1/account/addresses', [
        'province' => 'البرز', 'city' => 'کرج', 'address' => 'دومی',
        'is_default' => true,
    ])->assertCreated();

    $defaults = array_filter(
        $response->json('data.addresses'),
        fn (array $row): bool => $row['is_default'] === true,
    );

    expect($defaults)->toHaveCount(1)
        ->and(array_values($defaults)[0]['address'])->toBe('دومی');
});

it('hands the default over to another address when the default is deleted', function (): void {
    $this->postJson('/api/v1/account/addresses', [
        'province' => 'تهران', 'city' => 'تهران', 'address' => 'اولی',
    ]);
    $this->postJson('/api/v1/account/addresses', [
        'province' => 'البرز', 'city' => 'کرج', 'address' => 'دومی',
    ]);

    $first = Address::query()->where('is_default', true)->firstOrFail();

    $response = $this->deleteJson("/api/v1/account/addresses/{$first->id}")->assertOk();

    // مشتری بی‌آدرسِ پیش‌فرض نمی‌ماند، وگرنه صفحه پرداخت هر بار انتخاب
    // می‌خواست.
    expect($response->json('data.addresses'))->toHaveCount(1)
        ->and($response->json('data.addresses.0.is_default'))->toBeTrue();
});

it('answers 404 for an address belonging to someone else', function (): void {
    $stranger = Customer::factory()->create();
    $theirs = Address::query()->create([
        'customer_id' => $stranger->id,
        'province' => 'فارس',
        'city' => 'شیراز',
        'address' => 'آدرس شخص دیگر',
    ]);

    // «اجازه نداری» تأیید می‌کرد که آن ردیف وجود دارد.
    $this->putJson("/api/v1/account/addresses/{$theirs->id}", [
        'province' => 'x', 'city' => 'y', 'address' => 'z',
    ])->assertNotFound();

    $this->deleteJson("/api/v1/account/addresses/{$theirs->id}")->assertNotFound();
});

it('refuses an address without the parts a courier needs', function (): void {
    $this->postJson('/api/v1/account/addresses', ['city' => 'تهران'])
        ->assertStatus(422);
});

/* ─── پروفایل ────────────────────────────────────────────────────── */

it('sends the profile with the invoice details', function (): void {
    $payload = $this->getJson('/api/v1/account/profile')->assertOk()->json('data.profile');

    expect($payload)->toHaveKeys([
        'name', 'mobile', 'group_name', 'invoice_name', 'national_id', 'economic_code',
    ]);
});

it('saves the invoice name and the national id', function (): void {
    $this->putJson('/api/v1/account/profile', [
        'invoice_name' => 'درمانگاه نمونه',
        'national_id' => '14001234567',
    ])->assertOk();

    expect($this->customer->fresh()->invoice_name)->toBe('درمانگاه نمونه');
});

it('never lets a customer change their own group', function (): void {
    /*
     | گروه قیمت را تعیین می‌کند. اگر مشتری بتواند گروهش را عوض کند،
     | قیمت گروه بالاتر را به خودش می‌دهد.
     */
    $before = $this->customer->group_id;

    $this->putJson('/api/v1/account/profile', [
        'group_id' => 999,
        'credit_rate_bp' => 9_000,
    ])->assertOk();

    $fresh = $this->customer->fresh();

    expect($fresh->group_id)->toBe($before)
        ->and($fresh->credit_rate_bp)->toBe(500);
});

/* ─── کیف اعتبار ─────────────────────────────────────────────────── */

it('counts only spendable credit in the balance', function (): void {
    // اعتبار دستی حذف شده؛ منبع «خرید» باید به یک ردیف سفارش واقعی وصل
    // باشد (CHECK: credit_entries_purchase_has_line)، پس یک سفارش
    // واقعی فقط برای همین شناسه ساخته می‌شود.
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $product = Product::factory()->create([
        'unit_id' => Unit::query()->value('id'),
        'base_price_rial' => 1_000_000,
        'status' => ProductStatus::Active,
    ]);
    StockLot::factory()->of($product)->ownedBy(Owner::factory()->core(100)->create())
        ->holding(10)->create();

    $cart = Cart::query()->create(['customer_id' => $this->customer->id, 'last_activity_at' => now()]);
    CartItem::query()->create([
        'cart_id' => $cart->id,
        'item_type' => 'product',
        'item_id' => $product->id,
        'qty' => 1,
    ]);
    $lineId = app(PlaceOrder::class)($cart, $this->customer)->lines->first()->id;

    $this->customer->creditEntries()->createMany([
        ['status' => 'available', 'source' => 'purchase', 'order_line_id' => $lineId, 'amount_rial' => 300_000],
        ['status' => 'available', 'source' => 'purchase', 'order_line_id' => $lineId, 'amount_rial' => 200_000],
        // در انتظار هنوز باز نشده، و برگشتی و منقضی ارزشی ندارند.
        ['status' => 'pending', 'source' => 'purchase', 'order_line_id' => $lineId, 'amount_rial' => 150_000],
        ['status' => 'reversed', 'source' => 'purchase', 'order_line_id' => $lineId, 'amount_rial' => 900_000],
        ['status' => 'expired', 'source' => 'purchase', 'order_line_id' => $lineId, 'amount_rial' => 800_000],
    ]);

    $payload = $this->getJson('/api/v1/account/credit')->assertOk()->json('data');

    expect($payload['available_rial'])->toBe(500_000)
        ->and($payload['pending_rial'])->toBe(150_000)
        ->and($payload['entries'])->toHaveCount(5);
});

it('shows an empty wallet as zero, not as an error', function (): void {
    $payload = $this->getJson('/api/v1/account/credit')->assertOk()->json('data');

    expect($payload['available_rial'])->toBe(0)
        ->and($payload['entries'])->toBe([]);
});

/* ─── داشبورد ────────────────────────────────────────────────────── */

it('sends the dashboard numbers', function (): void {
    $summary = $this->getJson('/api/v1/account/dashboard')->assertOk()->json('data.summary');

    expect($summary)->toHaveKeys([
        'awaiting_payment', 'overdue', 'in_progress',
        'credit_available_rial', 'credit_pending_rial',
    ]);
});

/* ─── دسترسی ─────────────────────────────────────────────────────── */

it('keeps the customer panel away from a staff account', function (): void {
    // کارمند مشتری نیست و کیف اعتبار ندارد.
    Sanctum::actingAs(User::factory()->staff()->create());

    $this->getJson('/api/v1/account/credit')->assertForbidden();
});

it('needs a session at all', function (): void {
    $this->app['auth']->forgetGuards();

    $this->getJson('/api/v1/account/credit')->assertUnauthorized();
});

it('answers 401 to a browser navigation with no session, not a server error', function (): void {
    /*
     | لینک فاکتور PDF در تب تازه باز می‌شود و ناوبری مرورگر هدر
     | `Accept: application/json` ندارد. لاراول برای چنین درخواستی
     | می‌خواست به مسیر `login` ریدایرکت کند که وجود ندارد، و پاسخ ۵۰۰
     | می‌شد. مشتری‌ای که نشستش تمام شده و لینک را باز می‌کند باید
     | «وارد شوید» ببیند، نه «خطای سرور».
     */
    $this->app['auth']->forgetGuards();

    $response = $this->get('/api/v1/account/credit', ['Accept' => 'text/html']);

    $response->assertStatus(401);

    expect($response->json('code'))->toBe(ErrorCode::UNAUTHENTICATED);
});
