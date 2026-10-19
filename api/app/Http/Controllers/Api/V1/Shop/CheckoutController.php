<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Domain\Ordering\CartContents;
use App\Domain\Ordering\CartLine;
use App\Domain\Ordering\CartSession;
use App\Domain\Ordering\ChequeQuote;
use App\Domain\Ordering\PlaceOrder;
use App\Domain\Pricing\PaymentType;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Customer;
use App\Support\ApiResponse;
use App\Support\Digits;
use App\Support\ErrorCode;
use App\Support\PaymentInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * صفحه پرداخت و ثبت سفارش.
 *
 * برخلاف سبد، اینجا **ورود لازم است** (SPEC بخش ۱): مهمان کالا را در
 * سبد می‌گذارد ولی برای نهایی کردن خرید باید وارد شود.
 *
 * `show` همان چیزهایی را می‌دهد که SPEC بخش ۱۲ برای صفحه پرداخت
 * می‌خواهد: آدرس‌ها، هزینه ارسال، جمع مالیات و روش‌های پرداخت مجاز
 * گروه. «اعتباری که از این خرید می‌گیرید» در فاز ۲ اضافه می‌شود، چون
 * حسابش به تخصیص موجودی نیاز دارد و تخصیص در لحظه ثبت انجام می‌شود.
 *
 * @see docs/SPEC.md بخش ۱۲
 */
class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartSession $session,
        private readonly CartContents $contents,
        private readonly PlaceOrder $placeOrder,
        private readonly ChequeQuote $quote,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $cart = $this->session->find($customer, null);

        $lines = $cart === null ? [] : $this->contents->lines($cart, $customer);
        $totals = $this->contents->totals($lines);

        $customer->loadMissing(['group', 'addresses']);

        return ApiResponse::ok([
            'customer_name' => $customer->loadMissing('user')->user->name,
            'totals' => $totals,

            // نقدی در برابر چکی: جمع‌ها، اهلیت، سقف باقی‌مانده و مدت چک
            'cheque' => ($this->quote)($cart, $customer, $lines, $totals),

            // ردیف‌های مشکل‌دار جدا می‌آیند تا صفحه پرداخت بتواند پیش
            // از زدن دکمه هشدار بدهد، نه بعدش.
            'blocked_lines' => array_values(array_map(
                fn (CartLine $line): array => [
                    'name' => $line->item->getAttribute('name'),
                    'problem' => $line->problem,
                ],
                array_filter($lines, fn (CartLine $line): bool => ! $line->isBuyable()),
            )),

            'addresses' => $customer->addresses->map(fn (Address $address): array => [
                'id' => $address->id,
                'province' => $address->province,
                'city' => $address->city,
                'address' => $address->address,
                'postal_code' => $address->postal_code,
                'phone' => $address->phone,
                'is_default' => $address->is_default,
            ])->all(),

            'group' => [
                'name' => $customer->group->name,
                // چک فقط برای گروه‌هایی که اجازه دارند (SPEC بخش ۲).
                'allow_cheque' => $customer->group->allow_cheque,
                'allowed_methods' => PaymentInfo::allowedMethods($customer->group),
                'payment_deadline_hours' => $customer->group->payment_deadline_hours,
            ],
        ]);
    }

    public function place(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        if ($request->filled('cheque_portion_rial')) {
            $request->merge([
                'cheque_portion_rial' => Digits::toLatin((string) $request->input('cheque_portion_rial')),
            ]);
        }

        $validated = $request->validate([
            'payment_mode' => ['nullable', 'string', 'in:cash,cheque'],
            'cheque_portion_rial' => ['nullable', 'integer', 'min:0'],
            'address_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
            // نام خریدار: اگر حساب هنوز نام ندارد الزامی است.
            'customer_name' => [
                trim((string) $customer->loadMissing('user')->user->name) === '' ? 'required' : 'nullable',
                'string', 'min:3', 'max:100',
            ],
        ]);

        $sentName = trim((string) ($validated['customer_name'] ?? ''));

        if ($sentName !== '' && $sentName !== $customer->user->name) {
            $customer->user->forceFill(['name' => $sentName])->save();
        }

        $cart = $this->session->find($customer, null);

        if ($cart === null) {
            throw ApiException::unprocessable(ErrorCode::CART_EMPTY, 'سبد خرید خالی است.');
        }

        // هدر Idempotency-Key: تکرار همان درخواست همان سفارش را برمی‌گرداند.
        $key = trim((string) $request->header('Idempotency-Key', ''));

        if ($key !== '' && strlen($key) > 100) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'کلید Idempotency-Key حداکثر ۱۰۰ نویسه است.',
            );
        }

        $order = ($this->placeOrder)(
            cart: $cart,
            customer: $customer,
            address: $this->address($customer, $validated['address_id'] ?? null),
            note: $validated['note'] ?? null,
            idempotencyKey: $key === '' ? null : $key,
            paymentMode: PaymentType::from($validated['payment_mode'] ?? 'cash'),
            // سهم چکی را سیستم حساب می‌کند؛ فقط اگر صریح فرستاده شود سنجیده می‌شود.
            chequePortionRial: isset($validated['cheque_portion_rial']) ? (int) $validated['cheque_portion_rial'] : null,
        );

        $payload = [
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'stage' => $order->stage->value,
                'stage_label' => $order->stage->label(),
                'total_rial' => $order->total_rial,
                'payment_mode' => $order->payment_mode->value,
                'cheque_portion_rial' => $order->cheque_portion_rial,
                'cash_portion_rial' => $order->cashPortionRial(),
                'cheque_only' => $order->isChequeOnly(),
                'cheque_max_days' => $order->cheque_max_days,
                'payment_due_at' => $order->payment_due_at?->toIso8601String(),
            ],
        ];

        // سفارشی که پیشتر با همین کلید ساخته شده بود: ۲۰۰، نه ۲۰۱.
        return $order->wasRecentlyCreated
            ? ApiResponse::created($payload)
            : ApiResponse::ok($payload);
    }

    /**
     * آدرس باید **مال خود مشتری** باشد.
     *
     * بدون این بررسی، فرستادن یک شناسه دلخواه آدرس غریبه را روی سفارش
     * کپی می‌کرد — و آن کپی در فاکتور می‌نشست.
     */
    private function address(Customer $customer, ?int $addressId): ?Address
    {
        if ($addressId === null) {
            return null;
        }

        $address = Address::query()
            ->where('customer_id', $customer->id)
            ->find($addressId);

        if ($address === null) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'این آدرس در حساب شما نیست.',
                ['address_id' => ['آدرس انتخابی پیدا نشد.']],
            );
        }

        return $address;
    }

    /**
     * پروفایل خرید کاربر وارد‌شده.
     *
     * کارمند و شریک پروفایل مشتری ندارند و نمی‌توانند سفارش ثبت کنند؛
     * پیام روشن بهتر از خطای ۵۰۰ است.
     */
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
