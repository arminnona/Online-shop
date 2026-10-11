<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account\Concerns;

use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Product;
use App\Support\ErrorCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * کمک‌های مشترک «نظر» و «علاقه‌مندی»: مشتریِ درخواست، و کالایی که آن
 * مشتری حق دیدنش را دارد.
 */
trait ResolvesCustomerItems
{
    /**
     * کاربر کارمند یا شریک پروفایل مشتری ندارد؛ جای خطای ۵۰۰ (دسترسی به
     * `null->id`) پاسخ ۴۰۳ روشن می‌گیرد.
     *
     * @throws ApiException
     */
    private function customerOf(Request $request): Customer
    {
        $customer = $request->user()?->customer;

        if ($customer === null) {
            throw ApiException::forbidden('این بخش فقط برای حساب مشتری است.');
        }

        return $customer;
    }

    /**
     * کالای فعال و قابل‌دیدن برای گروه این مشتری، وگرنه ۴۰۴ (نه ۴۰۳: وجود
     * کالای پنهان نباید لو برود).
     *
     * @param  class-string<Product>|class-string<Package>  $modelClass
     */
    private function visibleItem(string $modelClass, int $id, Customer $customer): Product|Package
    {
        /** @var Builder<Product>|Builder<Package> $query */
        $query = $modelClass::query()->visibleInShop()->whereKey($id);

        $query->visibleToGroup($customer->group_id);

        $item = $query->first();

        if ($item === null) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'این کالا پیدا نشد.', 404);
        }

        return $item;
    }
}
