<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Identity\Permissions;
use App\Domain\Ordering\CartContents;
use App\Domain\Ordering\CartItemRules;
use App\Domain\Ordering\CartLine;
use App\Domain\Ordering\CartSession;
use App\Domain\Ordering\ChequeQuote;
use App\Domain\Ordering\CreditStatus;
use App\Domain\Ordering\OrderOverride;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\PlaceOrder;
use App\Domain\Payments\PaymentDocument;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PayOutstanding;
use App\Domain\Payments\RecordPayment;
use App\Domain\Pricing\PaymentType;
use App\Domain\Pricing\ResolvePrice;
use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\Concerns\ReadsChequeInput;
use App\Http\Controllers\Controller;
use App\Http\Resources\CartLinePayload;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Package;
use App\Models\Product;
use App\Support\ApiResponse;
use App\Support\Digits;
use App\Support\ErrorCode;
use App\Support\PaymentInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * ثبت سفارش برای مشتری — ادمین همه‌چیز را به‌جای مشتری انجام می‌دهد.
 *
 * ادمین روی **همان سبد و همان سفارشِ خود مشتری** کار می‌کند: اگر مشتری
 * سبدش را نیمه‌کاره گذاشته باشد، ادمین از همان‌جا ادامه می‌دهد؛ اگر سفارشی
 * منتظر پرداخت/چک باشد، در `open_orders` می‌آید و ادامه‌اش از صفحهٔ سفارش
 * است. هیچ قاعدهٔ قیمت، سقف یا موجودی اینجا دوباره نوشته نشده:
 * `CartContents`، `ChequeQuote` و `PlaceOrder` همان‌هایی‌اند که فروشگاه
 * استفاده می‌کند.
 *
 * عبور از حد استاندارد چک (سقف اعتبار، مدت، تاریخ، نرخ) با دسترسی جدا
 * (`orders.exceed_limits`) و فقط با تأیید صریح ممکن است؛ `PlaceOrder` هشدارها
 * را می‌سازد و تا `confirmed` نیاید سفارش ثبت نمی‌شود.
 *
 * @see docs/ADMIN_ORDER_DESK.md
 */
class CustomerOrderDeskController extends Controller
{
    use ReadsChequeInput;

    public function __construct(
        private readonly CartSession $session,
        private readonly CartContents $contents,
        private readonly CartItemRules $rules,
        private readonly ChequeQuote $quote,
        private readonly PlaceOrder $placeOrder,
        private readonly ResolvePrice $resolvePrice,
        private readonly RecordPayment $recordPayment,
        private readonly PayOutstanding $documents,
    ) {}

    /** جستجوی مشتری با نام یا موبایل. */
    public function customers(Request $request): JsonResponse
    {
        $term = trim(Digits::toLatin($request->string('q')->toString()));

        if (mb_strlen($term) < 2) {
            return ApiResponse::ok(['customers' => []]);
        }

        $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        $customers = Customer::query()
            ->with(['user', 'group'])
            ->whereHas('user', fn ($query) => $query
                ->where('name', 'ilike', $pattern)
                ->orWhere('mobile', 'ilike', $pattern))
            ->limit(10)
            ->get();

        return ApiResponse::ok([
            'customers' => $customers->map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'name' => $customer->user->displayName(),
                'mobile' => $customer->user->mobile,
                'group_name' => $customer->group->name,
            ])->all(),
        ]);
    }

    /** وضعیت میز کار مشتری: سبد، شرایط پرداخت، آدرس‌ها و سفارش‌های ناتمام. */
    public function show(Request $request, Customer $customer): JsonResponse
    {
        return ApiResponse::ok($this->deskPayload($request, $customer));
    }

    /** جستجوی کالا و پکیج برای افزودن به سبد، با قیمت همین مشتری. */
    public function items(Request $request, Customer $customer): JsonResponse
    {
        $term = trim($request->string('q')->toString());

        if (mb_strlen($term) < 2) {
            return ApiResponse::ok(['items' => []]);
        }

        $products = Product::query()
            ->visibleInShop()
            ->search($term)
            ->with(['unit', 'productUnits.unit'])
            ->orderBy('name')
            ->limit(10)
            ->get();

        $packages = Package::query()
            ->visibleInShop()
            ->search($term)
            ->orderBy('name')
            ->limit(5)
            ->get();

        $items = [];

        foreach ($products as $product) {
            $units = [['id' => $product->unit_id, 'name' => $product->unit->name, 'factor' => 1]];

            foreach ($product->productUnits as $row) {
                $units[] = ['id' => $row->unit_id, 'name' => $row->unit->name, 'factor' => $row->factor];
            }

            $items[] = [
                'item_type' => 'product',
                'item_id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'unit_price_rial' => $this->resolvePrice->for($product, $customer->group_id)->unitPriceRial,
                'units' => $units,
            ];
        }

        foreach ($packages as $package) {
            $items[] = [
                'item_type' => 'package',
                'item_id' => $package->id,
                'name' => $package->name,
                'sku' => $package->sku,
                'unit_price_rial' => $this->resolvePrice->for($package, $customer->group_id)->unitPriceRial,
                'units' => [],
            ];
        }

        return ApiResponse::ok(['items' => $items]);
    }

    public function addItem(Request $request, Customer $customer): JsonResponse
    {
        $request->merge(['qty' => Digits::toLatin((string) $request->input('qty', 1))]);

        $validated = $request->validate([
            'item_type' => ['required', 'string', 'in:product,package'],
            'item_id' => ['required', 'integer'],
            'qty' => ['required', 'integer', 'min:1', 'max:999999'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ]);

        $item = $this->rules->item($validated['item_type'], (int) $validated['item_id']);
        $unitId = $this->rules->unitId($item, $validated['unit_id'] ?? null);

        $cart = $this->session->open($customer, null)['cart'];

        $this->session->addItem($cart, $item->getMorphClass(), (int) $item->getKey(), $unitId, (int) $validated['qty']);
        $cart->touchActivity();

        return ApiResponse::ok($this->deskPayload($request, $customer));
    }

    /** تعداد یک ردیف؛ صفر یعنی حذف. */
    public function updateItem(Request $request, Customer $customer, CartItem $cartItem): JsonResponse
    {
        $cart = $this->ownedCart($customer, $cartItem);
        $qty = (int) Digits::toLatin((string) $request->input('qty', 0));

        if ($qty <= 0) {
            $cartItem->delete();
        } else {
            $request->merge(['qty' => $qty]);
            $request->validate(['qty' => ['required', 'integer', 'min:1', 'max:999999']]);

            $cartItem->update(['qty' => $qty]);
        }

        $cart->touchActivity();

        return ApiResponse::ok($this->deskPayload($request, $customer));
    }

    public function removeItem(Request $request, Customer $customer, CartItem $cartItem): JsonResponse
    {
        $cart = $this->ownedCart($customer, $cartItem);

        $cartItem->delete();
        $cart->touchActivity();

        return ApiResponse::ok($this->deskPayload($request, $customer));
    }

    public function clear(Request $request, Customer $customer): JsonResponse
    {
        $cart = $this->session->find($customer, null);

        if ($cart !== null) {
            $cart->items()->delete();
            $cart->touchActivity();
        }

        return ApiResponse::ok($this->deskPayload($request, $customer));
    }

    /** آدرس تازه برای مشتری (مشتری تلفنی ممکن است هنوز آدرس نداشته باشد). */
    public function addAddress(Request $request, Customer $customer): JsonResponse
    {
        $validated = $this->addressRules($request);

        $address = Address::query()->create([
            'customer_id' => $customer->id,
            ...$validated,
            'is_default' => ! $customer->addresses()->exists(),
        ]);

        return ApiResponse::created(['address' => ['id' => $address->id]]);
    }

    /**
     * پیش‌نمایش زنده: همان قاعده‌های ثبت، بدون نوشتن.
     *
     * خطای قاعده (مثلاً سقف) خطای HTTP نیست؛ در `error` می‌آید تا صفحه
     * عددهای قبلی را نگه دارد و پیام را کنار فرم نشان بدهد.
     */
    public function preview(Request $request, Customer $customer): JsonResponse
    {
        $this->fillDraftCheques($request);

        $input = $this->input($request, requireImage: false);
        $cart = $this->session->find($customer, null);

        if ($cart === null || $cart->items()->doesntExist()) {
            return ApiResponse::ok(['preview' => ['ok' => false, 'error' => 'سبد خرید خالی است.', 'notes' => []]]);
        }

        // دسترسی `exceed` خطای قاعده نیست؛ ۴۰۳ است و نباید در `error` پنهان شود.
        $override = $this->override($request, confirmed: false);

        try {
            $terms = $this->placeOrder->preview(
                $cart, $customer, $input['mode'], $input['portion'], $input['term_days'], $input['cheques'],
                $override,
            );
        } catch (ApiException $exception) {
            return ApiResponse::ok(['preview' => [
                'ok' => false,
                'error' => $exception->getMessage(),
                'errors' => $exception->errors,
                'notes' => [],
            ]]);
        }

        $total = (int) $terms['totals']['total_rial'];

        return ApiResponse::ok(['preview' => [
            'ok' => true,
            'error' => null,
            'total_rial' => $total,
            'items_gross_rial' => (int) $terms['totals']['items_gross_rial'],
            'shipping_rial' => (int) $terms['totals']['shipping_rial'],
            'cheque_portion_rial' => $terms['portion'],
            'cash_portion_rial' => max(0, $total - $terms['portion']),
            'term_days' => $terms['term_days'],
            'single_max_days' => $terms['standard_single_max_days'],
            'markup_percent' => $terms['markup_percent'],
            'notes' => $terms['notes'],
            'needs_confirmation' => $terms['notes'] !== [],
            'lines' => array_map(fn (CartLine $line): array => CartLinePayload::make($line), $terms['lines']),
        ]]);
    }

    /** ثبت نهایی سفارش از روی سبد مشتری. */
    public function place(Request $request, Customer $customer): JsonResponse
    {
        $input = $this->input($request, requireImage: false);
        $cart = $this->session->find($customer, null);

        if ($cart === null) {
            throw ApiException::unprocessable(ErrorCode::CART_EMPTY, 'سبد خرید خالی است.');
        }

        $key = trim((string) $request->header('Idempotency-Key', ''));

        if ($key !== '' && strlen($key) > 100) {
            throw ApiException::unprocessable(ErrorCode::VALIDATION_FAILED, 'کلید Idempotency-Key حداکثر ۱۰۰ نویسه است.');
        }

        $payments = $this->payments($request);
        $by = $this->override($request, confirmed: $request->boolean('confirmed'));
        $address = $this->resolveAddress($request, $customer);

        /*
         | سفارش و پرداخت‌های نقدیِ همان لحظه (فیش، کارت‌به‌کارت، اعتبار) یک تراکنش‌اند:
         | یا همه ثبت می‌شود یا هیچ. پرداخت‌ها همان `RecordPayment` صفحهٔ سفارش‌اند، پس
         | همان سقف‌ها را دارند (از سهم نقدی و بدهی بیشتر نمی‌شود).
         | اگر سفارش از تلاش قبلی (همان Idempotency-Key) بوده، پرداخت دوباره ثبت نمی‌شود.
         */
        $written = [];

        try {
            $order = DB::transaction(function () use ($cart, $customer, $address, $input, $key, $by, $payments, &$written): Order {
                $order = ($this->placeOrder)(
                    cart: $cart,
                    customer: $customer,
                    address: $address,
                    note: $input['note'],
                    idempotencyKey: $key === '' ? null : $key,
                    paymentMode: $input['mode'],
                    chequePortionRial: $input['portion'],
                    chequeTermDays: $input['term_days'],
                    cheques: $input['cheques'],
                    by: $by,
                );

                if ($order->wasRecentlyCreated) {
                    foreach ($payments as $row) {
                        $payment = ($this->recordPayment)(
                            order: $order,
                            method: $row['method'],
                            data: $row['data'],
                            userId: $by->userId,
                        );

                        if ($row['image'] !== null) {
                            $this->documents->attachDocument($payment, $row['image'], $written);
                        }
                    }
                }

                return $order;
            });
        } catch (Throwable $exception) {
            Storage::disk(PaymentDocument::DISK)->delete($written);

            throw $exception;
        }

        $created = $order->wasRecentlyCreated;
        $order = $order->fresh() ?? $order;

        $payload = ['order' => [
            'id' => $order->id,
            'number' => $order->number,
            'stage' => $order->stage->value,
            'stage_label' => $order->stage->label(),
            'total_rial' => $order->total_rial,
            'payment_mode' => $order->payment_mode->value,
            'cheque_portion_rial' => $order->cheque_portion_rial,
            'cheque_term_days' => $order->cheque_term_days,
            'beyond_standard' => $order->beyond_standard,
            'beyond_notes' => $order->beyond_notes ?? [],
        ]];

        return $created
            ? ApiResponse::created($payload)
            : ApiResponse::ok($payload);
    }

    /**
     * پرداخت‌های نقدیِ همراه ثبت سفارش: فیش، کارت‌به‌کارت یا اعتبار مشتری.
     *
     * @return list<array{method: PaymentMethod, data: array<string, mixed>, image: UploadedFile|null}>
     */
    private function payments(Request $request): array
    {
        $rows = $request->input('payments');

        if (is_array($rows)) {
            foreach ($rows as $index => $row) {
                if (is_array($row)) {
                    foreach (['amount_rial', 'card_last4'] as $field) {
                        if (isset($row[$field])) {
                            $rows[$index][$field] = preg_replace('/\D/', '', Digits::toLatin((string) $row[$field])) ?? '';
                        }
                    }
                }
            }

            $request->merge(['payments' => $rows]);
        }

        $validated = $request->validate([
            'payments' => ['nullable', 'array', 'max:10'],
            'payments.*.method' => ['required', 'string', 'in:receipt,card_transfer,credit'],
            'payments.*.amount_rial' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'payments.*.reference' => ['nullable', 'string', 'max:64'],
            'payments.*.card_last4' => ['nullable', 'string', 'size:4'],
            'payments.*.image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'payments.*.amount_rial.required' => 'مبلغ پرداخت را وارد کنید.',
            'payments.*.card_last4.size' => 'چهار رقم آخر کارت را وارد کنید.',
        ]);

        $list = [];

        foreach (array_values($validated['payments'] ?? []) as $index => $row) {
            $method = PaymentMethod::from((string) $row['method']);

            if ($method === PaymentMethod::CardTransfer && empty($row['card_last4'])) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    'برای کارت‌به‌کارت، چهار رقم آخر کارت لازم است.',
                    ["payments.{$index}.card_last4" => ['چهار رقم آخر کارت را وارد کنید.']],
                );
            }

            $image = $request->file("payments.{$index}.image");

            $list[] = [
                'method' => $method,
                'data' => array_filter([
                    'amount_rial' => (int) $row['amount_rial'],
                    'reference' => $row['reference'] ?? null,
                    'card_last4' => $method === PaymentMethod::CardTransfer ? ($row['card_last4'] ?? null) : null,
                ], fn (mixed $value): bool => $value !== null && $value !== ''),
                'image' => $image instanceof UploadedFile ? $image : null,
            ];
        }

        return $list;
    }

    /**
     * چک‌های نیمه‌تمام: پیش‌نمایش فقط مبلغ و تاریخ را می‌سنجد، پس صیادی و بانکِ
     * هنوز-نوشته‌نشده با مقدار موقت پر می‌شود تا هشدارِ تاریخ و مبلغ گم نشود.
     */
    private function fillDraftCheques(Request $request): void
    {
        $cheques = $request->input('cheques');

        if (! is_array($cheques)) {
            return;
        }

        foreach ($cheques as $index => $cheque) {
            if (! is_array($cheque)) {
                continue;
            }

            $sayad = preg_replace('/\D/', '', Digits::toLatin((string) ($cheque['sayad_id'] ?? ''))) ?? '';

            if (strlen($sayad) !== 16) {
                $cheques[$index]['sayad_id'] = '9'.str_pad((string) $index, 15, '0', STR_PAD_LEFT);
            }

            if (trim((string) ($cheque['bank'] ?? '')) === '') {
                $cheques[$index]['bank'] = 'ملی';
            }
        }

        $request->merge(['cheques' => $cheques]);
    }

    /**
     * فیلدهای مشترک پیش‌نمایش و ثبت.
     *
     * @return array{mode: PaymentType, portion: int|null, term_days: int|null, note: string|null, cheques: list<array{amount_rial: int, due_date: string, sayad_id: string, bank: string, number: string|null, image: UploadedFile|null}>}
     */
    private function input(Request $request, bool $requireImage): array
    {
        $this->normalizeCheques($request);

        $validated = $request->validate([
            'payment_mode' => ['nullable', 'string', 'in:cash,cheque'],
            'cheque_portion_rial' => ['nullable', 'integer', 'min:0'],
            'cheque_term_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'markup_percent' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'cheques' => ['nullable', 'array', 'max:100'],
            'cheques.*.amount_rial' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'cheques.*.due_date' => ['required', 'date_format:Y-m-d'],
            'cheques.*.sayad_id' => ['required', 'string', 'size:16'],
            'cheques.*.bank' => ['required', 'string', 'max:64'],
            'cheques.*.number' => ['nullable', 'string', 'max:32'],
            // ادمین چک را ممکن است هنوز نداشته باشد؛ عکسش را بعداً از صفحهٔ سفارش اضافه می‌کند.
            'cheques.*.image' => [$requireImage ? 'required' : 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'cheques.*.amount_rial.required' => 'مبلغ چک را وارد کنید.',
            'cheques.*.due_date.required' => 'تاریخ چک را وارد کنید.',
            'cheques.*.sayad_id.required' => 'شناسهٔ صیادی را وارد کنید.',
            'cheques.*.sayad_id.size' => 'شناسهٔ صیادی ۱۶ رقم است.',
            'cheques.*.bank.required' => 'بانک را انتخاب کنید.',
        ]);

        return [
            'mode' => PaymentType::from($validated['payment_mode'] ?? 'cash'),
            'portion' => isset($validated['cheque_portion_rial']) ? (int) $validated['cheque_portion_rial'] : null,
            'term_days' => isset($validated['cheque_term_days']) ? (int) $validated['cheque_term_days'] : null,
            'note' => $validated['note'] ?? null,
            'cheques' => $this->cheques($request, $validated['cheques'] ?? []),
        ];
    }

    /**
     * عبور از حد استاندارد فقط با دسترسی جدا؛ بدون آن، درخواست `exceed` رد می‌شود
     * (نه اینکه بی‌صدا نادیده گرفته شود).
     */
    private function override(Request $request, bool $confirmed): OrderOverride
    {
        $user = $request->user();
        $exceed = $request->boolean('exceed');

        if ($exceed && ! (bool) $user?->can(Permissions::ORDERS_EXCEED_LIMITS)) {
            throw ApiException::forbidden('برای عبور از حد استاندارد چک دسترسی ندارید.');
        }

        return new OrderOverride(
            userId: (int) $user?->id,
            exceed: $exceed,
            confirmed: $confirmed,
            markupPercent: $exceed && $request->filled('markup_percent') ? (float) $request->input('markup_percent') : null,
            allCheque: $exceed && $request->boolean('cheque_portion_all'),
        );
    }

    /** آدرس انتخابی (باید مال همین مشتری باشد) یا آدرس تازه‌ای که همراه درخواست آمده. */
    private function resolveAddress(Request $request, Customer $customer): ?Address
    {
        if ($request->filled('new_address')) {
            $validated = $this->addressRules($request, 'new_address.');

            return Address::query()->create([
                'customer_id' => $customer->id,
                ...$validated,
                'is_default' => ! $customer->addresses()->exists(),
            ]);
        }

        if (! $request->filled('address_id')) {
            return null;
        }

        $address = Address::query()
            ->where('customer_id', $customer->id)
            ->find((int) $request->input('address_id'));

        if ($address === null) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'این آدرس مال این مشتری نیست.',
                ['address_id' => ['آدرس انتخابی پیدا نشد.']],
            );
        }

        return $address;
    }

    /**
     * @return array{province: string, city: string, address: string, postal_code: string|null, phone: string|null}
     */
    private function addressRules(Request $request, string $prefix = ''): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            $prefix.'province' => ['required', 'string', 'max:64'],
            $prefix.'city' => ['required', 'string', 'max:64'],
            $prefix.'address' => ['required', 'string', 'max:500'],
            $prefix.'postal_code' => ['nullable', 'string', 'max:16'],
            $prefix.'phone' => ['nullable', 'string', 'max:20'],
        ]);

        /** @var array<string, mixed> $data */
        $data = $prefix === '' ? $validated : (array) ($validated['new_address'] ?? []);

        return [
            'province' => (string) ($data['province'] ?? ''),
            'city' => (string) ($data['city'] ?? ''),
            'address' => (string) ($data['address'] ?? ''),
            'postal_code' => isset($data['postal_code']) ? Digits::toLatin((string) $data['postal_code']) : null,
            'phone' => isset($data['phone']) ? Digits::toLatin((string) $data['phone']) : null,
        ];
    }

    /** ردیف باید در سبد همین مشتری باشد. */
    private function ownedCart(Customer $customer, CartItem $item): Cart
    {
        $cart = $this->session->find($customer, null);

        if ($cart === null || $item->cart_id !== $cart->id) {
            throw ApiException::unprocessable(ErrorCode::NOT_FOUND, 'این ردیف در سبد این مشتری نیست.');
        }

        return $cart;
    }

    /**
     * @return array<string, mixed>
     */
    private function deskPayload(Request $request, Customer $customer): array
    {
        $customer->loadMissing(['user', 'group', 'addresses']);

        $cart = $this->session->find($customer, null);
        $lines = $cart === null ? [] : $this->contents->lines($cart, $customer);
        $totals = $this->contents->totals($lines);

        $openOrders = Order::query()
            ->where('customer_id', $customer->id)
            ->whereIn('stage', OrderStage::awaitingPaymentValues())
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->filter(fn (Order $order): bool => $order->outstandingRial() > 0)
            ->map(fn (Order $order): array => [
                'id' => $order->id,
                'number' => $order->number,
                'stage_label' => $order->stage->label(),
                'total_rial' => $order->total_rial,
                'outstanding_rial' => $order->outstandingRial(),
                'payment_mode' => $order->payment_mode->value,
                'cheque_due_rial' => $order->chequeDueRial(),
                'cash_due_rial' => $order->cashDueRial(),
                'placed_at' => $order->placed_at->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->user->displayName(),
                'mobile' => $customer->user->mobile,
                'group' => [
                    'name' => $customer->group->name,
                    'allow_cheque' => $customer->group->allow_cheque,
                    'allowed_methods' => PaymentInfo::allowedMethods($customer->group),
                ],
            ],
            'cart' => [
                'id' => $cart?->id,
                'lines' => array_map(fn (CartLine $line): array => CartLinePayload::make($line), $lines),
                'totals' => $totals,
                // سبدی که مشتری خودش پر کرده، با زمان آخرین دست‌کاری
                'last_activity_at' => $cart?->last_activity_at?->toIso8601String(),
            ],
            'cheque' => ($this->quote)($cart, $customer, $lines, $totals),
            'addresses' => $customer->addresses->map(fn (Address $address): array => [
                'id' => $address->id,
                'province' => $address->province,
                'city' => $address->city,
                'address' => $address->address,
                'postal_code' => $address->postal_code,
                'phone' => $address->phone,
                'is_default' => $address->is_default,
            ])->all(),
            'open_orders' => $openOrders,
            'can_exceed' => (bool) $request->user()?->can(Permissions::ORDERS_EXCEED_LIMITS),
            // اعتبار قابل‌خرج مشتری، برای پرداخت بخش نقدی با اعتبار
            'credit_available_rial' => (int) $customer->creditEntries()
                ->where('status', CreditStatus::Available)
                ->sum('amount_rial'),
        ];
    }
}
