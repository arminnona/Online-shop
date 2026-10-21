<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Media\ImageStore;
use App\Domain\Ordering\CreditStatus;
use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\Media;
use App\Models\Order;
use App\Models\Payment;
use App\Support\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * پرداخت بدهی سفارش از پنل مشتری — اعتبار یک روش انتخابی در کنار بقیه
 * نیست، ولی خودکار هم نیست: فقط وقتی مشتری صریحاً بخواهدش اعمال
 * می‌شود (`$useCredit`).
 *
 * **چرا اینجا و نه در `RecordPayment`:** آن کلاس را هم ادمین صدا
 * می‌زند (پرداخت دستی با مبلغ دلخواه، مثلاً فیشی که تلفنی اعلام شده)،
 * جایی که مبلغ باید دقیقاً همانی باشد که کارمند تایپ کرده. اینجا برعکس
 * است — مبلغ هرگز از کاربر گرفته نمی‌شود، همیشه از بدهی واقعی سفارش و
 * مانده اعتبار حساب می‌شود. دو قاعده متفاوت، دو کلاس.
 *
 * ترتیب:
 *   ۱. اگر مشتری خواسته بود، مانده قابل‌خرج اعتبار تا سقف بدهی سفارش
 *      خرج می‌شود (`RecordPayment` با `method = credit`، همان مسیر
 *      تأییدشده فوری).
 *   ۲. اگر چیزی از بدهی باقی ماند، با روش انتخابی مشتری (فیش/کارت/چک)
 *      ثبت می‌شود — مبلغش دقیقاً همان باقیمانده است، نه عددی که مشتری
 *      تایپ کرده.
 *   ۳. اگر بدهی کامل با اعتبار پوشانده شد، گام دوم اصلاً لازم نیست.
 *
 * @see docs/SPEC.md بخش ۱۴ و ۱۸ — docs/ACCOUNTING.md بخش ۶
 */
final class PayOutstanding
{
    public function __construct(
        private readonly RecordPayment $recordPayment,
        private readonly ImageStore $images,
    ) {}

    /**
     * @param  array<string, mixed>  $data  داده روش باقیمانده (بدون amount_rial)
     * @return array{credit_payment: Payment|null, remainder_payment: Payment|null}
     */
    public function __invoke(
        Order $order,
        Customer $customer,
        bool $useCredit,
        ?PaymentMethod $method,
        array $data,
        ?UploadedFile $document,
        ?int $userId,
        array &$written = [],
    ): array {
        // فایل‌های نوشته‌شده روی دیسک؛ اگر تراکنش برگردد یا کامیت شکست
        // بخورد، پاک می‌شوند تا فایل بی‌صاحب نماند. فراخوانِ بیرونی
        // (`PayBatch`) می‌تواند آرایه را خودش بدهد تا برگشت تراکنشِ
        // بیرونی هم فایل‌ها را پاک کند.
        try {
            return $this->run($order, $customer, $useCredit, $method, $data, $document, $userId, $written);
        } catch (Throwable $exception) {
            Storage::disk(PaymentDocument::DISK)->delete($written);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $written
     * @return array{credit_payment: Payment|null, remainder_payment: Payment|null}
     */
    private function run(
        Order $order,
        Customer $customer,
        bool $useCredit,
        ?PaymentMethod $method,
        array $data,
        ?UploadedFile $document,
        ?int $userId,
        array &$written,
    ): array {
        return DB::transaction(function () use ($order, $customer, $useCredit, $method, $data, $document, $userId, &$written): array {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            // بدهیِ قابل پرداخت: فیش‌های در انتظار بررسی هم کم می‌شوند،
            // تا دو کلیک پشت سرهم دو بار همان بدهی را ثبت نکنند.
            $outstanding = $order->payableRial();

            if ($outstanding <= 0) {
                throw ApiException::conflict(
                    'این سفارش بدهی‌ای ندارد.',
                    ErrorCode::CONFLICT,
                );
            }

            $available = $useCredit
                ? (int) $customer->creditEntries()->where('status', CreditStatus::Available)->sum('amount_rial')
                : 0;

            // سفارش چکی: اعتبار هم پرداخت غیرچکی است و از سهم نقدی بیشتر نمی‌شود.
            $creditCeiling = $order->isChequeOrder() ? $order->cashDueRial() : $outstanding;

            $creditToApply = max(0, min($outstanding, $available, $creditCeiling));

            $creditPayment = null;

            if ($creditToApply > 0) {
                $creditPayment = ($this->recordPayment)(
                    order: $order,
                    method: PaymentMethod::Credit,
                    data: ['amount_rial' => $creditToApply],
                    userId: $userId,
                );

                $order = $order->fresh();
            }

            $remaining = $order->payableRial();
            $remainderPayment = null;

            if ($remaining > 0) {
                if ($method === null) {
                    throw ApiException::unprocessable(
                        ErrorCode::VALIDATION_FAILED,
                        'روش پرداخت باقیمانده بدهی را انتخاب کنید.',
                        ['method' => ['روش پرداخت را انتخاب کنید.']],
                    );
                }

                // چک روی سفارش چکی از «سهم چکیِ هنوز چک‌نشده» بیشتر نمی‌شود؛
                // باقیِ بدهی با روش دیگری پرداخت می‌شود.
                if ($method === PaymentMethod::Cheque) {
                    $room = max(0, $order->cheque_portion_rial - (int) Payment::query()
                        ->where('order_id', $order->id)
                        ->where('method', PaymentMethod::Cheque)
                        ->where('status', '<>', PaymentStatus::Rejected->value)
                        ->sum('amount_rial'));
                    $remaining = min($remaining, $room);

                    if ($remaining <= 0 && $order->isChequeOrder()) {
                        throw ApiException::unprocessable(
                            ErrorCode::PAYMENT_AMOUNT_MISMATCH,
                            'سهم چکی این سفارش پر شده؛ باقی بدهی را با روش دیگری بپردازید.',
                            ['method' => ['سهم چکی پر است.']],
                        );
                    }
                }

                // فیش و کارت‌به‌کارت روی سفارش چکی تا سهم نقدیِ باقی‌مانده.
                if ($method !== PaymentMethod::Cheque && $order->isChequeOrder()) {
                    $remaining = min($remaining, $order->cashDueRial());

                    if ($remaining <= 0) {
                        throw ApiException::unprocessable(
                            ErrorCode::PAYMENT_AMOUNT_MISMATCH,
                            $order->isChequeOnly()
                                ? 'این سفارش فقط با چک پرداخت می‌شود.'
                                : 'سهم نقدی این سفارش پرداخت شده؛ باقی را با چک بپردازید.',
                            ['method' => ['سهم نقدی پر است.']],
                        );
                    }
                }

                $remainderPayment = ($this->recordPayment)(
                    order: $order,
                    method: $method,
                    data: [...$data, 'amount_rial' => $remaining],
                    userId: $userId,
                );

                if ($document !== null) {
                    $this->attachDocument($remainderPayment, $document, $written);
                }
            }

            return ['credit_payment' => $creditPayment, 'remainder_payment' => $remainderPayment];
        });
    }

    /**
     * عمومی است چون چک‌های صفحهٔ پرداخت (`SubmitCheques`) هم عکس دارند.
     *
     * @param  list<string>  $written  مسیرهای نوشته‌شده، برای پاک‌سازی هنگام خطا
     */
    public function attachDocument(Payment $payment, UploadedFile $document, array &$written): void
    {
        // ImageStore روی دیسک عمومی می‌نویسد؛ فایل (و بندانگشتی‌اش) فوراً
        // به دیسک خصوصی می‌رود و از عمومی پاک می‌شود.
        $stored = $this->images->store($document, 'payment/'.$payment->id);

        $public = Storage::disk('media');
        $private = Storage::disk(PaymentDocument::DISK);

        foreach ([$stored->path, ImageStore::thumbPathFor($stored->path)] as $relative) {
            $private->put($relative, (string) $public->get($relative));
            $written[] = $relative;
        }

        $this->images->forget($stored->path);

        $media = new Media([
            'path' => $stored->path,
            'width' => $stored->width,
            'height' => $stored->height,
            'size_bytes' => $stored->sizeBytes,
            'is_primary' => true,
        ]);
        $media->mediable()->associate($payment);
        $media->save();

        $payment->update(['media_id' => $media->id]);
    }
}
