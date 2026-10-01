<?php

declare(strict_types=1);

use App\Domain\Inventory\StockMovementType;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\CreditStatus;
use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Domain\Payments\UpdateChequeStatus;
use App\Exceptions\ApiException;
use App\Models\CreditEntry;
use App\Models\Order;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * مراحل سفارش، لغو، معوق، و پرداخت‌ها.
 *
 * @see docs/SPEC.md بخش ۱۳ و ۱۴
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->advance = app(AdvanceStage::class);
    $this->recordPayment = app(RecordPayment::class);
    $this->reviewPayment = app(ReviewPayment::class);
    $this->updateCheque = app(UpdateChequeStatus::class);

    /** @var array{order: Order, lot: StockLot} $placed */
    $placed = placeTestOrder();

    $this->order = $placed['order'];
    $this->lot = $placed['lot'];

    // بردن سفارش تا یک مرحله مشخص، بی تکرار در هر تست.
    $this->moveTo = function (OrderStage ...$stages): Order {
        $order = $this->order;

        foreach ($stages as $stage) {
            $order = ($this->advance)($order, $stage, note: 'آزمون');
        }

        return $order;
    };
});

it('walks an order through the happy path', function (): void {
    $order = ($this->moveTo)(
        OrderStage::Confirmed,
        OrderStage::Picking,
        OrderStage::Packing,
        OrderStage::Shipped,
        OrderStage::Delivered,
        OrderStage::Closed,
    );

    expect($order->stage)->toBe(OrderStage::Closed)
        // خط زمانی: ثبت + شش گذار
        ->and($order->stageChanges()->count())->toBe(7);
});

it('refuses a stage that is not next', function (): void {
    try {
        ($this->advance)($this->order, OrderStage::Delivered, note: 'آزمون');
        $this->fail('گذار غیرمجاز باید رد شود.');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe(ErrorCode::CONFLICT)
            ->and($exception->getMessage())->toContain('تحویل‌شده');
    }

    expect($this->order->fresh()->stage)->toBe(OrderStage::AwaitingPayment);
});

it('turns the reservation into a real outflow on shipping', function (): void {
    /*
     | تا این لحظه کالا در انبار بود و فقط کنار گذاشته شده بود. ارسال
     | هم موجودی را کم می‌کند و هم رزرو را آزاد.
     */
    expect($this->lot->fresh()->qty_on_hand)->toBe(20)
        ->and($this->lot->fresh()->qty_reserved)->toBe(5);

    ($this->moveTo)(
        OrderStage::Confirmed,
        OrderStage::Picking,
        OrderStage::Packing,
        OrderStage::Shipped,
    );

    $lot = $this->lot->fresh();

    expect($lot->qty_on_hand)->toBe(15)
        ->and($lot->qty_reserved)->toBe(0);

    // یک حرکت، نه دو: دلیلش در StockMovementType نوشته شده.
    $ship = StockMovement::query()->where('type', StockMovementType::Ship)->get();

    expect($ship)->toHaveCount(1)
        ->and($ship->first()->qty)->toBe(-5);
});

it('releases the reservation and reverses the credit on cancel', function (): void {
    expect(CreditEntry::query()->where('status', CreditStatus::Pending)->count())->toBe(1);

    ($this->advance)($this->order, OrderStage::Cancelled, note: 'مشتری منصرف شد');

    $lot = $this->lot->fresh();

    // کالا به انبار برمی‌گردد، بی اینکه موجودی عوض شود.
    expect($lot->qty_on_hand)->toBe(20)
        ->and($lot->qty_reserved)->toBe(0);

    $order = $this->order->fresh();

    expect($order->stage)->toBe(OrderStage::Cancelled)
        ->and($order->cancel_reason)->toBe('مشتری منصرف شد')
        ->and($order->cancelled_at)->not->toBeNull();

    // ردیف اعتبار حذف نمی‌شود، وضعیتش عوض می‌شود: دفتر فقط-درج است.
    expect(CreditEntry::query()->where('status', CreditStatus::Reversed)->count())->toBe(1)
        ->and(CreditEntry::query()->count())->toBe(1);
});

it('refuses to cancel without a reason', function (): void {
    expect(fn () => ($this->advance)($this->order, OrderStage::Cancelled))
        ->toThrow(ApiException::class);

    expect($this->order->fresh()->stage)->toBe(OrderStage::AwaitingPayment);
});

it('will not cancel an order that already shipped', function (): void {
    $order = ($this->moveTo)(
        OrderStage::Confirmed,
        OrderStage::Picking,
        OrderStage::Packing,
        OrderStage::Shipped,
    );

    // پس از ارسال، برگشت کالا «مرجوعی» است نه لغو.
    expect(fn () => ($this->advance)($order, OrderStage::Cancelled, note: 'دیر شد'))
        ->toThrow(ApiException::class);
});

it('makes the earned credit spendable when the order closes', function (): void {
    ($this->moveTo)(
        OrderStage::Confirmed,
        OrderStage::Picking,
        OrderStage::Packing,
        OrderStage::Shipped,
        OrderStage::Delivered,
        OrderStage::Closed,
    );

    $entry = CreditEntry::query()->firstOrFail();

    expect($entry->status)->toBe(CreditStatus::Available)
        ->and($entry->status->isSpendable())->toBeTrue();
});

it('records the timeline with who did what', function (): void {
    ($this->advance)($this->order, OrderStage::Confirmed, note: 'تماس گرفتم', userId: null);

    $last = $this->order->stageChanges()->get()->last();

    expect($last->from_stage)->toBe(OrderStage::AwaitingPayment)
        ->and($last->to_stage)->toBe(OrderStage::Confirmed)
        ->and($last->note)->toBe('تماس گرفتم')
        // کاربر خالی یعنی خود سامانه.
        ->and($last->user_id)->toBeNull();
});

/*
|--------------------------------------------------------------------------
| پرداخت
|--------------------------------------------------------------------------
*/

it('records a payment as pending and does not count it as money yet', function (): void {
    // فیشی که هنوز دیده نشده، پول نیست.
    $payment = ($this->recordPayment)($this->order, PaymentMethod::Receipt, [
        'amount_rial' => 5_000_000,
        'reference' => '123456',
    ]);

    expect($payment->status)->toBe(PaymentStatus::Pending)
        ->and($this->order->fresh()->paid_rial)->toBe(0)
        // سفارش به صف بررسی حسابدار می‌رود.
        ->and($this->order->fresh()->stage)->toBe(OrderStage::PaymentReview);
});

it('counts an approved payment towards the order', function (): void {
    $payment = ($this->recordPayment)($this->order, PaymentMethod::Receipt, [
        'amount_rial' => 3_000_000,
    ]);

    $this->reviewPayment->approve($payment);

    $order = $this->order->fresh();

    expect($order->paid_rial)->toBe(3_000_000)
        ->and($order->outstandingRial())->toBe($order->total_rial - 3_000_000);
});

it('takes a rejected payment back out of the total', function (): void {
    $first = ($this->recordPayment)($this->order, PaymentMethod::Receipt, ['amount_rial' => 1_000_000]);
    $second = ($this->recordPayment)($this->order, PaymentMethod::Receipt, ['amount_rial' => 2_000_000]);

    $this->reviewPayment->approve($first);
    $this->reviewPayment->approve($second);

    expect($this->order->fresh()->paid_rial)->toBe(3_000_000);

    // رد کردن یکی از آن دو — جمع از صفر دوباره حساب می‌شود.
    $third = ($this->recordPayment)($this->order, PaymentMethod::Receipt, ['amount_rial' => 500_000]);
    $this->reviewPayment->reject($third, 'فیش ناخوانا بود');

    expect($this->order->fresh()->paid_rial)->toBe(3_000_000);
});

it('refuses to review the same payment twice', function (): void {
    $payment = ($this->recordPayment)($this->order, PaymentMethod::Receipt, ['amount_rial' => 1_000_000]);

    $this->reviewPayment->approve($payment);

    // تغییر نظر با پرداخت تازه انجام می‌شود، نه با عوض کردن تصمیم گذشته.
    expect(fn () => $this->reviewPayment->reject($payment->fresh(), 'پشیمان شدم'))
        ->toThrow(ApiException::class);
});

it('refuses to reject a payment without a reason', function (): void {
    $payment = ($this->recordPayment)($this->order, PaymentMethod::Receipt, ['amount_rial' => 1_000_000]);

    expect(fn () => $this->reviewPayment->reject($payment, '  '))
        ->toThrow(ApiException::class);
});

it('keeps cheques away from a group that may not use them', function (): void {
    // گروه عمومی به‌صورت پیش‌فرض اجازه چک ندارد (SPEC بخش ۲).
    expect(fn () => ($this->recordPayment)($this->order, PaymentMethod::Cheque, [
        'amount_rial' => 5_000_000,
        'cheque_number' => '123',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]))->toThrow(ApiException::class);
});

it('refuses a payment on a cancelled order', function (): void {
    ($this->advance)($this->order, OrderStage::Cancelled, note: 'لغو شد');

    expect(fn () => ($this->recordPayment)($this->order->fresh(), PaymentMethod::Receipt, [
        'amount_rial' => 1_000_000,
    ]))->toThrow(ApiException::class);
});

/*
|--------------------------------------------------------------------------
| چک
|--------------------------------------------------------------------------
*/

it('separates approving a cheque from the cheque clearing', function (): void {
    $this->order->group->update(['allow_cheque' => true]);

    $payment = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => 5_000_000,
        'cheque_number' => '987654',
        'cheque_sayad_id' => '1234567890123456',
        'cheque_bank' => 'ملت',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);

    expect($payment->cheque_status)->toBe(ChequeStatus::Received);

    $this->reviewPayment->approve($payment);

    // تأیید پرداخت یعنی حسابدار چک را پذیرفته — ولی چک هنوز نقد نشده.
    expect($payment->fresh()->isUnclearedCheque())->toBeTrue()
        ->and($this->order->fresh()->hasUnclearedCheque())->toBeTrue();

    ($this->updateCheque)($payment->fresh(), ChequeStatus::Deposited);
    ($this->updateCheque)($payment->fresh(), ChequeStatus::Cleared);

    expect($payment->fresh()->isUnclearedCheque())->toBeFalse();
});

it('takes a bounced cheque back out of the paid total', function (): void {
    $this->order->group->update(['allow_cheque' => true]);

    $payment = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => 5_000_000,
        'cheque_number' => '987654',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);

    $this->reviewPayment->approve($payment);

    expect($this->order->fresh()->paid_rial)->toBe(5_000_000);

    ($this->updateCheque)($payment->fresh(), ChequeStatus::Deposited);
    ($this->updateCheque)($payment->fresh(), ChequeStatus::Bounced);

    // برگشتی تعهدی نیست و جمع اصلاح می‌شود.
    expect($this->order->fresh()->paid_rial)->toBe(0)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Rejected)
        ->and($payment->fresh()->reject_reason)->toContain('برگشت');
});

it('refuses a cheque status that skips a step', function (): void {
    $this->order->group->update(['allow_cheque' => true]);

    $payment = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => 5_000_000,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);

    // دریافت‌شده مستقیم پاس نمی‌شود؛ اول باید به بانک برود.
    expect(fn () => ($this->updateCheque)($payment, ChequeStatus::Cleared))
        ->toThrow(ApiException::class);
});

it('blocks shipping when a cheque has not cleared', function (): void {
    $this->order->group->update(['allow_cheque' => true, 'ship_before_cheque_clears' => false]);

    $payment = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => 5_000_000,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->reviewPayment->approve($payment);

    $order = ($this->moveTo)(OrderStage::Confirmed, OrderStage::Picking, OrderStage::Packing);

    try {
        ($this->advance)($order, OrderStage::Shipped, note: 'ارسال');
        $this->fail('ارسال با چک نقدنشده نباید ممکن باشد.');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe(ErrorCode::CHEQUE_NOT_ALLOWED);
    }
});

it('lets an allowed group ship on an uncleared cheque, but only on purpose', function (): void {
    $this->order->group->update(['allow_cheque' => true, 'ship_before_cheque_clears' => true]);

    $payment = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => 5_000_000,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->reviewPayment->approve($payment);

    $order = ($this->moveTo)(OrderStage::Confirmed, OrderStage::Picking, OrderStage::Packing);

    // بدون تأیید صریح رد می‌شود — یک کلیک ناخواسته کالا را بی پول
    // بیرون نمی‌فرستد.
    try {
        ($this->advance)($order, OrderStage::Shipped, note: 'ارسال');
        $this->fail('بدون تأیید صریح نباید ارسال شود.');
    } catch (ApiException $exception) {
        expect($exception->meta['needs_confirmation'])->toBeTrue();
    }

    $shipped = ($this->advance)(
        $order->fresh(),
        OrderStage::Shipped,
        note: 'ارسال با تأیید',
        allowUnclearedCheque: true,
    );

    expect($shipped->stage)->toBe(OrderStage::Shipped);
});

/*
|--------------------------------------------------------------------------
| معوق
|--------------------------------------------------------------------------
*/

it('labels an order overdue once its deadline passes unpaid', function (): void {
    expect($this->order->isOverdue())->toBeFalse();

    $this->order->update(['payment_due_at' => now()->subHour()]);

    expect($this->order->fresh()->isOverdue())->toBeTrue()
        // قاعده در SQL باید همان جواب را بدهد.
        ->and(Order::query()->overdue()->count())->toBe(1);
});

it('stops calling an order overdue once it is paid', function (): void {
    $this->order->update(['payment_due_at' => now()->subHour()]);

    $payment = ($this->recordPayment)($this->order, PaymentMethod::Receipt, [
        'amount_rial' => $this->order->total_rial,
    ]);
    $this->reviewPayment->approve($payment);

    expect($this->order->fresh()->isOverdue())->toBeFalse()
        ->and(Order::query()->overdue()->count())->toBe(0);
});

it('never calls a shipped order overdue', function (): void {
    // پولش را گرفته‌ایم یا ریسکش را پذیرفته‌ایم؛ معوق بی‌معنی است.
    ($this->moveTo)(
        OrderStage::Confirmed,
        OrderStage::Picking,
        OrderStage::Packing,
        OrderStage::Shipped,
    );

    $this->order->fresh()->update(['payment_due_at' => now()->subDay()]);

    expect($this->order->fresh()->isOverdue())->toBeFalse()
        ->and(Order::query()->overdue()->count())->toBe(0);
});

it('reminds about an overdue order once, not on every run', function (): void {
    $this->order->update(['payment_due_at' => now()->subHour()]);

    $this->artisan('shop:notify-overdue')->assertSuccessful();

    expect($this->order->fresh()->overdue_notified_at)->not->toBeNull();

    $firstRun = $this->order->fresh()->overdue_notified_at;

    $this->artisan('shop:notify-overdue')->assertSuccessful();

    // اجرای دوم پیامک تازه نمی‌فرستد.
    expect($this->order->fresh()->overdue_notified_at->toIso8601String())
        ->toBe($firstRun->toIso8601String());
});

it('reminds about a cheque ten days before it falls due', function (): void {
    $this->order->group->update(['allow_cheque' => true]);

    $payment = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => 5_000_000,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addDays(5)->toDateString(),
    ]);
    $this->reviewPayment->approve($payment);

    $this->artisan('shop:remind-cheques')->assertSuccessful();

    expect($payment->fresh()->cheque_reminded_at)->not->toBeNull();

    // و یک بار، نه هر روز تا سررسید.
    $first = $payment->fresh()->cheque_reminded_at;
    $this->artisan('shop:remind-cheques')->assertSuccessful();

    expect($payment->fresh()->cheque_reminded_at->toIso8601String())
        ->toBe($first->toIso8601String());
});

it('leaves a far-off cheque alone', function (): void {
    $this->order->group->update(['allow_cheque' => true]);

    $payment = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => 5_000_000,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonths(3)->toDateString(),
    ]);
    $this->reviewPayment->approve($payment);

    $this->artisan('shop:remind-cheques')->assertSuccessful();

    expect($payment->fresh()->cheque_reminded_at)->toBeNull();
});

it('flags approved payments for refund when the order is cancelled', function (): void {
    $payment = ($this->recordPayment)($this->order, PaymentMethod::Receipt, ['amount_rial' => 1_000_000]);
    $this->reviewPayment->approve($payment);

    ($this->advance)($this->order->fresh(), OrderStage::Cancelled, note: 'مشتری منصرف شد');

    // وضعیت «تأییدشده» دست‌نخورده می‌ماند: پول آمده بود، و آن یک
    // واقعیت گذشته است.
    expect($payment->fresh()->status)->toBe(PaymentStatus::Approved)
        ->and($payment->fresh()->note)->toContain('استرداد');
});

it('does not pull a confirmed order back into payment review', function (): void {
    $order = ($this->moveTo)(OrderStage::Confirmed);

    ($this->recordPayment)($order, PaymentMethod::Receipt, ['amount_rial' => 1_000_000]);

    // کارمندی که روی سفارش تأییدشده پرداخت دوم ثبت می‌کند نباید سفارش
    // را عقب بکشد.
    expect($order->fresh()->stage)->toBe(OrderStage::Confirmed);
});
