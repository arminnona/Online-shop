<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Catalog\AttributeType;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\AttributeDefinitionResource;
use App\Models\AttributeDefinition;
use App\Models\Category;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use App\Support\Slug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * مشخصه‌های یک دسته.
 *
 * @see docs/SPEC.md بخش ۳
 */
class AttributeDefinitionController extends Controller
{
    /**
     * مشخصه‌های این دسته، به‌همراه مشخصه‌های به‌ارث‌رسیده از اجداد.
     *
     * فرم محصول به همین فهرست کامل نیاز دارد، وگرنه مشخصه‌هایی که دسته
     * والد تعریف کرده در فرم نمی‌آیند.
     */
    public function index(Category $category): JsonResponse
    {
        $own = $category->attributeDefinitions()->get();
        $inherited = $category->inheritedAttributeDefinitions();

        // تعریف خود دسته بر تعریف به‌ارث‌رسیده با همان کلید مقدم است.
        $ownKeys = $own->pluck('key')->all();
        $effective = $inherited
            ->reject(fn (AttributeDefinition $d): bool => in_array($d->key, $ownKeys, true))
            ->concat($own)
            ->values();

        return ApiResponse::ok([
            'own' => AttributeDefinitionResource::collection($own),
            'inherited' => AttributeDefinitionResource::collection($inherited),
            'effective' => AttributeDefinitionResource::collection($effective),
        ]);
    }

    public function store(Request $request, Category $category): JsonResponse
    {
        $validated = $this->validateDefinition($request, $category, null);

        $definition = $category->attributeDefinitions()->create($validated);

        return ApiResponse::created([
            'attribute' => new AttributeDefinitionResource($definition),
        ]);
    }

    public function update(Request $request, Category $category, AttributeDefinition $attribute): JsonResponse
    {
        $this->guardBelongsTo($category, $attribute);

        $validated = $this->validateDefinition($request, $category, $attribute);

        /*
         | کلید بعد از ساخته شدن عوض نمی‌شود: مقدار مشخصه‌ها در ستون jsonb
         | محصول با همین کلید ذخیره شده و تغییر آن، مقدارهای ثبت‌شده را
         | بی‌صاحب می‌کند.
         */
        unset($validated['key']);

        $attribute->update($validated);

        return ApiResponse::ok([
            'attribute' => new AttributeDefinitionResource($attribute->fresh()),
        ]);
    }

    public function destroy(Category $category, AttributeDefinition $attribute): JsonResponse
    {
        $this->guardBelongsTo($category, $attribute);

        $attribute->delete();

        return ApiResponse::noContent();
    }

    /** فهرست نوع‌های مشخصه، برای پر کردن فرم پنل. */
    public function types(): JsonResponse
    {
        return ApiResponse::ok(
            array_map(
                static fn (AttributeType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'needs_options' => $type->needsOptions(),
                ],
                AttributeType::cases(),
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validateDefinition(
        Request $request,
        Category $category,
        ?AttributeDefinition $existing,
    ): array {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'key' => [
                'nullable', 'string', 'max:64', 'regex:/^[a-z0-9-]+$/',
                Rule::unique('attribute_definitions', 'key')
                    ->where('category_id', $category->id)
                    ->ignore($existing?->id),
            ],
            'type' => ['required', Rule::enum(AttributeType::class)],
            'options' => ['nullable', 'array', 'max:100'],
            'options.*' => ['required', 'string', 'max:120'],
            'unit_label' => ['nullable', 'string', 'max:32'],
            'is_required' => ['nullable', 'boolean'],
            'is_filterable' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999999'],
        ], [
            'name.required' => 'نام مشخصه را وارد کنید.',
            'type.required' => 'نوع مشخصه را انتخاب کنید.',
            'key.regex' => 'کلید فقط می‌تواند حرف انگلیسی کوچک، رقم و خط تیره باشد.',
            'key.unique' => 'این کلید در همین دسته قبلاً استفاده شده است.',
        ]);

        $type = AttributeType::from($validated['type']);

        // «انتخاب از لیست» بدون گزینه یعنی فرمی که هیچ‌وقت پر نمی‌شود.
        if ($type->needsOptions() && ($validated['options'] ?? []) === []) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'برای این نوع مشخصه باید حداقل یک گزینه تعریف کنید.',
                ['options' => ['حداقل یک گزینه لازم است.']],
            );
        }

        if (! $type->needsOptions()) {
            $validated['options'] = null;
        }

        if (($validated['key'] ?? null) === null || $validated['key'] === '') {
            unset($validated['key']);
        } else {
            $validated['key'] = Slug::make($validated['key']);
        }

        return $validated;
    }

    private function guardBelongsTo(Category $category, AttributeDefinition $attribute): void
    {
        // مشخصه به‌ارث‌رسیده باید در دسته‌ای که تعریفش کرده ویرایش شود،
        // وگرنه ادمین ناخواسته تعریف دسته والد را برای همه عوض می‌کند.
        if ($attribute->category_id !== $category->id) {
            throw ApiException::conflict(
                'این مشخصه از دسته بالاتر به ارث رسیده و باید در همان دسته ویرایش شود.',
                ErrorCode::CONFLICT,
                ['owner_category_id' => $attribute->category_id],
            );
        }
    }
}
