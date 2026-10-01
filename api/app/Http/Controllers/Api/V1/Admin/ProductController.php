<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Catalog\ProductAttributeValidator;
use App\Domain\Catalog\ProductStatus;
use App\Domain\Catalog\SaveProduct;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Http\Resources\AttributeDefinitionResource;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * مدیریت محصولات.
 *
 * فرم یک صفحه است و چهار فیلد اجباری دارد، ولی API باید بتواند بقیه
 * ستون‌ها را هم بگیرد (ویرایش گروهی، ورود اکسل، تغییر تک‌فیلدی از
 * فهرست). پس درخواست update فقط فیلدهایی را عوض می‌کند که **فرستاده
 * شده‌اند** و بقیه دست‌نخورده می‌مانند.
 *
 * @see docs/SPEC.md بخش ۴
 */
class ProductController extends Controller
{
    public function __construct(
        private readonly SaveProduct $saveProduct,
        private readonly ProductAttributeValidator $attributeValidator,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Product::query()
            ->with(['category', 'unit', 'primaryImage'])
            ->search($request->string('q')->toString());

        if ($request->filled('category_id')) {
            $category = Category::query()->findOrFail($request->integer('category_id'));

            // فهرست یک دسته باید محصولات زیرمجموعه‌ها را هم نشان بدهد،
            // وگرنه ادمین فکر می‌کند دسته خالی است.
            $query->whereIn('category_id', $category->descendantIds());
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        } else {
            // بایگانی‌شده‌ها به‌صورت پیش‌فرض در فهرست کاری نمی‌آیند.
            $query->notArchived();
        }

        $products = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $products->setCollection(
                $products->getCollection()->map(
                    fn (Product $product): array => (new ProductResource($product))->resolve(),
                ),
            ),
        );
    }

    public function show(Product $product): JsonResponse
    {
        $product->load(['category', 'unit', 'visibilityRules', 'productUnits.unit', 'media']);

        return ApiResponse::ok([
            'product' => new ProductResource($product),
            // فرم به تعریف مشخصه‌های دسته نیاز دارد تا مرحله ۲ را بسازد.
            'attribute_definitions' => AttributeDefinitionResource::collection(
                $this->attributeValidator->definitionsFor($product->category),
            ),
        ]);
    }

    public function store(ProductRequest $request): JsonResponse
    {
        $product = $this->saveProduct->create(
            $request->productAttributes(),
            $request->has('attributes') ? ($request->input('attributes') ?? []) : null,
            $request->has('visible_group_ids') ? $this->intList($request->input('visible_group_ids')) : null,
            $request->has('sales_units') ? $this->salesUnits($request->input('sales_units')) : null,
        );

        $product->load(['category', 'unit', 'visibilityRules', 'productUnits.unit']);

        return ApiResponse::created(['product' => new ProductResource($product)]);
    }

    public function update(ProductRequest $request, Product $product): JsonResponse
    {
        $product = $this->saveProduct->update(
            $product,
            $request->productAttributes(),
            $request->has('attributes') ? ($request->input('attributes') ?? []) : null,
            $request->has('visible_group_ids') ? $this->intList($request->input('visible_group_ids')) : null,
            $request->has('sales_units') ? $this->salesUnits($request->input('sales_units')) : null,
        );

        $product->load(['category', 'unit', 'visibilityRules', 'productUnits.unit']);

        return ApiResponse::ok(['product' => new ProductResource($product)]);
    }

    /**
     * بایگانی کردن، به‌جای حذف.
     *
     * محصولی که در سفارشی آمده باشد هیچ‌وقت حذف نمی‌شود: فاکتورهای قبلی
     * و ردیف‌های دفتر مالی به آن ارجاع دارند. بایگانی همان کار را برای
     * ادمین انجام می‌دهد بدون آنکه تاریخ را خراب کند.
     */
    public function destroy(Product $product): JsonResponse
    {
        if ($product->status === ProductStatus::Archived) {
            throw ApiException::conflict(
                'این محصول از قبل بایگانی شده است.',
                ErrorCode::CONFLICT,
            );
        }

        $product->update(['status' => ProductStatus::Archived]);

        return ApiResponse::ok(['product' => new ProductResource($product->fresh())]);
    }

    /**
     * داده‌های لازم برای ساختن فرم: وضعیت‌ها، رفتار ناموجودی، روش‌های
     * کسر موجودی و مشخصه‌های یک دسته.
     */
    public function formOptions(Request $request): JsonResponse
    {
        $definitions = [];

        if ($request->filled('category_id')) {
            $category = Category::query()->findOrFail($request->integer('category_id'));
            $definitions = $this->attributeValidator->definitionsFor($category);
        }

        return ApiResponse::ok([
            'statuses' => array_map(
                static fn (ProductStatus $status): array => [
                    'value' => $status->value,
                    'label' => $status->label(),
                ],
                ProductStatus::cases(),
            ),
            'out_of_stock_behaviors' => array_map(
                static fn (OutOfStockBehavior $behavior): array => [
                    'value' => $behavior->value,
                    'label' => $behavior->label(),
                ],
                OutOfStockBehavior::cases(),
            ),
            'allocation_strategies' => config('shop.allocation_strategies'),
            'attribute_definitions' => AttributeDefinitionResource::collection($definitions),

            /*
             | گروه‌های مشتری، برای فیلد «گروه‌های مجاز برای دیدن».
             |
             | فهرست **خالی** در آن فیلد یعنی «همه گروه‌ها»، نه «هیچ
             | گروه» (SPEC بخش ۴). همین معنا در فرم هم نوشته می‌شود،
             | وگرنه ادمین فکر می‌کند کالا را مخفی کرده است.
             */
            'customer_groups' => CustomerGroup::query()
                ->orderBy('sort')
                ->orderBy('id')
                ->get()
                ->map(static fn (CustomerGroup $group): array => [
                    'id' => $group->id,
                    'name' => $group->name,
                ])
                ->all(),
        ]);
    }

    /**
     * @return list<int>
     */
    private function intList(mixed $value): array
    {
        return is_array($value) ? array_values(array_map('intval', $value)) : [];
    }

    /**
     * @return list<array{unit_id: int, factor: int}>
     */
    private function salesUnits(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_map(
            static fn (array $row): array => [
                'unit_id' => (int) $row['unit_id'],
                'factor' => (int) $row['factor'],
            ],
            $value,
        ));
    }
}
