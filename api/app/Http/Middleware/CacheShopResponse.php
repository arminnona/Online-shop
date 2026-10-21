<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Loyalty\ChequeEligibility;
use App\Support\ShopCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * کش کوتاه‌مدت پاسخ‌های عمومی کاتالوگ (صفحه اصلی، دسته، محصول، جستجو).
 *
 * خواندن کاتالوگ بیشترین ترافیک سایت است و پاسخش برای همهٔ مشتریانِ یک
 * گروه یکی است، پس یک بار ساخته می‌شود و چند ثانیه از Redis می‌آید. تست
 * بار: بدون کش هر درخواست صفحهٔ اصلی ~۱۷ پرسش دیتابیس بود.
 *
 * **دامنه** (پارامتر دوم) مشخص می‌کند پاسخ به چه کسی وابسته است:
 *
 *   `any`    به بیننده وابسته نیست (برند، فهرست دسته‌ها)؛ همه یک نسخه.
 *   `group`  فقط به گروه مشتری و اجازهٔ دیدن قیمت چکی وابسته است. کلید
 *            شامل هر دو است، پس قیمت یک گروه هرگز به گروه دیگر نمی‌رسد.
 *   `guest`  به خود مشتری وابسته است (سقف خرید ماهانه، اعتبار، علاقه‌مندی)
 *            و فقط برای مهمان کش می‌شود؛ مشتری وارد‌شده کش را دور می‌زند.
 *
 * **تازه‌شدن:** هر ذخیرهٔ مدل‌های کاتالوگ نسخهٔ کش را بالا می‌برد
 * (`ShopCache::bump`). کارهای انبوه که رویداد مدل نمی‌فرستند و تغییر
 * موجودی با همان TTL کوتاه تازه می‌شوند؛ موجودی در سبد و ثبت سفارش
 * دوباره سنجیده می‌شود، پس نمایش چند ثانیه کهنهٔ «موجود» خسارتی ندارد.
 *
 * فقط GET با پاسخ 200 و بی‌کوکی کش می‌شود.
 */
final class CacheShopResponse
{
    /** سقف طول رشتهٔ پرس‌وجو در کلید؛ بلندتر از آن کش نمی‌شود. */
    private const MAX_QUERY = 200;

    public function __construct(private readonly ChequeEligibility $eligibility) {}

    public function handle(Request $request, Closure $next, string $ttl = '30', string $scope = 'guest'): Response
    {
        if (! config('shop.response_cache.enabled') || ! $request->isMethod('GET')) {
            return $next($request);
        }

        $query = (string) $request->getQueryString();
        if (strlen($query) > self::MAX_QUERY) {
            return $next($request);
        }

        $viewer = $this->viewerKey($request, $scope);
        if ($viewer === null) {
            return $next($request)->header('X-Shop-Cache', 'BYPASS');
        }

        // پارامترهای مرتب‌شده: «a=1&b=2» و «b=2&a=1» یک کلید باشند.
        $params = $request->query();
        ksort($params);

        $key = ShopCache::key($request->path(), http_build_query($params), $viewer);

        $hit = ShopCache::store()->get($key);
        if (is_array($hit)) {
            return response($hit['body'], 200, ['Content-Type' => $hit['type'], 'X-Shop-Cache' => 'HIT']);
        }

        $response = $next($request);

        if ($response->getStatusCode() === 200 && $response->headers->getCookies() === []) {
            ShopCache::store()->put($key, [
                'body' => $response->getContent(),
                'type' => $response->headers->get('Content-Type', 'application/json'),
            ], (int) $ttl);
        }

        return $response->header('X-Shop-Cache', 'MISS');
    }

    /** null یعنی این بیننده در این دامنه کش نمی‌شود. */
    private function viewerKey(Request $request, string $scope): ?string
    {
        if ($scope === 'any') {
            return 'any';
        }

        $customer = $request->user()?->customer;

        // مهمان و کارمند بی‌مشتری هر دو گروه پیش‌فرض را می‌بینند.
        if ($customer === null) {
            return 'guest';
        }

        if ($scope === 'group') {
            return sprintf(
                'g%d-c%d-v%d',
                $customer->group_id,
                $this->eligibility->canSeeChequePrices($customer),
                $this->eligibility->canViewChequePrices($customer),
            );
        }

        return null;
    }
}
