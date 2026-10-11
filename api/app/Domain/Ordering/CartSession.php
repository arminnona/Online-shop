<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Models\Cart;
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
            // قفل سبد مهمان: دو ورود هم‌زمان با یک توکن، کالاها را دو بار جمع نکنند.
            $locked = Cart::query()->whereKey($guest->id)->lockForUpdate()->first();

            if ($locked === null) {
                return Cart::query()->firstOrCreate(
                    ['customer_id' => $customer->id],
                    ['last_activity_at' => now()],
                )->load('items');
            }

            $guest->load('items');

            $mine = Cart::query()->firstOrCreate(
                ['customer_id' => $customer->id],
                ['last_activity_at' => now()],
            );

            foreach ($guest->items as $item) {
                $this->addItem($mine, $item->item_type, $item->item_id, $item->unit_id, $item->qty);
            }

            // سبد مهمان با همان توکن نباید دوباره قابل استفاده بماند،
            // وگرنه کالاها در هر ورود یک بار دیگر جمع می‌شوند.
            $guest->delete();

            $mine->touchActivity();

            return $mine->load('items');
        });
    }

    /** سقف تعداد یک ردیف؛ همان سقف اعتبارسنجی درخواست. */
    public const MAX_QTY = 999999;

    /**
     * افزودن (جمع‌شدن) یک کالا در سبد، اتمیک و بدون ریسک ردیف تکراری.
     *
     * `INSERT ... ON CONFLICT` روی ایندکس یکتای عبارتی (`COALESCE(unit_id, 0)`)
     * کار می‌کند، پس دو افزودن هم‌زمان یا واحد خالی ردیف دوم نمی‌سازند.
     * جمع تعداد از `MAX_QTY` بالاتر نمی‌رود تا سرریز نشود.
     */
    public function addItem(Cart $cart, string $itemType, int $itemId, ?int $unitId, int $qty): void
    {
        $qty = max(1, min($qty, self::MAX_QTY));
        $now = now();

        DB::statement(
            'INSERT INTO cart_items (cart_id, item_type, item_id, unit_id, qty, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (cart_id, item_type, item_id, (COALESCE(unit_id, 0)))
             DO UPDATE SET qty = LEAST(cart_items.qty + EXCLUDED.qty, ?), updated_at = EXCLUDED.updated_at',
            [$cart->id, $itemType, $itemId, $unitId, $qty, $now, $now, self::MAX_QTY],
        );
    }
}
