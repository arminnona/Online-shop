<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account;

use App\Domain\Ordering\InvoicePdf;
use App\Domain\Payments\RecordPayment;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentRequest;
use App\Http\Resources\OrderResource;
use App\Models\Customer;
use App\Models\Order;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * سفارش‌های مشتری در پنل خودش.
 *
 * هر درخواست با `ownOrder` فیلتر می‌شود. پاسخ نبودن سفارش **۴۰۴** است
 * و نه ۴۰۳: جواب دادن «این سفارش مال تو نیست» خودش تأیید می‌کند که
 * سفارشی با این شماره وجود دارد.
 *
 * مشتری خودش فیش، چک و پرداخت از اعتبار را ثبت می‌کند (SPEC بخش ۱۸).
 * مبلغ اعتبار نمی‌تواند از مانده قابل خرج یا بدهی سفارش بیشتر باشد —
 * هر دو قاعده در `SpendCredit` اجرا می‌شوند، نه اینجا.
 *
 * @see docs/SPEC.md بخش ۱۴ و ۱۸ — docs/ACCOUNTING.md بخش ۶
 */
class OrderController extends Controller
{
    public function __construct(
        private readonly RecordPayment $recordPayment,
        private readonly InvoicePdf $invoicePdf,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        $orders = Order::query()
            ->with(['customer.user', 'group', 'payments'])
            ->where('customer_id', $customer->id)
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $orders->setCollection(
                $orders->getCollection()->map(
                    fn (Order $order): array => OrderResource::summary($order),
                ),
            ),
        );
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        $order = $this->ownOrder($request, $order);

        $payload = OrderResource::full($order);

        /*
         | مشتری سود و قیمت خرید شرکا را نمی‌بیند.
         |
         | فیلتر کردن در خروجی و نه ساختن یک شکل سوم: یک شکل تازه یعنی
         | هر فیلدی که به سفارش اضافه شود باید دو جا اضافه شود، و روزی
         | یکی از آن دو فراموش می‌شود. اینجا پاک کردن، صریح و کوتاه است.
         */
        $payload['lines'] = array_map(function (array $line): array {
            unset($line['allocations'], $line['owner_shares']);

            return $line;
        }, $payload['lines']);

        return ApiResponse::ok(['order' => $payload]);
    }

    /** ثبت فیش یا چک توسط خود مشتری. */
    public function pay(PaymentRequest $request, Order $order): JsonResponse
    {
        $order = $this->ownOrder($request, $order);

        $method = $request->paymentMethod();

        if (! $method->isCustomerFacing()) {
            throw ApiException::forbidden(
                'این روش پرداخت از پنل مشتری ثبت نمی‌شود.',
                ErrorCode::PAYMENT_METHOD_NOT_ALLOWED,
            );
        }

        $payment = ($this->recordPayment)(
            order: $order,
            method: $method,
            data: $request->paymentData(),
            userId: $request->user()?->id,
        );

        return ApiResponse::created([
            'payment' => [
                'id' => $payment->id,
                'status' => $payment->status->value,
                'status_label' => $payment->status->label(),
            ],
        ]);
    }

    /** فاکتور یا پیش‌فاکتور همین سفارش. */
    public function invoice(Request $request, Order $order): Response
    {
        $order = $this->ownOrder($request, $order);

        return response(
            $this->invoicePdf->render($order),
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => sprintf(
                    'inline; filename="%s"',
                    $this->invoicePdf->filename($order),
                ),
            ],
        );
    }

    /**
     * سفارش، اگر مال خود مشتری باشد.
     */
    private function ownOrder(Request $request, Order $order): Order
    {
        $customer = $this->customer($request);

        if ($order->customer_id !== $customer->id) {
            throw ApiException::unprocessable(
                ErrorCode::NOT_FOUND,
                'این سفارش پیدا نشد.',
            );
        }

        return $order;
    }

    private function customer(Request $request): Customer
    {
        $user = $request->user();

        $customer = $user === null
            ? null
            : Customer::query()->where('user_id', $user->id)->first();

        if ($customer === null) {
            throw ApiException::forbidden('این حساب پروفایل خرید ندارد.');
        }

        return $customer;
    }
}
