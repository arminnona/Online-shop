<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\PaymentDocument;
use App\Domain\Payments\PaymentMethod;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\LoyaltyLevel;
use App\Models\Order;
use App\Models\Owner;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\deliveryAddressId;

/**
 * «رزرو کالا» و بعد «چک و تسویه»: سفارش بی‌چک ثبت (رزرو) می‌شود و چند چک و
 * سهم نقدی در مرحلهٔ بعد با یک درخواست اتمیک می‌آیند.
 */
beforeEach(function (): void {
    $this->withCredentials();
    app(Settings::class)->set('cheque.price_visibility', 'eligible');
    Storage::fake(PaymentDocument::DISK);

    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $group = CustomerGroup::factory()->allowingCheque()->create();
    $level = LoyaltyLevel::factory()->atPoints(10)->withChequeLimit(10_000_000)->create();
    $this->customer = Customer::factory()->inGroup($group)->create(['level_id' => $level->id, 'level_locked' => true]);

    $product = Product::factory()->create([
        'unit_id' => Unit::query()->value('id'),
        'status' => ProductStatus::Active,
        'base_price_rial' => 1_000_000,
        'base_cheque_price_rial' => 1_200_000,
        'base_cheque_max_days' => 60,
    ]);
    StockLot::factory()->of($product)->ownedBy(Owner::factory()->core(100)->create())->holding(50)->create();

    // ۲ عدد چکی ۶۰ روزه: ۲٫۴ میلیون، همه با چک
    $cart = Cart::query()->create(['customer_id' => $this->customer->id, 'last_activity_at' => now()]);
    $this->row = CartItem::query()->create([
        'cart_id' => $cart->id, 'item_type' => 'product', 'item_id' => $product->id, 'qty' => 2,
        'payment_type' => 'cheque', 'cheque_days' => 60,
    ]);

    Sanctum::actingAs($this->customer->user);

    $this->reserve = fn (): Order => Order::query()->findOrFail(
        $this->postJson('/api/v1/shop/checkout', ['address_id' => deliveryAddressId($this->customer)])->assertCreated()->json('data.order.id'),
    );

    $sayad = 1_000_000_000_000_000;
    $this->chequeRow = function (int $amount, int $days) use (&$sayad): array {
        return [
            'amount_rial' => $amount,
            'due_date' => now('Asia/Tehran')->addDays($days)->toDateString(),
            'sayad_id' => (string) $sayad++,
            'bank' => 'ملت',
            'image' => UploadedFile::fake()->image('cheque.jpg'),
        ];
    };

    $this->pay = fn (Order $order, array $body) => $this->post(
        "/api/v1/account/orders/{$order->id}/payments/batch",
        $body,
        ['Accept' => 'application/json'],
    );
});

it('reserves without cheques, then takes several cheques at once and moves to review', function (): void {
    $order = ($this->reserve)();

    expect($order->stage)->toBe(OrderStage::AwaitingPayment)
        ->and($order->payments()->count())->toBe(0);

    ($this->pay)($order, ['cheques' => [
        ($this->chequeRow)(1_400_000, 30),
        ($this->chequeRow)(1_000_000, 60),
    ]])->assertCreated()->assertJsonCount(2, 'data.cheque_payments');

    $payments = Payment::query()->where('order_id', $order->id)->get();

    expect($payments)->toHaveCount(2)
        ->and($payments->every(fn (Payment $p): bool => $p->method === PaymentMethod::Cheque))->toBeTrue()
        ->and($order->fresh()->stage)->toBe(OrderStage::PaymentReview);
});

it('keeps the cheque rules of the payment page', function (): void {
    $order = ($this->reserve)();

    // جمع کمتر از سهم چکی
    ($this->pay)($order, ['cheques' => [($this->chequeRow)(1_000_000, 30)]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cheques');

    // رأس دیرتر از ۶۰ روز
    ($this->pay)($order, ['cheques' => [($this->chequeRow)(2_400_000, 61)]])
        ->assertUnprocessable();

    expect(Payment::query()->count())->toBe(0);
});

it('asks for the cash side of a mixed order and saves nothing without it', function (): void {
    $this->row->update(['qty' => 10]); // بالای سقف ۱۰ میلیون: بخشی نقدی

    $order = ($this->reserve)();
    $cheques = [($this->chequeRow)($order->cheque_portion_rial, 30)];

    ($this->pay)($order, ['cheques' => $cheques])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cash');

    expect(Payment::query()->count())->toBe(0);

    ($this->pay)($order, [
        'cheques' => [($this->chequeRow)($order->cheque_portion_rial, 30)],
        'cash' => ['method' => 'receipt', 'document' => UploadedFile::fake()->image('receipt.jpg')],
    ])->assertCreated();

    expect(Payment::query()->where('order_id', $order->id)->count())->toBe(2)
        ->and($order->fresh()->cashDueRial())->toBe(0)
        ->and($order->fresh()->chequeDueRial())->toBe(0);
});

it('refuses a second cheque list once the cheques are in', function (): void {
    $order = ($this->reserve)();

    ($this->pay)($order, ['cheques' => [($this->chequeRow)(2_400_000, 30)]])->assertCreated();
    ($this->pay)($order, ['cheques' => [($this->chequeRow)(2_400_000, 30)]])->assertStatus(409);
});
