<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account;

use App\Domain\Ordering\CartItemRules;
use App\Domain\Ordering\CartSession;
use App\Domain\Ordering\InvoicePdf;
use App\Domain\Payments\PayBatch;
use App\Domain\Payments\PaymentDocument;
use App\Domain\Payments\PayOutstanding;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccountBatchPaymentRequest;
use App\Http\Requests\AccountPaymentRequest;
use App\Http\Resources\OrderResource;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * سفارش‌های مشتری در پنل خودش.
 *
 * هر درخواست با `ownOrder` فیلتر می‌شود. پاسخ نبودن سفارش **۴۰۴** است
 * و نه ۴۰۳: جواب دادن «این سفارش مال تو نیست» خودش تأیید می‌کند که
 * سفارشی با این شماره وجود دارد.
 *
 * مشتری خودش فیش و چک را ثبت می‌کند (SPEC بخش ۱۸). اعتبار دیگر یک
 * «روش» در کنار بقیه نیست — یک تیک جداست (`use_credit`) که با زدنش،
 * تا سقف بدهی سفارش خرج می‌شود (`PayOutstanding`)؛ مشتری برای
 * باقیماندهٔ احتمالی روش انتخاب می‌کند.
 *
 * @see docs/SPEC.md بخش ۱۴ و ۱۸ — docs/ACCOUNTING.md بخش ۶
 */
class OrderController extends Controller
{
    public function __construct(
        private readonly PayOutstanding $payOutstanding,
        private readonly InvoicePdf $invoicePdf,
        private readonly PaymentDocument $documents,
        private readonly PayBatch $payBatch,
        private readonly CartSession $session,
        private readonly CartItemRules $rules,
    ) {}

    /** فیش پرداختِ یکی از سفارش‌های خودِ مشتری. */
    public function paymentDocument(Request $request, Order $order, Payment $payment): BinaryFileResponse
    {
        $order = $this->ownOrder($request, $order);

        // پرداختی از سفارش دیگر → ۴۰۴، نه ۴۰۳.
        if ($payment->order_id !== $order->id) {
            throw ApiException::notFound('این پرداخت در سفارش شما نیست.');
        }

        return $this->documents->response($payment, $request->boolean('thumb'));
    }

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

        $payload = OrderResource::full($order, forAccount: true);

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

        // یادداشت‌های داخلیِ عبور از حد استاندارد چک («X تومان بالاتر از اعتبار این
        // مشتری») و نام کارمند ثبت‌کننده هم فقط برای پنل کارمند است.
        unset($payload['beyond_standard'], $payload['beyond_notes'], $payload['placed_by_name']);

        return ApiResponse::ok(['order' => $payload]);
    }

    /**
     * پرداخت بدهی سفارش — اعتبار قابل‌خرج همیشه اول و خودکار اعمال
     * می‌شود؛ اگر چیزی ماند، با فیش/کارت/چکی که مشتری انتخاب کرده.
     */
    public function pay(AccountPaymentRequest $request, Order $order): JsonResponse
    {
        $order = $this->ownOrder($request, $order);
        $customer = $this->customer($request);

        $result = ($this->payOutstanding)(
            order: $order,
            customer: $customer,
            useCredit: $request->useCredit(),
            method: $request->paymentMethod(),
            data: $request->paymentData(),
            document: $request->file('document'),
            userId: $request->user()?->id,
        );

        return ApiResponse::created([
            'credit_payment' => $this->paymentPayload($result['credit_payment']),
            'remainder_payment' => $this->paymentPayload($result['remainder_payment']),
        ]);
    }

    /**
     * ثبت هم‌زمان چک و پرداخت نقدی (یک کلیک، اتمیک) — `PayBatch`.
     * هر دو طرف پیش از نوشتن سنجیده می‌شوند و یا هر دو ذخیره می‌شوند
     * یا هیچ‌کدام.
     */
    public function payBatch(AccountBatchPaymentRequest $request, Order $order): JsonResponse
    {
        $order = $this->ownOrder($request, $order);
        $customer = $this->customer($request);

        $result = ($this->payBatch)(
            order: $order,
            customer: $customer,
            cheque: $request->chequeSide(),
            cash: $request->cashSide(),
            userId: $request->user()?->id,
            cheques: $request->chequeList(),
        );

        return ApiResponse::created([
            'cheque_payment' => $this->paymentPayload($result['cheque_payment']),
            'cheque_payments' => array_map($this->paymentPayload(...), $result['cheque_payments']),
            'credit_payment' => $this->paymentPayload($result['credit_payment']),
            'cash_payment' => $this->paymentPayload($result['cash_payment']),
        ]);
    }

    /** @return array{id: int, status: string, status_label: string}|null */
    private function paymentPayload(?Payment $payment): ?array
    {
        if ($payment === null) {
            return null;
        }

        return [
            'id' => $payment->id,
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
        ];
    }

    /**
     * سفارش مجدد: اقلام این سفارش به سبد مشتری اضافه می‌شود (جمع با آنچه هست).
     *
     * قیمت و موجودی از نو سنجیده می‌شود (سبد همیشه زنده قیمت می‌خورد)؛ کالایی که
     * دیگر فروخته نمی‌شود یا واحدش حذف شده، رد می‌شود و با دلیلش برمی‌گردد تا
     * مشتری بداند چه چیزی نیامد. چیزی ثبت نمی‌شود؛ مشتری سبد را می‌بیند و خودش
     * سفارش را نهایی می‌کند.
     */
    public function reorder(Request $request, Order $order): JsonResponse
    {
        $customer = $this->customer($request);
        $order = $this->ownOrder($request, $order);
        $order->loadMissing('lines');

        $cart = $this->session->open($customer, null)['cart'];

        $added = 0;
        $skipped = [];

        foreach ($order->lines as $line) {
            try {
                $item = $this->rules->item((string) $line->item_type, (int) $line->item_id);
                $unitId = $this->rules->unitId($item, $line->unit_id);

                $this->session->addItem($cart, $item->getMorphClass(), (int) $item->getKey(), $unitId, (int) $line->qty);
                $added++;
            } catch (ApiException $exception) {
                $skipped[] = ['name' => $line->item_name, 'reason' => $exception->getMessage()];
            }
        }

        $cart->touchActivity();

        return ApiResponse::ok([
            'added' => $added,
            'skipped' => $skipped,
            'cart_items' => $cart->items()->count(),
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
            throw ApiException::notFound('این سفارش پیدا نشد.');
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
