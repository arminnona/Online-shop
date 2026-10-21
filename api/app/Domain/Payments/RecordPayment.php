<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Ordering\ChequeTerms;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\SpendCredit;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\OrderStageChange;
use App\Models\Payment;
use App\Models\PaymentChequeEvent;
use App\Support\ErrorCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ثبت یک پرداخت روی یک سفارش.
 *
 * پرداخت **در انتظار بررسی** ثبت می‌شود و در مبلغ پرداخت‌شده سفارش
 * نمی‌آید: فیشی که هنوز دیده نشده پول نیست. تأییدش کار `ReviewPayment`
 * است.
 *
 * دو قاعده که در خود این کلاس‌اند و نه در کنترلر، چون مشتری و کارمند
 * هر دو پرداخت ثبت می‌کنند و قاعده نباید دو بار نوشته شود:
 *
 *   • **چک فقط برای گروه مجاز** (SPEC بخش ۲) **و فقط روی سفارش چکی**:
 *     جمع چک‌های غیررد‌شده از سهم چکی سفارش بیشتر نمی‌شود و سررسید هر
 *     چک از «تاریخ ثبت سفارش + مدت چک سفارش» جلوتر نیست (LOYALTY_PLAN فاز ۳).
 *     رزرو سقف چک موقع ثبت سفارش انجام شده، نه اینجا.
 *   • **سفارش چکی هم چک می‌گیرد هم پول نقد:** فیش، کارت‌به‌کارت و اعتبار
 *     جمعاً از «سهم نقدی + چک‌های برگشتی» بیشتر نمی‌شوند؛ سفارش چکیِ
 *     بدون سهم نقدی فقط چک می‌پذیرد (`Order::nonChequeCapRial`).
 *   • **سفارش پایانی پرداخت نمی‌پذیرد:** پرداخت روی سفارش لغوشده پولی
 *     است که باید همان لحظه برگردد.
 *   • **مبلغ از بدهی بیشتر نمی‌شود،** با احتساب فیش‌های هنوز-بررسی‌نشده
 *     (`Order::payableRial`)؛ سفارش قفل است و دو ثبت هم‌زمان هر دو
 *     نمی‌توانند کل بدهی را ببینند.
 *
 * ثبت پرداخت، سفارش را از «در انتظار پرداخت» به «بررسی پرداخت» می‌برد
 * تا در صف حسابدار دیده شود.
 *
 * **اعتبار استثناست:** مبلغش همان لحظه از دفتر اعتبار مشتری کم
 * می‌شود (`SpendCredit`) و پرداختش **تأییدشده** ثبت می‌شود، نه در
 * انتظار — سامانه همان لحظه با قطعیت کامل می‌داند مشتری چقدر اعتبار
 * دارد، برخلاف فیشی که تا دیده نشود پول نیست. همین قطعیت یعنی اگر
 * اعتبار به‌تنهایی بدهی را صفر کند، سفارش همان لحظه تأیید می‌شود
 * (`ReviewPayment::advanceIfFullyPaid`) — نه با بررسی بعدی حسابدار،
 * چون چیزی برای بررسی نمانده.
 *
 * @see docs/SPEC.md بخش ۱۴ — docs/ACCOUNTING.md بخش ۶
 */
final class RecordPayment
{
    public function __construct(
        private readonly SpendCredit $spendCredit,
        private readonly ReviewPayment $reviewPayment,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  bool  $exceed  کارمندِ دارای `orders.exceed_limits`: سررسید دورتر از مدت سفارش و رأس بیشتر خطا نیست
     */
    public function __invoke(Order $order, PaymentMethod $method, array $data, ?int $userId = null, bool $exceed = false): Payment
    {
        return DB::transaction(function () use ($order, $method, $data, $userId, $exceed): Payment {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $this->assertAcceptable($order, $method);

            $amount = (int) $data['amount_rial'];
            $isCredit = $method === PaymentMethod::Credit;

            $this->assertWithinPayable($order, $amount);
            $this->assertWithinNonChequeCap($order, $method, $amount);
            $this->assertChequeTerms($order, $method, $amount, $data, $exceed);
            $this->assertSayadUnique($method, $data);

            if ($isCredit) {
                // اعتبار کافی نبودن یا بیشتر از بدهی سفارش بودن همین‌جا
                // رد می‌شود؛ ردیف Payment ساخته نمی‌شود مگر خرج واقعاً
                // انجام شده باشد.
                $order->loadMissing('customer');
                ($this->spendCredit)($order->customer, $order, $amount, $userId);
            }

            $payment = Payment::query()->create([
                'order_id' => $order->id,
                'method' => $method,
                'status' => $isCredit ? PaymentStatus::Approved : PaymentStatus::Pending,
                'amount_rial' => $amount,
                'paid_at' => $data['paid_at'] ?? now(),
                'reference' => $data['reference'] ?? null,
                'card_last4' => $data['card_last4'] ?? null,
                'cheque_number' => $data['cheque_number'] ?? null,
                'cheque_sayad_id' => $data['cheque_sayad_id'] ?? null,
                'cheque_bank' => $data['cheque_bank'] ?? null,
                'cheque_due_date' => $data['cheque_due_date'] ?? null,
                // چک تازه «دریافت‌شده» است؛ بقیه وضعیت‌ها رویدادهای
                // بانکی‌اند و بعداً ثبت می‌شوند.
                'cheque_status' => $method === PaymentMethod::Cheque
                    ? ChequeStatus::Received
                    : null,
                // سفارشِ رأس‌دار: چک از مراحل بررسی می‌گذرد (`ReviewChequeStep`).
                'cheque_step' => $method === PaymentMethod::Cheque && $order->cheque_term_days !== null
                    ? ChequeStep::Submitted
                    : null,
                'media_id' => $data['media_id'] ?? null,
                'note' => $data['note'] ?? null,
                'created_by' => $userId,
                'reviewed_by' => $isCredit ? $userId : null,
                'reviewed_at' => $isCredit ? now() : null,
            ]);

            if ($payment->cheque_step !== null) {
                PaymentChequeEvent::query()->create([
                    'payment_id' => $payment->id,
                    'action' => 'submit',
                    'step' => ChequeStep::Submitted,
                    'user_id' => $userId,
                ]);
            }

            if ($isCredit) {
                $this->reviewPayment->refreshOrderPaidAmount($order->id);
                $this->moveToReview($order, $userId);
                $this->reviewPayment->advanceIfFullyPaid($order->id, $userId);

                return $payment;
            }

            $this->moveToReview($order, $userId);

            return $payment;
        });
    }

    /**
     * مبلغ از آنچه هنوز می‌شود پرداخت کرد (بدهی منهای فیش‌های در انتظار
     * بررسی) بیشتر نباشد؛ سفارش قفل است، پس دو پرداخت هم‌زمان نمی‌توانند
     * هر دو کل بدهی را ببینند.
     */
    private function assertWithinPayable(Order $order, int $amount): void
    {
        $payable = $order->payableRial();

        if ($amount > $payable) {
            throw ApiException::unprocessable(
                ErrorCode::PAYMENT_AMOUNT_MISMATCH,
                $payable > 0
                    ? sprintf('مبلغ از بدهی قابل پرداخت سفارش (%s ریال) بیشتر است.', $payable)
                    : 'این سفارش بدهی قابل پرداختی ندارد (بدهی صفر است یا فیش‌های در انتظار بررسی آن را پوشانده‌اند).',
                ['amount_rial' => ['مبلغ بیشتر از بدهی است.']],
            );
        }
    }

    /**
     * پرداخت غیرچکی (فیش، کارت‌به‌کارت، اعتبار) روی سفارش چکی نباید سهم
     * چکی را بخورد: جمعشان از «سهم نقدی + چک‌های برگشتی» بیشتر نمی‌شود.
     * سفارش قفل است، پس دو ثبت هم‌زمان هر دو کل جا را نمی‌بینند.
     */
    private function assertWithinNonChequeCap(Order $order, PaymentMethod $method, int $amount): void
    {
        if ($method === PaymentMethod::Cheque || ! $order->isChequeOrder()) {
            return;
        }

        $cap = $order->nonChequeCapRial();
        $room = max(0, $cap - $order->nonRejectedRial(false));

        if ($amount <= $room) {
            return;
        }

        throw ApiException::unprocessable(
            ErrorCode::PAYMENT_AMOUNT_MISMATCH,
            $cap === 0
                ? 'این سفارش فقط با چک پرداخت می‌شود؛ پرداخت با فیش، کارت‌به‌کارت یا اعتبار روی آن ممکن نیست.'
                : sprintf(
                    'سهم نقدی این سفارش %s ریال است و بیش از آن را نمی‌شود با فیش، کارت‌به‌کارت یا اعتبار پرداخت کرد (حداکثر %s ریال)؛ باقی را با چک بپردازید.',
                    number_format($cap),
                    number_format($room),
                ),
            ['amount_rial' => ['مبلغ از سهم نقدی باقی‌مانده بیشتر است.']],
            ['cash_room_rial' => $room],
        );
    }

    /**
     * شناسه صیاد هر چک یک بار ثبت می‌شود (جز پرداخت‌های ردشده)؛
     * ایندکس یکتای دیتابیس هم همین را تضمین می‌کند.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertSayadUnique(PaymentMethod $method, array $data): void
    {
        $sayad = $data['cheque_sayad_id'] ?? null;

        if ($method !== PaymentMethod::Cheque || $sayad === null || $sayad === '') {
            return;
        }

        $exists = Payment::query()
            ->where('cheque_sayad_id', $sayad)
            ->where('status', '<>', PaymentStatus::Rejected->value)
            ->exists();

        if ($exists) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'این شناسه صیاد قبلاً برای چک دیگری ثبت شده است.',
                ['cheque_sayad_id' => ['شناسه صیاد تکراری است.']],
            );
        }
    }

    private function assertAcceptable(Order $order, PaymentMethod $method): void
    {
        if ($order->stage->isFinal()) {
            throw ApiException::conflict(
                sprintf('سفارش «%s» است و پرداخت نمی‌پذیرد.', $order->stage->label()),
                ErrorCode::CONFLICT,
            );
        }

        if ($method === PaymentMethod::Cheque) {
            $order->loadMissing('group');

            if (! $order->group->allow_cheque) {
                throw ApiException::unprocessable(
                    ErrorCode::CHEQUE_NOT_ALLOWED,
                    'گروه این مشتری اجازه پرداخت با چک ندارد.',
                    ['method' => ['پرداخت با چک برای این گروه فعال نیست.']],
                );
            }

            if (! $order->isChequeOrder()) {
                throw ApiException::unprocessable(
                    ErrorCode::CHEQUE_NOT_ALLOWED,
                    'این سفارش نقدی است و چک نمی‌پذیرد؛ چک فقط برای سفارش چکی است.',
                    ['method' => ['پرداخت با چک روی سفارش نقدی ممکن نیست.']],
                );
            }
        }
    }

    /**
     * سهم چکی و سررسید. سفارش قفل است، پس جمع چک‌ها بین دو ثبت هم‌زمان
     * جابه‌جا نمی‌شود.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertChequeTerms(Order $order, PaymentMethod $method, int $amount, array $data, bool $exceed = false): void
    {
        if ($method !== PaymentMethod::Cheque) {
            return;
        }

        $existing = (int) Payment::query()
            ->where('order_id', $order->id)
            ->where('method', PaymentMethod::Cheque)
            ->where('status', '<>', PaymentStatus::Rejected->value)
            ->sum('amount_rial');

        if ($existing + $amount > $order->cheque_portion_rial) {
            $room = max(0, $order->cheque_portion_rial - $existing);

            throw ApiException::unprocessable(
                ErrorCode::PAYMENT_AMOUNT_MISMATCH,
                sprintf('جمع چک‌ها از سهم چکی سفارش (%s ریال) بیشتر می‌شود؛ حداکثر %s ریال.', number_format($order->cheque_portion_rial), number_format($room)),
                ['amount_rial' => ['مبلغ چک از سهم چکی باقی‌مانده بیشتر است.']],
                ['cheque_room_rial' => $room],
            );
        }

        $due = $data['cheque_due_date'] ?? null;

        if ($due === null || $due === '') {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'تاریخ سررسید چک را وارد کنید.',
                ['cheque_due_date' => ['تاریخ سررسید لازم است.']],
            );
        }

        if ($exceed) {
            // سهم چکی و شناسه همچنان سنجیده می‌شوند؛ فقط تاریخ و رأس آزادند.
            return;
        }

        $latest = $order->placed_at->startOfDay()->addDays((int) $order->cheque_max_days);

        if (CarbonImmutable::parse($due)->startOfDay()->greaterThan($latest)) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                sprintf('سررسید چک نباید از %s (%s روز پس از ثبت سفارش) دیرتر باشد.', $latest->toDateString(), $order->cheque_max_days),
                ['cheque_due_date' => ['سررسید از مدت مجاز چک بیشتر است.']],
            );
        }

        $this->assertWithinTerm($order, $amount, (string) $due);
    }

    /**
     * رأس: با این چک، باقی‌مانده هنوز می‌تواند طوری بیاید که رأس همه‌ی چک‌ها از
     * تاریخ تسویه سفارش دیرتر نشود؟ باقی‌مانده در بهترین حالت **امروز** می‌رسد.
     *
     * روزها از روز ثبت سفارش شمرده می‌شوند. سفارش‌های پیش از رأس (`cheque_term_days`
     * خالی) فقط قاعده‌ی دورترین چک را دارند.
     */
    private function assertWithinTerm(Order $order, int $amount, string $due): void
    {
        if ($order->cheque_term_days === null) {
            return;
        }

        $placed = CarbonImmutable::parse($order->placed_at)->startOfDay();
        $dayOf = fn (CarbonImmutable|string $date): int => max(0, (int) $placed->diffInDays(CarbonImmutable::parse($date)->startOfDay(), false));

        $existing = Payment::query()
            ->where('order_id', $order->id)
            ->where('method', PaymentMethod::Cheque)
            ->where('status', '<>', PaymentStatus::Rejected->value)
            ->get(['amount_rial', 'cheque_due_date']);

        $moneyDays = $amount * $dayOf($due);
        $used = $amount;

        foreach ($existing as $cheque) {
            $used += $cheque->amount_rial;
            $moneyDays += $cheque->amount_rial * $dayOf((string) $cheque->cheque_due_date?->toDateString());
        }

        $remaining = max(0, $order->cheque_portion_rial - $used);
        $moneyDays += $remaining * $dayOf(CarbonImmutable::now());

        $budget = $order->cheque_portion_rial * $order->cheque_term_days;

        if ($moneyDays <= $budget) {
            return;
        }

        $window = ChequeTerms::nextWindow(
            $order->cheque_portion_rial,
            $order->cheque_term_days,
            $existing->map(fn (Payment $p): array => ['amount' => $p->amount_rial, 'day' => $dayOf((string) $p->cheque_due_date?->toDateString())])->values()->all(),
            (int) $order->cheque_max_days,
        );

        throw ApiException::unprocessable(
            ErrorCode::VALIDATION_FAILED,
            $window === null
                ? 'جمع چک‌ها کامل است.'
                : sprintf(
                    'با این تاریخ، رأس چک‌ها از %d روز دیرتر می‌شود. اگر کل %s ریال باقی‌مانده را در یک چک بدهید، تاریخش حداکثر %s است.',
                    $order->cheque_term_days,
                    number_format($window['remaining']),
                    $placed->addDays(max(0, $window['latest_day']))->toDateString(),
                ),
            ['cheque_due_date' => ['رأس چک‌ها از تاریخ تسویه دیرتر می‌شود.']],
            ['next_window' => $window],
        );
    }

    /**
     * سفارش را به صف بررسی حسابدار می‌برد.
     *
     * بی‌صدا رد می‌شود اگر سفارش از این مرحله گذشته باشد: کارمندی که
     * روی سفارش تأییدشده یک پرداخت دوم ثبت می‌کند، نباید سفارش را عقب
     * بکشد.
     */
    private function moveToReview(Order $order, ?int $userId): void
    {
        if (! $order->stage->canMoveTo(OrderStage::PaymentReview)) {
            return;
        }

        $from = $order->stage;

        $order->update(['stage' => OrderStage::PaymentReview]);

        OrderStageChange::query()->create([
            'order_id' => $order->id,
            'from_stage' => $from,
            'to_stage' => OrderStage::PaymentReview,
            'note' => 'ثبت پرداخت',
            'user_id' => $userId,
        ]);
    }
}
