<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Exceptions\ApiException;
use App\Models\Category;
use App\Models\Product;
use App\Support\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * ذخیره محصول به‌همراه رابطه‌هایش.
 *
 * محصول و واحدها و گروه‌های مجاز در **یک تراکنش** ذخیره می‌شوند: محصولی
 * که واحد فروشش نیمه‌ذخیره شده باشد در فاکتور اشتباه حساب می‌کند.
 *
 * @see docs/SPEC.md بخش ۴
 */
final readonly class SaveProduct
{
    public function __construct(
        private ProductAttributeValidator $attributes,
        private CatalogDefaults $defaults,
    ) {}

    /**
     * @param  array<string, mixed>  $data  فیلدهای خود محصول
     * @param  array<string, mixed>|null  $attributeValues  مقدار مشخصه‌ها
     * @param  list<int>|null  $visibleGroupIds  گروه‌های مجاز؛ خالی یعنی همه
     * @param  list<array{unit_id: int, factor: int}>|null  $salesUnits
     */
    public function create(
        array $data,
        ?array $attributeValues = null,
        ?array $visibleGroupIds = null,
        ?array $salesUnits = null,
    ): Product {
        return DB::transaction(function () use ($data, $attributeValues, $visibleGroupIds, $salesUnits): Product {
            $product = new Product;

            /*
             | پیش‌فرض اول، داده فرم بعد.
             |
             | فرم این فیلدها را نمی‌پرسد، ولی اگر روزی فرستاده شوند
             | (ویرایش گروهی، ورود اکسل) باید برنده باشند — پس ترتیب
             | همین است و نه برعکس.
             */
            $product->fill($this->defaults->forNewProduct());
            $product->fill($data);

            $this->applyAttributes($product, $attributeValues);

            $product->save();

            $this->syncVisibility($product, $visibleGroupIds);
            $this->syncSalesUnits($product, $salesUnits);

            return $product;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $attributeValues
     * @param  list<int>|null  $visibleGroupIds
     * @param  list<array{unit_id: int, factor: int}>|null  $salesUnits
     */
    public function update(
        Product $product,
        array $data,
        ?array $attributeValues = null,
        ?array $visibleGroupIds = null,
        ?array $salesUnits = null,
    ): Product {
        return DB::transaction(function () use ($product, $data, $attributeValues, $visibleGroupIds, $salesUnits): Product {
            $product->fill($data);

            $this->applyAttributes($product, $attributeValues);

            $product->save();

            $this->syncVisibility($product, $visibleGroupIds);
            $this->syncSalesUnits($product, $salesUnits);

            return $product->fresh() ?? $product;
        });
    }

    /**
     * @param  array<string, mixed>|null  $values
     */
    private function applyAttributes(Product $product, ?array $values): void
    {
        $becomesComplete = $product->status->requiresCompleteData()
            && $product->isDirty(['status', 'category_id']);

        // انتشار: همان شرط «انتشار گروهی» — دسته، واحد و قیمت بیشتر از صفر.
        if ($product->status === ProductStatus::Active
            && $product->isDirty(['status', 'category_id', 'unit_id', 'base_price_rial'])) {
            $missing = $this->missingForPublish($product);

            if ($missing !== null) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    $missing,
                    ['status' => [$missing]],
                );
            }
        }

        // null یعنی «این بخش از فرم فرستاده نشده»، پس مقدار قبلی می‌ماند —
        // مگر دسته یا وضعیت عوض شده باشد که باید مقدار فعلی دوباره
        // سنجیده شود (مشخصه اجباری دسته تازه، یا انتشار پیش‌نویس).
        if ($values === null) {
            if ($becomesComplete && $product->category_id !== null) {
                $values = $product->attributeValues();
            } else {
                return;
            }
        }

        $categoryId = $product->category_id;

        if ($categoryId === null) {
            // بدون دسته، مشخصه‌ای تعریف‌شده نیست که اعتبارسنجی شود. این
            // حالت فقط برای پیش‌نویس ناقص پیش می‌آید.
            $product->setAttributeValues([]);

            return;
        }

        $category = Category::query()->findOrFail($categoryId);

        $product->setAttributeValues(
            $this->attributes->validate(
                $category,
                $values,
                ! $product->status->requiresCompleteData(),
            ),
        );
    }

    private function missingForPublish(Product $product): ?string
    {
        if ($product->category_id === null) {
            return 'دسته ندارد و بدون دسته منتشر نمی‌شود.';
        }

        if ($product->unit_id === null) {
            return 'واحد فروش ندارد.';
        }

        if ($product->base_price_rial <= 0) {
            return 'قیمت پایه باید بیشتر از صفر باشد تا منتشر شود.';
        }

        return null;
    }

    /**
     * @param  list<int>|null  $groupIds
     */
    private function syncVisibility(Product $product, ?array $groupIds): void
    {
        if ($groupIds === null) {
            return;
        }

        $product->visibilityRules()->delete();

        foreach (array_unique($groupIds) as $groupId) {
            $product->visibilityRules()->create(['group_id' => $groupId]);
        }
    }

    /**
     * @param  list<array{unit_id: int, factor: int}>|null  $salesUnits
     */
    private function syncSalesUnits(Product $product, ?array $salesUnits): void
    {
        if ($salesUnits === null) {
            return;
        }

        $product->productUnits()->delete();

        foreach ($salesUnits as $sort => $row) {
            $product->productUnits()->create([
                'unit_id' => $row['unit_id'],
                'factor' => $row['factor'],
                'sort' => $sort,
            ]);
        }
    }
}
