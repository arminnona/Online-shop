<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Support\ErrorCode;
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
 * @see PayOutstanding
 */
final class PayBatch
{
    public function __construct(private readonly PayOutstanding $payOutstanding) {}

    /**
     * @param  array{data: array<string, mixed>, document: ?UploadedFile}|null  $cheque
     * @param  array{use_credit: bool, method: ?PaymentMethod, data: array<string, mixed>, document: ?UploadedFile}|null  $cash
     * @return array{cheque_payment: Payment|null, credit_payment: Payment|null, cash_payment: Payment|null}
     */
    public function __invoke(Order $order, Customer $customer, ?array $cheque, ?array $cash, ?int $userId): array
    {
        $written = [];

        try {
            return DB::transaction(function () use ($order, $customer, $cheque, $cash, $userId, &$written): array {
                Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
                $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                $this->assertSides($order, $cheque, $cash);

                $chequePayment = null;

                if ($cheque !== null) {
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
     * طرف‌های باز سفارش باید دقیقاً همان‌هایی باشند که فرستاده شده؛ برای
     * سفارش مختلطِ دوطرف‌باز هر دو الزامی‌اند.
     *
     * @param  array<string, mixed>|null  $cheque
     * @param  array<string, mixed>|null  $cash
     */
    private function assertSides(Order $order, ?array $cheque, ?array $cash): void
    {
        $chequeOpen = $order->chequeDueRial() > 0;
        $cashOpen = $order->cashDueRial() > 0;

        if (! $chequeOpen && ! $cashOpen) {
            throw ApiException::conflict('این سفارش بدهی‌ای ندارد.', ErrorCode::CONFLICT);
        }

        $errors = [];

        if ($chequeOpen && $cheque === null) {
            $errors['cheque'] = ['اطلاعات چک را هم وارد کنید.'];
        }

        if ($cashOpen && $cash === null) {
            $errors['cash'] = ['اطلاعات پرداخت نقدی را هم وارد کنید.'];
        }

        if (! $chequeOpen && $cheque !== null) {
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
