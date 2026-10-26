<?php

declare(strict_types=1);

namespace Tests\Feature\Ordering;

use App\Domain\Catalog\ProductStatus;
use App\Domain\Ordering\PlaceOrder;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;

/**
 * شناسهٔ یک آدرس تحویل برای مشتری؛ ثبت سفارش از فروشگاه بی‌آدرس پذیرفته
 * نمی‌شود. آدرس پیش‌فرض موجود را برمی‌گرداند، وگرنه یکی می‌سازد.
 */
function deliveryAddressId(Customer $customer): int
{
    return (int) (Address::query()->where('customer_id', $customer->id)->value('id')
        ?? Address::query()->create([
            'customer_id' => $customer->id,
            'province' => 'تهران',
            'city' => 'تهران',
            'address' => 'خیابان آزمون، پلاک ۱',
            'postal_code' => '1234567890',
            'is_default' => true,
        ])->id);
}

/**
 * یک سفارش آماده، برای تست‌هایی که موضوعشان **ثبت** سفارش نیست.
 *
 * مراحل، پرداخت و معوق همه به یک سفارش موجود نیاز دارند و ساختنش در
 * هر فایل، ده خط تکراری بود. اعدادش ثابت‌اند تا تست‌ها بتوانند رویشان
 * ادعا بزنند:
 *
 *   • ۵ عدد از کالایی به قیمت ۲,۰۰۰,۰۰۰ ریال ⟵ جمع ۱۰,۰۰۰,۰۰۰
 *   • یک دسته با ۲۰ عدد موجودی و قیمت خرید ۱,۰۰۰,۰۰۰
 *   • مالک **اصلی** با سهم ۱۰۰٪ و مشتری با درصد اعتبار ۵٪ و سقف
 *     ۱۰,۰۰۰ ریال، پس سفارش اعتبار «در انتظار» می‌سازد
 *
 * @return array{order: Order, lot: StockLot, product: Product, customer: Customer, owner: Owner}
 */
function placeTestOrder(): array
{
    $customer = Customer::factory()->create(['credit_rate_bp' => 500]);

    $product = Product::factory()->create([
        'name' => 'کالای آزمون سفارش',
        'unit_id' => Unit::query()->value('id'),
        'base_price_rial' => 2_000_000,
        'status' => ProductStatus::Active,
        'credit_cap_per_unit_rial' => 10_000,
    ]);

    $owner = Owner::factory()->core(100)->create();

    $lot = StockLot::factory()->of($product)->ownedBy($owner)
        ->holding(20)->create(['unit_cost_rial' => 1_000_000]);

    $cart = Cart::query()->create([
        'customer_id' => $customer->id,
        'last_activity_at' => now(),
    ]);

    CartItem::query()->create([
        'cart_id' => $cart->id,
        'item_type' => 'product',
        'item_id' => $product->id,
        'qty' => 5,
    ]);

    $order = app(PlaceOrder::class)($cart, $customer);

    return [
        'order' => $order,
        'lot' => $lot,
        'product' => $product,
        'customer' => $customer,
        'owner' => $owner,
    ];
}

/**
 * بدهی سفارش را با یک فیش تأییدشده صفر می‌کند.
 *
 * از `AdvanceStage::Confirmed` به بعد، بدهی سفارش باید صفر باشد
 * (`AdvanceStage::assertConfirmable`) — تست‌هایی که فقط موضوعشان
 * مراحل بعدی (جمع‌آوری، ارسال، ...) است، باید اول همین را صدا بزنند.
 */
function payTestOrderInFull(Order $order): Order
{
    $payment = app(RecordPayment::class)(
        order: $order,
        method: PaymentMethod::Receipt,
        data: ['amount_rial' => $order->outstandingRial()],
        userId: null,
    );

    app(ReviewPayment::class)->approve($payment);

    return $order->fresh();
}

/**
 * سفارش موجود را «چکی» می‌کند، بی عبور از ثبت سفارش.
 *
 * برای تست‌هایی که موضوعشان چک روی سفارش است (وضعیت بانکی، ارسال،
 * بستن)، نه رزرو سقف. سهم چکی پیش‌فرض کل مبلغ و مدت ۳۶۵ روز است.
 */
function makeChequeOrder(Order $order, ?int $portion = null, int $days = 365): Order
{
    $order->update([
        'payment_mode' => 'cheque',
        'cheque_portion_rial' => $portion ?? $order->total_rial,
        'cheque_max_days' => $days,
    ]);

    return $order->fresh();
}
