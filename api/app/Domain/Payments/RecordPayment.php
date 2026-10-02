<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\SpendCredit;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\OrderStageChange;
use App\Models\Payment;
use App\Support\ErrorCode;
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
 *   • **چک فقط برای گروه مجاز** (SPEC بخش ۲).
 *   • **سفارش پایانی پرداخت نمی‌پذیرد:** پرداخت روی سفارش لغوشده پولی
 *     است که باید همان لحظه برگردد.
 *
 * ثبت پرداخت، سفارش را از «در انتظار پرداخت» به «بررسی پرداخت» می‌برد
 * تا در صف حسابدار دیده شود.
 *
 * **اعتبار استثناست:** مبلغش همان لحظه از دفتر اعتبار مشتری کم
 * می‌شود (`SpendCredit`) و پرداختش **تأییدشده** ثبت می‌شود، نه در
 * انتظار — سامانه همان لحظه با قطعیت کامل می‌داند مشتری چقدر اعتبار
 * دارد، برخلاف فیشی که تا دیده نشود پول نیست.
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
     */
    public function __invoke(Order $order, PaymentMethod $method, array $data, ?int $userId = null): Payment
    {
        return DB::transaction(function () use ($order, $method, $data, $userId): Payment {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $this->assertAcceptable($order, $method);

            $amount = (int) $data['amount_rial'];
            $isCredit = $method === PaymentMethod::Credit;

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
                'media_id' => $data['media_id'] ?? null,
                'note' => $data['note'] ?? null,
                'created_by' => $userId,
                'reviewed_by' => $isCredit ? $userId : null,
                'reviewed_at' => $isCredit ? now() : null,
            ]);

            if ($isCredit) {
                $this->reviewPayment->refreshOrderPaidAmount($order->id);
            }

            $this->moveToReview($order, $userId);

            return $payment;
        });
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
                throw ApiException::forbidden(
                    'گروه این مشتری اجازه پرداخت با چک ندارد.',
                    ErrorCode::CHEQUE_NOT_ALLOWED,
                );
            }
        }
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
