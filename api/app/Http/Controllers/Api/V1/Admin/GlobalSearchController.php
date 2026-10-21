<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Identity\Permissions;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Package;
use App\Models\Product;
use App\Support\ApiResponse;
use App\Support\Digits;
use App\Support\Like;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * جستجوی سراسری پنل (Ctrl+K): با شمارهٔ سفارش، نام یا موبایل مشتری، یا نام و کد کالا
 * مستقیم به صفحهٔ مربوط برو.
 *
 * هر گروه فقط برای کسی می‌آید که دسترسی آن بخش را دارد؛ پنهان کردن گروه در فرانت
 * امنیت نیست، پس سرور اصلاً نتیجه‌اش را نمی‌سازد. عمداً سبک است (چند ردیف از هر
 * گروه، فقط عنوان و پیوند): جایگزین صفحه‌های فهرست نیست، میان‌بر است.
 */
class GlobalSearchController extends Controller
{
    private const PER_GROUP = 6;

    public function __invoke(Request $request): JsonResponse
    {
        $term = trim(mb_substr(Digits::toLatin($request->string('q')->toString()), 0, 100));

        if (mb_strlen($term) < 2) {
            return ApiResponse::ok(['groups' => []]);
        }

        $user = $request->user();

        // مشتری و حساب بی‌دسترسی حتی یک پاسخ خالی هم نمی‌گیرند: این مسیر ابزار کارمند است.
        if (! ($user?->can(Permissions::ORDERS_VIEW) || $user?->can(Permissions::CUSTOMERS_VIEW) || $user?->can(Permissions::CATALOG_VIEW))) {
            throw ApiException::forbidden('برای این بخش دسترسی ندارید.');
        }

        $like = Like::contains($term);
        $groups = [];

        if ($user->can(Permissions::ORDERS_VIEW)) {
            $orders = Order::query()
                ->with('customer.user')
                ->where('number', 'ilike', $like)
                ->orderByDesc('id')
                ->limit(self::PER_GROUP)
                ->get();

            $groups[] = [
                'key' => 'orders',
                'label' => 'سفارش‌ها',
                'items' => $orders->map(fn (Order $order): array => [
                    'id' => $order->id,
                    'title' => $order->number,
                    'subtitle' => $order->customer->user->displayName().' · '.$order->stage->label(),
                    'href' => '/admin/orders?q='.$order->number,
                ])->all(),
            ];
        }

        if ($user->can(Permissions::CUSTOMERS_VIEW)) {
            $customers = Customer::query()
                ->with('user')
                ->whereHas('user', fn ($query) => $query
                    ->where('name', 'ilike', $like)
                    ->orWhere('mobile', 'ilike', $like))
                ->orderByDesc('id')
                ->limit(self::PER_GROUP)
                ->get();

            $groups[] = [
                'key' => 'customers',
                'label' => 'مشتری‌ها',
                'items' => $customers->map(fn (Customer $customer): array => [
                    'id' => $customer->id,
                    'title' => $customer->user->displayName(),
                    'subtitle' => $customer->user->mobile,
                    'href' => '/admin/customers?open='.$customer->id,
                ])->all(),
            ];
        }

        if ($user->can(Permissions::CATALOG_VIEW)) {
            $products = Product::query()
                ->notArchived()
                ->search($term)
                ->orderBy('name')
                ->limit(self::PER_GROUP)
                ->get(['id', 'name', 'sku']);

            $packages = Package::query()
                ->notArchived()
                ->search($term)
                ->orderBy('name')
                ->limit(3)
                ->get(['id', 'name']);

            $groups[] = [
                'key' => 'products',
                'label' => 'کالاها',
                'items' => [
                    ...$products->map(fn (Product $product): array => [
                        'id' => $product->id,
                        'title' => $product->name,
                        'subtitle' => (string) $product->sku,
                        'href' => '/admin/products?edit='.$product->id,
                    ])->all(),
                    ...$packages->map(fn (Package $package): array => [
                        'id' => $package->id,
                        'title' => $package->name,
                        'subtitle' => 'پکیج',
                        'href' => '/admin/packages',
                    ])->all(),
                ],
            ];
        }

        // گروه خالی را نمی‌فرستیم تا پالت «چیزی نیست» را خودش بسازد.
        return ApiResponse::ok([
            'groups' => array_values(array_filter($groups, static fn (array $group): bool => $group['items'] !== [])),
        ]);
    }
}
