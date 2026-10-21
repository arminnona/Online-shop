<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account;

use App\Domain\Inventory\FreeStock;
use App\Domain\Pricing\ResolvePrice;
use App\Http\Controllers\Api\V1\Account\Concerns\ResolvesCustomerItems;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * علاقه‌مندی‌های مشتری (لایک محصول).
 */
class WishlistController extends Controller
{
    use ResolvesCustomerItems;

    public function __construct(
        private readonly ResolvePrice $resolver,
        private readonly FreeStock $freeStock,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $this->customerOf($request);

        // کالایی که بعداً غیرفعال یا از گروه این مشتری پنهان شده، در فهرست نمی‌آید.
        $products = $customer->wishlistProducts()
            ->visibleInShop()
            ->visibleToGroup($customer->group_id)
            ->with(['primaryImage', 'priceRows', 'festival'])
            ->orderByDesc('wishlist_items.created_at')
            ->get();

        $prices = $this->resolver->forMany($products, $customer->group_id, 1);
        $stock = $this->freeStock->forSingleSale($products->modelKeys());

        return ApiResponse::ok(['items' => $products->map(function (Product $product) use ($prices, $stock): array {
            $price = $prices[$product->id];
            $free = $stock[$product->id] ?? 0;

            return [
                'id' => $product->id,
                'type' => 'product',
                'name' => $product->name,
                'slug' => $product->slug,
                // قیمت گروه مشتری، نه قیمت پایه
                'unit_price_rial' => $price->unitPriceRial,
                'compare_at_rial' => $price->compareAtRial(),
                'base_price_rial' => $product->base_price_rial,
                'is_available' => $free > 0,
                'stock_label' => $free > 0 ? 'موجود' : 'ناموجود',
                'image_url' => $product->primaryImage?->url(),
                // نشان «چک»: برای همه، فقط می‌گوید کالا طرح چک دارد.
                'cheque' => $this->resolver->chequePlan($product) !== null,
            ];
        })->all()]);
    }

    public function store(Request $request, Product $product): JsonResponse
    {
        $customer = $this->customerOf($request);

        $this->visibleItem(Product::class, $product->id, $customer);

        $customer->wishlistProducts()->syncWithoutDetaching([
            $product->id => ['created_at' => now()],
        ]);

        return ApiResponse::ok(['liked' => true]);
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        $customer = $this->customerOf($request);

        // برداشتن همیشه مجاز است، حتی اگر کالا بعداً پنهان شده باشد.
        $customer->wishlistProducts()->detach($product->id);

        return ApiResponse::ok(['liked' => false]);
    }
}
