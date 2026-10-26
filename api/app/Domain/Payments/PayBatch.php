<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Ordering\OrderStage;
use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStageChange;
use App\Models\Payment;
use App\Support\ErrorCode;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * ثبت هم‌زمانِ پرداخت چکی و نقدی یک سفارش، با یک کلیک و **اتمیک**.
 *
 * سفارش چکیِ مختلط دو طرف دارد (سهم چکی و سهم نقدی) و هر دو الزامی‌اند؛
 * اگر مشتری فقط یکی را ثبت کند، سفارش نیمه‌کاره می‌ماند. اینجا هر دو
 * طرف داخل یک تراکنش، با همان کلاس‌های دامنه‌ی موجود (`PayOutstanding`
 * و در نتیجه `RecordPayment`) ثبت می‌شوند، پس همه‌ی قواعد سابق (سقف‌ها،
 * سررسید، یکتایی صیاد، گروه مجاز) بی‌تغییر برقرارند. اگر هر طرف رد شود،
 * هیچ‌چیز ذخیره نمی‌شود و خطاها با پیشوند طرف (`cheque.` / `cash.`) برمی‌گردند.
 *
 * ترتیب قفل: مشتری، بعد سفارش — همان ترتیب بقیه‌ی دامنه.
 *
 * `$cheques` (به‌جای `$cheque`): چند چکِ مرحلهٔ «چک و تسویه» برای سفارشی که
 * تازه رزرو شده، با همان قاعده‌های صفحهٔ پرداخت (`SubmitCheques`): جمع برابر
 * سهم چکی، رأس از تاریخ ثبت سفارش. خطاهایشان همان کلیدهای `cheques.*` را دارند.
 *
 * @see PayOutstanding
 */
final class PayBatch
{
    public function __construct(
        private readonly PayOutstanding $payOutstanding,
        private readonly SubmitCheques $submitCheques,
    ) {}

    /**
     * @param  array{data: array<string, mixed>, document: ?UploadedFile}|null  $cheque
     * @param  array{use_credit: bool, method: ?PaymentMethod, data: array<string, mixed>, document: ?UploadedFile}|null  $cash
     * @param  list<array{amount_rial: int, due_date: string, sayad_id: string, bank: string, number?: string|null, image?: UploadedFile|null}>  $cheques
     * @return array{cheque_payment: Payment|null, cheque_payments: list<Payment>, credit_payment: Payment|null, cash_payment: Payment|null}
     */
    public function __invoke(Order $order, Customer $customer, ?array $cheque, ?array $cash, ?int $userId, array $cheques = []): array
    {
        $written = [];

        try {
            return DB::transaction(function () use ($order, $customer, $cheque, $cash, $userId, $cheques, &$written): array {
                Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
                $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                $this->assertSides($order, $cheque !== null || $cheques !== [], $cash);

                $chequePayment = null;
                $chequePayments = [];

                if ($cheques !== []) {
                    $chequePayments = $this->chequeList($order, $cheques, $userId, $written);
                    $order = $order->fresh();
                } elseif ($cheque !== null) {
                    $result = $this->side('cheque', fn (): array => ($this->payOutstanding)(
                        order: $order,
                        customer: $customer,
                        useCredit: false,
                        method: PaymentMethod::Cheque,
                        data: $cheque['data'],
                        document: $cheque['document'],
                        userId: $userId,
                        written: $written,
                    ));

                    $chequePayment = $result['remainder_payment'];
                    $order = $order->fresh();
                }

                $credit = null;
                $cashPayment = null;

                if ($cash !== null) {
                    $result = $this->side('cash', fn (): array => ($this->payOutstanding)(
                        order: $order,
                        customer: $customer,
                        useCredit: $cash['use_credit'],
                        method: $cash['method'],
                        data: $cash['data'],
                        document: $cash['document'],
                        userId: $userId,
                        written: $written,
                    ));

                    $credit = $result['credit_payment'];
                    $cashPayment = $result['remainder_payment'];
                }

                return [
                    'cheque_payment' => $chequePayment,
                    'cheque_payments' => $chequePayments,
                    'credit_payment' => $credit,
                    'cash_payment' => $cashPayment,
                ];
            });
        } catch (Throwable $exception) {
            Storage::disk(PaymentDocument::DISK)->delete($written);

            throw $exception;
        }
    }

    /**
     * چند چک یک‌جا، فقط برای سفارشی که هنوز هیچ چکی ندارد؛ روزها از تاریخ
     * ثبت سفارش شمرده می‌شوند تا رأس همان رأسِ لحظهٔ رزرو بماند.
     *
     * @param  list<array{amount_rial: int, due_date: string, sayad_id: string, bank: string, number?: string|null, image?: UploadedFile|null}>  $cheques
     * @param  list<string>  $written
     * @return list<Payment>
     */
    private function chequeList(Order $order, array $cheques, ?int $userId, array &$written): array
    {
        if ($order->cheque_term_days === null || $order->cheque_max_days === null) {
            throw ApiException::conflict('چک این سفارش را از صفحهٔ سفارش ثبت کنید.', ErrorCode::CONFLICT);
        }

        if ($order->chequeDueRial() !== $order->cheque_portion_rial) {
            throw ApiException::conflict('بخشی از چک‌های این سفارش قبلاً ثبت شده؛ بقیه را از صفحهٔ سفارش ثبت کنید.', ErrorCode::CONFLICT);
        }

        $placedDay = CarbonImmutable::parse($order->placed_at)
            ->setTimezone((string) config('shop.timezone', 'Asia/Tehran'))
            ->startOfDay();

        $this->submitCheques->validate(
            $cheques, $order->cheque_portion_rial, $order->cheque_term_days, $order->cheque_max_days, $placedDay,
        );

        $payments = $this->submitCheques->create($order, $cheques, $userId, $written);

        if ($order->stage->canMoveTo(OrderStage::PaymentReview)) {
            $from = $order->stage;
            $order->update(['stage' => OrderStage::PaymentReview]);

            OrderStageChange::query()->create([
                'order_id' => $order->id,
                'from_stage' => $from,
                'to_stage' => OrderStage::PaymentReview,
                'note' => 'ثبت چک‌ها در مرحلهٔ چک و تسویه',
                'user_id' => $userId,
            ]);
        }

        return $payments;
    }

    /**
     * طرف‌های باز سفارش باید دقیقاً همان‌هایی باشند که فرستاده شده؛ برای
     * سفارش مختلطِ دوطرف‌باز هر دو الزامی‌اند.
     *
     * @param  array<string, mixed>|null  $cash
     */
    private function assertSides(Order $order, bool $cheque, ?array $cash): void
    {
        $chequeOpen = $order->chequeDueRial() > 0;
        $cashOpen = $order->cashDueRial() > 0;

        if (! $chequeOpen && ! $cashOpen) {
            throw ApiException::conflict('این سفارش بدهی‌ای ندارد.', ErrorCode::CONFLICT);
        }

        $errors = [];

        if ($chequeOpen && ! $cheque) {
            $errors['cheque'] = ['اطلاعات چک را هم وارد کنید.'];
        }

        if ($cashOpen && $cash === null) {
            $errors['cash'] = ['اطلاعات پرداخت نقدی را هم وارد کنید.'];
        }

        if (! $chequeOpen && $cheque) {
            $errors['cheque'] = ['سهم چکی این سفارش پر شده است.'];
        }

        if (! $cashOpen && $cash !== null) {
            $errors['cash'] = ['سهم نقدی این سفارش پر شده است.'];
        }

        if ($errors !== []) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'اطلاعات پرداخت کامل نیست؛ هیچ پرداختی ثبت نشد.',
                $errors,
            );
        }
    }

    /**
     * اجرای یک طرف؛ خطای فیلدها با پیشوند طرف بازگردانده می‌شود.
     *
     * @param  Closure(): array{credit_payment: Payment|null, remainder_payment: Payment|null}  $run
     * @return array{credit_payment: Payment|null, remainder_payment: Payment|null}
     */
    private function side(string $side, Closure $run): array
    {
        try {
            return $run();
        } catch (ApiException $exception) {
            $errors = [];

            foreach ($exception->errors as $field => $messages) {
                $errors["{$side}.{$field}"] = $messages;
            }

            throw new ApiException(
                $exception->errorCode,
                $exception->getMessage(),
                $exception->status,
                $errors === [] ? [$side => [$exception->getMessage()]] : $errors,
                $exception->meta,
                $exception,
            );
        }
    }
}
