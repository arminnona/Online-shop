<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Ledger\OwnerBalance;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\PlaceOrder;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\OrderLineOwnerShare;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

/**
 * ریز فاکتور، سود و کارمزد یک شریک — خواسته کاربر، ۱۴۰۵/۰۷/۱۳: جزئیات
 * بیشتر از ردیف تجمیعی گزارش «سود و کارمزد شرکا».
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    $unit = Unit::query()->firstOrFail();
    $customer = Customer::factory()->create(['credit_rate_bp' => 0]);

    $product = Product::factory()->create(['unit_id' => $unit->id, 'base_price_rial' => 1_000_000]);

    $this->owner = Owner::factory()->core(100)->create();

    $this->lot = StockLot::factory()->of($product)->ownedBy($this->owner)
        ->holding(50)->create(['unit_cost_rial' => 600_000]);

    $cart = Cart::query()->create(['customer_id' => $customer->id, 'last_activity_at' => now()]);
    CartItem::query()->create([
        'cart_id' => $cart->id,
        'item_type' => $product->getMorphClass(),
        'item_id' => $product->id,
        'qty' => 5,
    ]);

    $order = app(PlaceOrder::class)($cart, $customer);

    $advance = app(AdvanceStage::class);
    $advance($order, OrderStage::PaymentReview);

    $payment = app(RecordPayment::class)(
        $order->fresh(),
        PaymentMethod::Receipt,
        ['amount_rial' => $order->fresh()->total_rial],
    );
    app(ReviewPayment::class)->approve($payment);

    $this->order = $order->fresh();

    $staff = User::factory()->create(['type' => 'staff']);
    $staff->assignRole(Role::findOrCreate(Roles::ACCOUNTANT));
    Sanctum::actingAs($staff);
});

it('lists the invoice that sold this owner stock, with its profit and commission', function (): void {
    $response = $this->getJson("/api/v1/admin/reports/partner-profit/{$this->owner->id}")
        ->assertOk();

    $data = $response->json('data');

    expect($data['owner']['id'])->toBe($this->owner->id)
        ->and($data['invoices'])->toHaveCount(1)
        ->and($data['invoices'][0]['order_number'])->toBe($this->order->number)
        ->and($data['invoices'][0]['qty'])->toBe(5);

    // سود کل ردیف فاکتور باید با مجموع «ثبت‌شده» در دفتر هر مالک یکی باشد.
    $share = OrderLineOwnerShare::query()
        ->where('owner_id', $this->owner->id)
        ->sole();

    expect($data['invoices'][0]['profit_rial'])->toBe($share->profit_rial)
        ->and($data['invoices'][0]['final_profit_rial'])->toBe($share->final_profit_rial)
        ->and($data['totals']['final_profit_rial'])->toBe($share->final_profit_rial)
        ->and($data['totals']['invoice_count'])->toBe(1);
});

it('shows the stock still remaining with this owner', function (): void {
    $response = $this->getJson("/api/v1/admin/reports/partner-profit/{$this->owner->id}")
        ->assertOk();

    $remaining = $response->json('data.remaining_stock');

    expect($remaining)->toHaveCount(1)
        ->and($remaining[0]['on_hand'])->toBe($this->lot->refresh()->qty_on_hand);
});

it('matches the balance from OwnerBalance — earned minus settled', function (): void {
    $response = $this->getJson("/api/v1/admin/reports/partner-profit/{$this->owner->id}")
        ->assertOk();

    $balance = OwnerBalance::of($this->owner->id);

    expect($response->json('data.balance'))->toBe($balance);
});

it('blocks a staff member without reports.finance', function (): void {
    $staff = User::factory()->create(['type' => 'staff']);
    $staff->assignRole(Role::query()->where('name', Roles::SHIPPING_CLERK)->firstOrFail());
    Sanctum::actingAs($staff);

    $this->getJson("/api/v1/admin/reports/partner-profit/{$this->owner->id}")
        ->assertForbidden();
});
