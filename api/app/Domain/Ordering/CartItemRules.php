<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Exceptions\ApiException;
use App\Models\Package;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\ErrorCode;
use Illuminate\Database\Eloquent\Model;

/**
 * قاعده‌های افزودن کالا به سبد؛ مشترک بین سبد فروشگاه و سبدی که ادمین
 * برای مشتری می‌بندد، تا دو نسخه از قاعده نباشد.
 */
final class CartItemRules
{
    /**
     * کالا را پیدا می‌کند و «اصلاً قابل فروش است؟» را می‌سنجد.
     *
     * بایگانی‌شده و پیش‌نویس حتی به سبد هم نمی‌روند. این بررسی در
     * `CartContents` هم هست، ولی آنجا برای ردیفی است که از قبل در سبد
     * بوده و کالایش بعداً بایگانی شده — دو موقعیت مختلف با دو پیام.
     */
    public function item(string $type, int $id): Model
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
    public function unitId(Model $item, mixed $unitId): ?int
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
}
