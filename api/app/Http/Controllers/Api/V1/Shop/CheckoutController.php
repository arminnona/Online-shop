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
use App\Http\Controllers\Api\V1\Concerns\ReadsChequeInput;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Customer;
use App\Support\ApiResponse;
use App\Support\Digits;
use App\Support\ErrorCode;
use App\Support\IranId;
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
    use ReadsChequeInput;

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
            // کد ملی یا کد اقتصادی خریدار: روی فاکتور می‌آید و اجباری است؛ اگر قبلاً
            // ثبت شده باشد پیش‌پر می‌شود.
            'buyer_id' => [
                'national_id' => $customer->national_id,
                'economic_code' => $customer->economic_code,
                'required' => ! $this->hasBuyerId($customer),
            ],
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

        $this->normalizeCheques($request);

        if ($request->filled('buyer_id')) {
            $request->merge(['buyer_id' => preg_replace('/\D/', '', Digits::toLatin((string) $request->input('buyer_id'))) ?? '']);
        }

        $validated = $request->validate([
            'payment_mode' => ['nullable', 'string', 'in:cash,cheque'],
            'cheque_portion_rial' => ['nullable', 'integer', 'min:0'],
            'cheque_term_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'cheques' => ['nullable', 'array', 'max:100'],
            'cheques.*.amount_rial' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'cheques.*.due_date' => ['required', 'date_format:Y-m-d'],
            'cheques.*.sayad_id' => ['required', 'string', 'size:16'],
            'cheques.*.bank' => ['required', 'string', 'max:64'],
            'cheques.*.number' => ['nullable', 'string', 'max:32'],
            // عکس چک اجباری است: بررسی مبلغ، تاریخ و صیادی بدون آن ممکن نیست.
            'cheques.*.image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'address_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
            // نام خریدار: اگر حساب هنوز نام ندارد الزامی است.
            'customer_name' => [
                trim((string) $customer->loadMissing('user')->user->name) === '' ? 'required' : 'nullable',
                'string', 'min:3', 'max:100',
            ],
            // کد ملی یا کد اقتصادی: اجباری، مگر قبلاً در حساب ثبت شده باشد.
            'buyer_id_type' => [$this->hasBuyerId($customer) ? 'nullable' : 'required', 'in:national,economic'],
            'buyer_id' => [$this->hasBuyerId($customer) ? 'nullable' : 'required', 'string', 'max:20'],
        ], [
            'buyer_id_type.required' => 'کد ملی یا کد اقتصادی را انتخاب کنید.',
            'buyer_id.required' => 'کد ملی یا کد اقتصادی را وارد کنید.',
            'cheques.*.amount_rial.required' => 'مبلغ چک را وارد کنید.',
            'cheques.*.due_date.required' => 'تاریخ چک را وارد کنید.',
            'cheques.*.sayad_id.required' => 'شناسهٔ صیادی را وارد کنید.',
            'cheques.*.sayad_id.size' => 'شناسهٔ صیادی ۱۶ رقم است.',
            'cheques.*.bank.required' => 'بانک را انتخاب کنید.',
            'cheques.*.image.required' => 'عکس چک را بارگذاری کنید.',
            'cheques.*.image.image' => 'فقط تصویر JPG و PNG و WebP پذیرفته می‌شود.',
            'cheques.*.image.max' => 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.',
        ]);

        $this->saveBuyerId($customer, $validated['buyer_id_type'] ?? null, $validated['buyer_id'] ?? null);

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
            // با multipart (عکس چک) عدد به شکل متن می‌رسد.
            address: $this->address($customer, isset($validated['address_id']) ? (int) $validated['address_id'] : null),
            note: $validated['note'] ?? null,
            idempotencyKey: $key === '' ? null : $key,
            paymentMode: PaymentType::from($validated['payment_mode'] ?? 'cash'),
            // سهم چکی را سیستم حساب می‌کند؛ فقط اگر صریح فرستاده شود سنجیده می‌شود.
            chequePortionRial: isset($validated['cheque_portion_rial']) ? (int) $validated['cheque_portion_rial'] : null,
            chequeTermDays: isset($validated['cheque_term_days']) ? (int) $validated['cheque_term_days'] : null,
            cheques: $this->cheques($request, $validated['cheques'] ?? []),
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
                'cheque_term_days' => $order->cheque_term_days,
                'payment_due_at' => $order->payment_due_at?->toIso8601String(),
            ],
        ];

        // سفارشی که پیشتر با همین کلید ساخته شده بود: ۲۰۰، نه ۲۰۱.
        return $order->wasRecentlyCreated
            ? ApiResponse::created($payload)
            : ApiResponse::ok($payload);
    }

    private function hasBuyerId(Customer $customer): bool
    {
        return trim((string) $customer->national_id) !== '' || trim((string) $customer->economic_code) !== '';
    }

    /**
     * کد ملی یا اقتصادی ارسال‌شده را می‌سنجد و روی مشتری نگه می‌دارد تا فاکتور بیاید.
     */
    private function saveBuyerId(Customer $customer, ?string $type, ?string $value): void
    {
        if ($value === null || $value === '' || $type === null) {
            return;
        }

        $valid = $type === 'national' ? IranId::isNationalCode($value) : IranId::isEconomicCode($value);

        if (! $valid) {
            $message = $type === 'national'
                ? 'کد ملی معتبر نیست؛ ۱۰ رقم را درست وارد کنید.'
                : 'کد اقتصادی معتبر نیست؛ ۱۱ تا ۱۴ رقم را وارد کنید.';

            throw ApiException::unprocessable(ErrorCode::VALIDATION_FAILED, $message, ['buyer_id' => [$message]]);
        }

        $customer->update($type === 'national' ? ['national_id' => $value] : ['economic_code' => $value]);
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
