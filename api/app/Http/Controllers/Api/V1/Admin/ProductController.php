<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Catalog\BulkEditProducts;
use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Catalog\ProductAttributeValidator;
use App\Domain\Catalog\ProductStatus;
use App\Domain\Catalog\SaveProduct;
use App\Domain\Inventory\AllocationStrategyType;
use App\Domain\Pricing\SavePriceRows;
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
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
        private readonly SavePriceRows $priceHistory,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Product::query()
            ->with(['category', 'brand', 'unit', 'primaryImage'])
            ->search(mb_substr($request->string('q')->toString(), 0, 100));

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
        $product->load(['category', 'brand', 'unit', 'visibilityRules', 'productUnits.unit', 'media']);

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
        $product = DB::transaction(function () use ($request): Product {
            $created = $this->saveProduct->create(
                $request->productAttributes(),
                $request->has('attributes') ? ($request->input('attributes') ?? []) : null,
                $request->has('visible_group_ids') ? $this->intList($request->input('visible_group_ids')) : null,
                $request->has('sales_units') ? $this->salesUnits($request->input('sales_units')) : null,
            );

            // ردیف اول تاریخچه قیمت، تا نمودار قیمت از همان ابتدا کامل باشد.
            $this->priceHistory->recordInitialBase($created, (int) $created->base_price_rial);
            $this->priceHistory->recordChequeBaseChange($created, null, $created->base_cheque_price_rial);

            return $created;
        });

        $product->load(['category', 'brand', 'unit', 'visibilityRules', 'productUnits.unit']);

        return ApiResponse::created(['product' => new ProductResource($product)]);
    }

    public function update(ProductRequest $request, Product $product): JsonResponse
    {
        // دسترسی تغییر قیمت در `ProductRequest::authorize` سنجیده شده؛ این‌جا
        // فقط تاریخچه را از همان مسیر صفحه «قیمت‌ها» ثبت می‌کنیم.
        $oldPrice = (int) $product->base_price_rial;
        $oldChequePrice = $product->base_cheque_price_rial;

        $product = DB::transaction(function () use ($request, $product, $oldPrice, $oldChequePrice): Product {
            $saved = $this->saveProduct->update(
                $product,
                $request->productAttributes(),
                $request->has('attributes') ? ($request->input('attributes') ?? []) : null,
                $request->has('visible_group_ids') ? $this->intList($request->input('visible_group_ids')) : null,
                $request->has('sales_units') ? $this->salesUnits($request->input('sales_units')) : null,
            );

            $this->priceHistory->recordBaseChange($saved, $oldPrice, (int) $saved->base_price_rial);
            $this->priceHistory->recordChequeBaseChange($saved, $oldChequePrice, $saved->base_cheque_price_rial);

            return $saved;
        });

        $product->load(['category', 'brand', 'unit', 'visibilityRules', 'productUnits.unit']);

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
            'allocation_strategies' => array_map(
                static fn (AllocationStrategyType $strategy): array => [
                    'value' => $strategy->value,
                    'label' => $strategy->label(),
                ],
                AllocationStrategyType::cases(),
            ),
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
     * ویرایش گروهی: یک ستون روی چند محصول.
     *
     * تغییرها در کلید `changes` می‌آیند و نه در سطح اول بدنه، تا
     * «نفرستادن یک فیلد» معنای روشنی داشته باشد: دست نزن. اگر در سطح
     * اول بودند، `ids` هم یکی از فیلدها می‌شد و تفاوت «خالی کن» و
     * «کاری نداشته باش» گم می‌شد.
     *
     * پاسخ هم فهرست تغییریافته‌ها را می‌دهد و هم آن‌هایی را که رد شدند،
     * با دلیل هرکدام — انتشار گروهی می‌تواند به پیش‌نویسِ بی‌قیمت
     * بخورد و ادمین باید بداند کدام.
     *
     * @see docs/SPEC.md بخش ۴
     */
    public function bulk(Request $request, BulkEditProducts $bulk): JsonResponse
    {
        /*
         | فهرست ستون‌های مجاز، یک جا.
         |
         | ستونی که در این فهرست نیست **رد** می‌شود و بی‌صدا نادیده
         | گرفته نمی‌شود: درخواستی که `base_price_rial` می‌فرستد انتظار
         | دارد قیمت عوض شود، و پاسخ موفقِ بی‌اثر بدترین جواب است.
         | قیمت جای خودش را دارد (صفحه «قیمت‌ها و سقف‌ها») چون تاریخچه
         | و جشنواره و پله به آن وصل است.
         */
        $allowed = [
            'status',
            'category_id',
            'is_tax_exempt',
            'out_of_stock_behavior',
            'low_stock_threshold',
            'allocation_strategy',
            'visible_group_ids',
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.BulkEditProducts::MAX_IDS],
            'ids.*' => ['integer'],

            'changes' => [
                'required', 'array', 'min:1',
                function (string $attribute, mixed $value, Closure $fail) use ($allowed): void {
                    $unknown = array_diff(array_keys((array) $value), $allowed);

                    if ($unknown !== []) {
                        $fail('این ستون‌ها در ویرایش گروهی عوض نمی‌شوند: '.implode('، ', $unknown));
                    }
                },
            ],
            'changes.status' => ['sometimes', Rule::enum(ProductStatus::class)],
            'changes.category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'changes.is_tax_exempt' => ['sometimes', 'boolean'],
            'changes.out_of_stock_behavior' => ['sometimes', Rule::enum(OutOfStockBehavior::class)],
            'changes.low_stock_threshold' => ['sometimes', 'integer', 'min:0', 'max:999999'],
            'changes.allocation_strategy' => ['sometimes', Rule::enum(AllocationStrategyType::class)],
            'changes.visible_group_ids' => ['sometimes', 'array'],
            'changes.visible_group_ids.*' => ['integer', 'exists:customer_groups,id'],
        ]);

        /** @var list<int> $ids */
        $ids = array_values(array_map('intval', $data['ids']));

        /** @var array<string, mixed> $changes */
        $changes = $data['changes'] ?? [];

        $result = $bulk($ids, $changes);

        return ApiResponse::ok($result, [
            'changed_count' => count($result['changed']),
            'skipped_count' => count($result['skipped']),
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
