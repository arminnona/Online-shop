<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * مدیریت درخت دسته‌بندی.
 *
 * بررسی دسترسی روی مسیرها با middleware `permission:` انجام می‌شود، نه
 * داخل متدها: این‌طوری در routes/api.php یک‌جا دیده می‌شود که هر
 * endpoint چه دسترسی‌ای می‌خواهد.
 *
 * @see docs/SPEC.md بخش ۳ و ۱۷
 */
class CategoryController extends Controller
{
    /**
     * کل درخت، یک‌جا.
     *
     * تعداد دسته‌ها در یک فروشگاه از چند صد بیشتر نمی‌شود، پس صفحه‌بندی
     * نمی‌کنیم: پنل برای نمایش درخت به همه ردیف‌ها نیاز دارد و گرفتن
     * صفحه‌به‌صفحه درخت را می‌شکند.
     */
    public function index(Request $request): JsonResponse
    {

        $categories = Category::query()
            ->withCount('products')
            // تصویر دسته در فهرست هم دیده می‌شود؛ بدون این، هر ردیف
            // یک پرسش اضافه می‌زد.
            ->with('primaryImage')
            ->when(
                $request->boolean('only_active'),
                fn ($query) => $query->where('is_active', true),
            )
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        return ApiResponse::ok(
            CategoryResource::collection($categories),
            ['total' => $categories->count()],
        );
    }

    public function show(Category $category): JsonResponse
    {

        $category->loadCount('products');
        $category->load('media');

        return ApiResponse::ok([
            'category' => new CategoryResource($category),
            'ancestor_ids' => $category->ancestorIds(),
        ]);
    }

    public function store(CategoryRequest $request): JsonResponse
    {

        $category = Category::query()->create($request->validatedAttributes());

        return ApiResponse::created(['category' => new CategoryResource($category)]);
    }

    public function update(CategoryRequest $request, Category $category): JsonResponse
    {

        $category->update($request->validatedAttributes());

        return ApiResponse::ok(['category' => new CategoryResource($category->fresh())]);
    }

    public function destroy(Category $category): JsonResponse
    {

        // پیام روشن بهتر از خطای کلید خارجی است: ادمین باید بداند اول چه
        // کاری کند.
        if ($category->children()->exists()) {
            throw ApiException::conflict(
                'این دسته زیرمجموعه دارد. اول زیرمجموعه‌ها را جابجا یا حذف کنید.',
                ErrorCode::CONFLICT,
            );
        }

        if ($category->products()->exists()) {
            throw ApiException::conflict(
                'این دسته محصول دارد. اول محصول‌ها را به دسته دیگری ببرید.',
                ErrorCode::CONFLICT,
            );
        }

        $category->delete();

        return ApiResponse::noContent();
    }

    /**
     * ترتیب نمایش چند دسته هم‌سطح را با هم ذخیره می‌کند.
     *
     * یک درخواست برای کل فهرست، نه یکی برای هر ردیف: جابجایی در پنل با
     * کشیدن انجام می‌شود و ترتیب همه ردیف‌ها با هم عوض می‌شود.
     */
    public function reorder(Request $request): JsonResponse
    {

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'exists:categories,id'],
            'items.*.sort' => ['required', 'integer', 'min:0', 'max:999999'],
        ], [
            'items.required' => 'فهرست ترتیب خالی است.',
        ]);

        DB::transaction(function () use ($validated): void {
            foreach ($validated['items'] as $item) {
                Category::query()->whereKey($item['id'])->update(['sort' => $item['sort']]);
            }
        });

        return ApiResponse::noContent();
    }
}
