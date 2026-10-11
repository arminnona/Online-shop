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
use App\Models\Payment;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

use function Tests\Feature\Ordering\makeChequeOrder;
use function Tests\Feature\Ordering\payTestOrderInFull;
use function Tests\Feature\Ordering\placeTestOrder;
use function Tests\Feature\Ordering\setShipBeforeCheque;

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
    payTestOrderInFull($this->order);

    $order = ($this->moveTo)(
        OrderStage::Picking,
        OrderStage::Packing,
        OrderStage::Shipped,
        OrderStage::Delivered,
        OrderStage::Closed,
    );

    expect($order->stage)->toBe(OrderStage::Closed)
        // خط زمانی: ثبت + بررسی پرداخت + تأیید خودکار + پنج گذار دستی
        ->and($order->stageChanges()->count())->toBe(8);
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

    payTestOrderInFull($this->order);

    ($this->moveTo)(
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
    // اعتبار فقط با پرداخت کامل ساخته می‌شود؛ سفارش پرداخت‌نشده چیزی برای
    // برگرداندن ندارد.
    expect(CreditEntry::query()->count())->toBe(0);

    payTestOrderInFull($this->order);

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
    payTestOrderInFull($this->order);

    $order = ($this->moveTo)(
        OrderStage::Picking,
        OrderStage::Packing,
        OrderStage::Shipped,
    );

    // پس از ارسال، برگشت کالا «مرجوعی» است نه لغو.
    expect(fn () => ($this->advance)($order, OrderStage::Cancelled, note: 'دیر شد'))
        ->toThrow(ApiException::class);
});

it('makes the earned credit spendable when the order closes', function (): void {
    payTestOrderInFull($this->order);

    ($this->moveTo)(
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
    payTestOrderInFull($this->order);

    ($this->advance)($this->order->fresh(), OrderStage::Picking, note: 'تماس گرفتم', userId: null);

    $last = $this->order->stageChanges()->get()->last();

    expect($last->from_stage)->toBe(OrderStage::Confirmed)
        ->and($last->to_stage)->toBe(OrderStage::Picking)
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
    $this->order = makeChequeOrder($this->order);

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
    $this->order = makeChequeOrder($this->order);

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
    $this->order = makeChequeOrder($this->order);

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
    $this->order->group->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);
    setShipBeforeCheque($this->order, false);

    $payment = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => $this->order->fresh()->total_rial,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->reviewPayment->approve($payment);

    $order = ($this->moveTo)(OrderStage::Picking, OrderStage::Packing);

    try {
        ($this->advance)($order, OrderStage::Shipped, note: 'ارسال');
        $this->fail('ارسال با چک نقدنشده نباید ممکن باشد.');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe(ErrorCode::CHEQUE_NOT_ALLOWED);
    }
});

it('lets an allowed group ship on an uncleared cheque, but only on purpose', function (): void {
    $this->order->group->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);
    setShipBeforeCheque($this->order, true);

    $payment = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => $this->order->fresh()->total_rial,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->reviewPayment->approve($payment);

    $order = ($this->moveTo)(OrderStage::Picking, OrderStage::Packing);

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
    payTestOrderInFull($this->order);

    ($this->moveTo)(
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
    $this->order = makeChequeOrder($this->order);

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
    $this->order = makeChequeOrder($this->order);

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

it('refuses a payment on a fully paid confirmed order instead of pulling it back to review', function (): void {
    $order = payTestOrderInFull($this->order);

    // بدهی صفر است؛ پرداخت اضافه ثبت نمی‌شود و سفارش هم عقب نمی‌رود.
    expect(fn () => ($this->recordPayment)($order, PaymentMethod::Receipt, ['amount_rial' => 1_000_000]))
        ->toThrow(ApiException::class);

    expect($order->fresh()->stage)->toBe(OrderStage::Confirmed);
});

it('does not pull a confirmed order back into payment review after a cheque bounced', function (): void {
    $this->order->group->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);

    $cheque = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => $this->order->fresh()->total_rial,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->reviewPayment->approve($cheque);
    ($this->updateCheque)($cheque->fresh(), ChequeStatus::Deposited);
    ($this->updateCheque)($cheque->fresh(), ChequeStatus::Bounced);

    // بدهی برگشته و پرداخت تازه پذیرفته می‌شود، ولی سفارش تأییدشده
    // به بررسی پرداخت برنمی‌گردد.
    $order = $this->order->fresh();
    expect($order->outstandingRial())->toBe($order->total_rial);

    ($this->recordPayment)($order, PaymentMethod::Receipt, ['amount_rial' => 1_000_000]);

    expect($order->fresh()->stage)->toBe(OrderStage::Confirmed);
});

/*
|--------------------------------------------------------------------------
| سخت‌سازی پرداخت و لغو
|--------------------------------------------------------------------------
*/

it('gives back the credit that was spent on a cancelled order', function (): void {
    CreditEntry::query()->create([
        'customer_id' => $this->order->customer_id,
        'order_line_id' => $this->order->lines->first()->id,
        'source' => 'purchase',
        'status' => 'available',
        'amount_rial' => 3_000_000,
    ]);

    $payment = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Credit, ['amount_rial' => 2_000_000]);

    $available = fn (): int => (int) CreditEntry::query()
        ->where('customer_id', $this->order->customer_id)
        ->where('status', CreditStatus::Available)
        ->sum('amount_rial');

    expect($available())->toBe(1_000_000);

    ($this->advance)($this->order->fresh(), OrderStage::Cancelled, note: 'مشتری منصرف شد');

    $refund = CreditEntry::query()->where('source', 'refund')->sole();

    expect($refund->amount_rial)->toBe(2_000_000)
        ->and($refund->status)->toBe(CreditStatus::Available)
        ->and($refund->order_id)->toBe($this->order->id)
        ->and($available())->toBe(3_000_000)
        // پرداخت اعتباری، «در انتظار استرداد بیرونی» نیست.
        ->and($payment->fresh()->note ?? '')->not->toContain('استرداد');
});

it('rejects pending payments when the order is cancelled', function (): void {
    $payment = ($this->recordPayment)($this->order, PaymentMethod::Receipt, ['amount_rial' => 1_000_000]);

    ($this->advance)($this->order->fresh(), OrderStage::Cancelled, note: 'لغو شد');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Rejected)
        ->and($payment->fresh()->reject_reason)->not->toBeEmpty()
        ->and($this->order->fresh()->paid_rial)->toBe(0);
});

it('refuses to approve a pending payment of a cancelled order', function (): void {
    $payment = ($this->recordPayment)($this->order, PaymentMethod::Receipt, ['amount_rial' => 1_000_000]);

    // سفارش بیرون از مسیر عادی لغو می‌شود تا فیش در انتظار بماند.
    $this->order->fresh()->update(['stage' => OrderStage::Cancelled]);

    expect(fn () => $this->reviewPayment->approve($payment->fresh()))->toThrow(ApiException::class);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($this->order->fresh()->paid_rial)->toBe(0);
});

it('refuses an approval that would push the paid total over the order total', function (): void {
    $total = $this->order->total_rial;

    $make = fn (int $amount) => Payment::query()->create([
        'order_id' => $this->order->id,
        'method' => PaymentMethod::Receipt,
        'status' => PaymentStatus::Pending,
        'amount_rial' => $amount,
    ]);

    $first = $make($total - 1_000_000);
    $second = $make(2_000_000);

    $this->reviewPayment->approve($first);

    try {
        $this->reviewPayment->approve($second);
        $this->fail('تأیید نباید از مبلغ سفارش بگذرد.');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe(ErrorCode::PAYMENT_AMOUNT_MISMATCH);
    }

    expect($this->order->fresh()->paid_rial)->toBe($total - 1_000_000)
        ->and($second->fresh()->status)->toBe(PaymentStatus::Pending);
});

it('counts pending payments in what is still payable', function (): void {
    $total = $this->order->total_rial;

    ($this->recordPayment)($this->order, PaymentMethod::Receipt, ['amount_rial' => $total]);

    // کل بدهی را یک فیش در انتظار پوشانده؛ فیش دوم از بدهی بیشتر می‌شود.
    expect(fn () => ($this->recordPayment)($this->order->fresh(), PaymentMethod::Receipt, ['amount_rial' => 1]))
        ->toThrow(ApiException::class);

    expect($this->order->fresh()->payableRial())->toBe(0);
});

it('blocks shipping when a cheque bounced after the order was confirmed', function (): void {
    $this->order->group->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);
    setShipBeforeCheque($this->order, true);

    $cheque = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => $this->order->fresh()->total_rial,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->reviewPayment->approve($cheque);

    ($this->moveTo)(OrderStage::Picking, OrderStage::Packing);

    ($this->updateCheque)($cheque->fresh(), ChequeStatus::Deposited);
    ($this->updateCheque)($cheque->fresh(), ChequeStatus::Bounced);

    try {
        ($this->advance)($this->order->fresh(), OrderStage::Shipped, note: 'ارسال', allowUnclearedCheque: true);
        $this->fail('ارسال با بدهی بازگشتی نباید ممکن باشد.');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe(ErrorCode::CONFLICT);
    }

    expect($this->order->fresh()->stage)->toBe(OrderStage::Packing);
});

it('blocks closing while a cheque is uncleared and keeps the credit pending', function (): void {
    $this->order->group->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);
    setShipBeforeCheque($this->order, true);

    $cheque = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => $this->order->fresh()->total_rial,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->reviewPayment->approve($cheque);

    ($this->moveTo)(OrderStage::Picking, OrderStage::Packing);
    ($this->advance)($this->order->fresh(), OrderStage::Shipped, note: 'ارسال', allowUnclearedCheque: true);
    ($this->moveTo)(OrderStage::Delivered);

    try {
        ($this->advance)($this->order->fresh(), OrderStage::Closed, note: 'بستن');
        $this->fail('بستن با چک نقدنشده نباید ممکن باشد.');
    } catch (ApiException $exception) {
        expect($exception->errorCode)->toBe(ErrorCode::CHEQUE_NOT_ALLOWED);
    }

    expect(CreditEntry::query()->firstOrFail()->status)->toBe(CreditStatus::Pending);

    ($this->updateCheque)($cheque->fresh(), ChequeStatus::Deposited);
    ($this->updateCheque)($cheque->fresh(), ChequeStatus::Cleared);

    ($this->advance)($this->order->fresh(), OrderStage::Closed, note: 'بستن');

    expect(CreditEntry::query()->firstOrFail()->status)->toBe(CreditStatus::Available);
});

it('blocks closing when a cheque bounced after delivery', function (): void {
    $this->order->group->update(['allow_cheque' => true]);
    $this->order = makeChequeOrder($this->order);
    setShipBeforeCheque($this->order, true);

    $cheque = ($this->recordPayment)($this->order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => $this->order->fresh()->total_rial,
        'cheque_number' => '1',
        'cheque_due_date' => now()->addMonth()->toDateString(),
    ]);
    $this->reviewPayment->approve($cheque);

    ($this->moveTo)(OrderStage::Picking, OrderStage::Packing);
    ($this->advance)($this->order->fresh(), OrderStage::Shipped, note: 'ارسال', allowUnclearedCheque: true);
    ($this->moveTo)(OrderStage::Delivered);

    ($this->updateCheque)($cheque->fresh(), ChequeStatus::Deposited);
    ($this->updateCheque)($cheque->fresh(), ChequeStatus::Bounced);

    expect(fn () => ($this->advance)($this->order->fresh(), OrderStage::Closed, note: 'بستن'))
        ->toThrow(ApiException::class);

    // چک برگشت خورد: پرداخت کامل نیست، سود پس گرفته شد و اعتبار «در
    // انتظار» هم برگشت (پیش‌تر در انتظار می‌ماند).
    expect(CreditEntry::query()->firstOrFail()->status)->toBe(CreditStatus::Reversed)
        ->and($this->order->fresh()->profit_recognized_at)->toBeNull();
});
