<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Domain\Ordering\CartContents;
use App\Domain\Ordering\CartLine;
use App\Domain\Ordering\CartSession;
use App\Domain\Ordering\ChequeQuote;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\ApiResponse;
use App\Support\Digits;
use App\Support\ErrorCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * سبد خرید — برای مهمان و مشتری.
 *
 * مهمان با کوکی `cart_token` شناسایی می‌شود. کوکی **HttpOnly** است، پس
 * اسکریپت صفحه نمی‌تواند بخواندش؛ و `SameSite=Lax` تا از سایت دیگری
 * به سبد کسی چیزی اضافه نشود.
 *
 * هر پاسخ **کل سبد** را برمی‌گرداند، نه فقط ردیف عوض‌شده. دلیلش: قیمت
 * پله‌ای یعنی عوض شدن تعداد یک ردیف می‌تواند قیمت همان ردیف را عوض
 * کند، و جمع و مالیات و ارسال هم با هر تغییر جابجا می‌شوند. برگرداندن
 * یک ردیف، فرانت را وادار می‌کرد خودش حساب کند — همان جایی که دو
 * محاسبه موازی از هم جدا می‌افتند.
 *
 * @see docs/SPEC.md بخش ۱۲
 */
class CartController extends Controller
{
    /** نام کوکی سبد مهمان. */
    private const TOKEN_COOKIE = 'cart_token';

    /** کوکی سبد مهمان ۳۰ روز می‌ماند. */
    private const TOKEN_DAYS = 30;

    public function __construct(
        private readonly CartSession $session,
        private readonly CartContents $contents,
        private readonly ChequeQuote $quote,
    ) {}

    /** سبد فعلی. اگر سبدی نباشد، خالی برمی‌گردد و چیزی ساخته نمی‌شود. */
    public function show(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $cart = $this->session->find($customer, $request->cookie(self::TOKEN_COOKIE));

        if ($cart === null) {
            return ApiResponse::ok($this->emptyPayload());
        }

        return ApiResponse::ok($this->payload($cart, $customer));
    }

    public function add(Request $request): JsonResponse
    {
        $validated = $this->validateItem($request);

        $item = $this->findItem($validated['item_type'], (int) $validated['item_id']);
        $unitId = $this->checkUnit($item, $validated['unit_id'] ?? null);

        $customer = $this->customer($request);
        $opened = $this->session->open($customer, $request->cookie(self::TOKEN_COOKIE));
        $cart = $opened['cart'];

        /*
         | تعداد **جمع** می‌شود، نه جایگزین.
         |
         | «افزودن به سبد» دو بار یعنی مشتری دو بار خواسته است. برای
         | تعیین مستقیم تعداد، `update` هست.
         */
        $this->session->addItem(
            $cart,
            $item->getMorphClass(),
            (int) $item->getKey(),
            $unitId,
            (int) $validated['qty'],
        );

        $cart->touchActivity();

        return $this->respond($cart, $customer, $opened['token'], 201);
    }

    /** تعداد یک ردیف. تعداد صفر یعنی حذف. */
    public function update(Request $request, CartItem $cartItem): JsonResponse
    {
        $customer = $this->customer($request);
        $cart = $this->ownedCart($request, $cartItem, $customer);

        $qty = (int) Digits::toLatin((string) $request->input('qty', 0));

        if ($qty <= 0) {
            $cartItem->delete();
        } else {
            $request->merge(['qty' => $qty]);
            $request->validate(
                ['qty' => ['required', 'integer', 'min:1', 'max:999999']],
                ['qty.max' => 'تعداد بیش از حد مجاز است.'],
            );

            $cartItem->update(['qty' => $qty]);
        }

        $cart->touchActivity();

        return $this->respond($cart, $customer, null);
    }

    public function remove(Request $request, CartItem $cartItem): JsonResponse
    {
        $customer = $this->customer($request);
        $cart = $this->ownedCart($request, $cartItem, $customer);

        $cartItem->delete();
        $cart->touchActivity();

        return $this->respond($cart, $customer, null);
    }

    public function clear(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $cart = $this->session->find($customer, $request->cookie(self::TOKEN_COOKIE));

        if ($cart === null) {
            return ApiResponse::ok($this->emptyPayload());
        }

        $cart->items()->delete();
        $cart->touchActivity();

        return $this->respond($cart->load('items'), $customer, null);
    }

    /**
     * سبد مهمان را به سبد مشتری منتقل می‌کند.
     *
     * فرانت بعد از ورود موفق صدایش می‌زند. اینجا و نه داخل خود ورود:
     * ورود از چند راه انجام می‌شود (رمز، کد پیامکی) و هر سه نباید
     * منطق سبد را تکرار کنند.
     */
    public function adopt(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        if ($customer === null) {
            throw ApiException::forbidden('برای این کار باید وارد شوید.');
        }

        $token = $request->cookie(self::TOKEN_COOKIE);

        if (is_string($token) && $token !== '') {
            $this->session->merge($token, $customer);
        }

        $opened = $this->session->open($customer, null);

        // کوکی مهمان باید برود، وگرنه خروج از حساب سبد قدیمی را
        // برمی‌گرداند و مشتری فکر می‌کند سفارشش گم شده.
        return ApiResponse::ok($this->payload($opened['cart'], $customer))
            ->withCookie(Cookie::forget(self::TOKEN_COOKIE));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateItem(Request $request): array
    {
        $request->merge([
            'qty' => Digits::toLatin((string) $request->input('qty', 1)),
        ]);

        return $request->validate([
            'item_type' => ['required', 'string', 'in:product,package'],
            'item_id' => ['required', 'integer'],
            'qty' => ['required', 'integer', 'min:1', 'max:999999'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ], [
            'item_type.in' => 'نوع کالا باید محصول یا پکیج باشد.',
            'qty.min' => 'تعداد باید حداقل ۱ باشد.',
        ]);
    }

    /**
     * کالا را پیدا می‌کند و «اصلاً قابل فروش است؟» را می‌سنجد.
     *
     * بایگانی‌شده و پیش‌نویس حتی به سبد هم نمی‌روند. این بررسی در
     * `CartContents` هم هست، ولی آنجا برای ردیفی است که از قبل در سبد
     * بوده و کالایش بعداً بایگانی شده — دو موقعیت مختلف با دو پیام.
     */
    private function findItem(string $type, int $id): Model
    {
        $model = $type === 'package'
            ? Package::query()->find($id)
            : Product::query()->find($id);

        if ($model === null) {
            throw ApiException::unprocessable(
                ErrorCode::NOT_FOUND,
                'این کالا پیدا نشد.',
            );
        }

        if (! $model->status->isVisibleInShop()) {
            throw ApiException::unprocessable(
                ErrorCode::ITEM_NOT_PURCHASABLE,
                'این کالا برای فروش نیست.',
            );
        }

        return $model;
    }

    /**
     * واحد انتخابی باید یکی از واحدهای همین محصول باشد.
     *
     * بدون این بررسی، فرستادن یک واحد دلخواه ضریب ۱ می‌گرفت و مشتری
     * «۱ جعبه» را به قیمت «۱ عدد» می‌خرید.
     */
    private function checkUnit(Model $item, mixed $unitId): ?int
    {
        if ($unitId === null || $unitId === '') {
            return null;
        }

        $unitId = (int) $unitId;

        if (! $item instanceof Product) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'پکیج واحد فروش جداگانه ندارد.',
            );
        }

        // واحد پایه خود محصول همیشه مجاز است و ضریبش ۱ است.
        if ($unitId === $item->unit_id) {
            return $unitId;
        }

        $exists = ProductUnit::query()
            ->where('product_id', $item->id)
            ->where('unit_id', $unitId)
            ->exists();

        if (! $exists) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'این واحد فروش برای این کالا تعریف نشده است.',
            );
        }

        return $unitId;
    }

    /**
     * سبدی که این ردیف در آن است، اگر مال خود درخواست‌کننده باشد.
     *
     * بدون این، فرستادن شناسه یک ردیف دلخواه، سبد غریبه را عوض می‌کرد.
     * پاسخ ۴۰۴ است نه ۴۰۳: وجود یا نبود یک ردیف هم خودش اطلاعات است.
     */
    private function ownedCart(Request $request, CartItem $item, ?Customer $customer): Cart
    {
        $cart = $this->session->find($customer, $request->cookie(self::TOKEN_COOKIE));

        if ($cart === null || $item->cart_id !== $cart->id) {
            throw ApiException::unprocessable(
                ErrorCode::NOT_FOUND,
                'این ردیف در سبد شما نیست.',
            );
        }

        return $cart;
    }

    private function customer(Request $request): ?Customer
    {
        $user = $request->user();

        return $user === null ? null : Customer::query()->where('user_id', $user->id)->first();
    }

    private function respond(
        Cart $cart,
        ?Customer $customer,
        ?string $newToken,
        int $status = 200,
    ): JsonResponse {
        $response = ApiResponse::ok($this->payload($cart->load('items'), $customer), [], $status);

        if ($newToken !== null) {
            $response->withCookie(
                // HttpOnly و SameSite=Lax: نه اسکریپت صفحه بخواندش، نه
                // سایت دیگری از طرف کاربر سبد را عوض کند.
                cookie(self::TOKEN_COOKIE, $newToken, self::TOKEN_DAYS * 24 * 60,
                    null, null, null, true, false, 'lax'),
            );
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Cart $cart, ?Customer $customer): array
    {
        $lines = $this->contents->lines($cart, $customer);
        $totals = $this->contents->totals($lines);

        return [
            'cart' => [
                'id' => $cart->id,
                'lines' => array_map(fn (CartLine $line): array => $this->linePayload($line), $lines),
                'totals' => $totals,
                // مهمان سبد چکی ندارد: خرید چکی ورود می‌خواهد.
                'cheque' => $customer === null ? null : ($this->quote)($cart, $customer, $lines, $totals),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPayload(): array
    {
        return [
            'cart' => [
                'id' => null,
                'lines' => [],
                'totals' => $this->contents->totals([]),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function linePayload(CartLine $line): array
    {
        return [
            'id' => $line->cartItemId,
            'item_type' => $line->itemType,
            'item_id' => $line->item->getKey(),
            'name' => $line->item->getAttribute('name'),
            'slug' => $line->item->getAttribute('slug'),
            'qty' => $line->qty,
            'base_qty' => $line->baseQty,
            'factor' => $line->factor,
            'unit_id' => $line->unitId,
            'unit_name' => $line->unitName,

            // قیمت هر واحد انتخابی — همان عددی که مشتری می‌بیند
            'unit_price_rial' => $line->unitPriceRial(),
            'compare_at_rial' => $line->price->compareAtRial(),
            'price_source' => $line->price->source->value,
            'price_source_label' => $line->price->source->label(),

            // فقط برای مشتری مجاز به خرید چکی؛ جمع نقدی/چکی سبد در `cart.cheque`
            'cheque_price' => $line->chequePrice === null ? null : [
                'unit_price_rial' => $line->chequePrice->unitPriceRial * $line->factor,
                'max_cheque_days' => $line->chequePrice->maxChequeDays,
            ],

            'gross_rial' => $line->grossRial,
            'net_rial' => $line->netRial,
            'vat_rial' => $line->vatRial,

            'available' => $line->available,
            'problem' => $line->problem,
        ];
    }
}
