<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;

/**
 * پیدا کردن سبد یک درخواست — مشتری وارد‌شده یا مهمان.
 *
 * مهمان با یک **توکن** شناسایی می‌شود که در کوکی HttpOnly می‌نشیند.
 * دلیل اینکه از نشست (session) استفاده نمی‌کنیم: API بی‌حالت است و
 * مشتری ممکن است از اپ موبایل هم بیاید (همین API، فاز ۳)؛ توکن سبد در
 * هر دو حالت یکسان کار می‌کند.
 *
 * @see docs/SPEC.md بخش ۱ و ۱۲ — docs/DECISIONS.md تصمیم ۷۵
 */
final class CartSession
{
    /**
     * سبد موجود، یا null اگر هنوز ساخته نشده.
     *
     * برای خواندن است و چیزی نمی‌سازد: یک GET روی سبد خالی نباید ردیف
     * بسازد، وگرنه هر خزنده موتور جستجو یک سبد جا می‌گذاشت.
     */
    public function find(?Customer $customer, ?string $token): ?Cart
    {
        if ($customer !== null) {
            return Cart::query()->where('customer_id', $customer->id)->first();
        }

        if ($token === null || $token === '') {
            return null;
        }

        return Cart::query()->where('token', $token)->first();
    }

    /**
     * سبد موجود، یا تازه‌ساخته.
     *
     * برای مهمان، توکن تازه در خروجی می‌آید تا کنترلر کوکی را بنشاند.
     *
     * @return array{cart: Cart, token: string|null} توکن فقط وقتی پر است که تازه ساخته شده باشد
     */
    public function open(?Customer $customer, ?string $token): array
    {
        $existing = $this->find($customer, $token);

        if ($existing !== null) {
            return ['cart' => $existing, 'token' => null];
        }

        if ($customer !== null) {
            return [
                'cart' => Cart::query()->create([
                    'customer_id' => $customer->id,
                    'last_activity_at' => now(),
                ]),
                'token' => null,
            ];
        }

        $fresh = Cart::newToken();

        return [
            'cart' => Cart::query()->create([
                'token' => $fresh,
                'last_activity_at' => now(),
            ]),
            'token' => $fresh,
        ];
    }

    /**
     * سبد مهمان را به سبد مشتری منتقل می‌کند — هنگام ورود.
     *
     * مهمان کالا را در سبد گذاشته و بعد وارد شده است (SPEC بخش ۱:
     * «مهمان باید با کد پیامکی وارد شود»). اگر سبد مهمان را دور
     * بیندازیم، همان کاری که مشتری کرده بود از بین می‌رود.
     *
     * تعدادها **جمع** می‌شوند، نه جایگزین: اگر کالایی در هر دو سبد
     * باشد، مشتری دو بار خواسته است.
     */
    public function merge(string $token, Customer $customer): ?Cart
    {
        $guest = Cart::query()->with('items')->where('token', $token)->first();

        if ($guest === null) {
            return null;
        }

        return DB::transaction(function () use ($guest, $customer): Cart {
            $mine = Cart::query()->firstOrCreate(
                ['customer_id' => $customer->id],
                ['last_activity_at' => now()],
            );

            foreach ($guest->items as $item) {
                $row = CartItem::query()->firstOrNew([
                    'cart_id' => $mine->id,
                    'item_type' => $item->item_type,
                    'item_id' => $item->item_id,
                    'unit_id' => $item->unit_id,
                ]);

                $row->qty = ($row->qty ?? 0) + $item->qty;
                $row->save();
            }

            // سبد مهمان با همان توکن نباید دوباره قابل استفاده بماند،
            // وگرنه کالاها در هر ورود یک بار دیگر جمع می‌شوند.
            $guest->delete();

            $mine->touchActivity();

            return $mine->load('items');
        });
    }
}
