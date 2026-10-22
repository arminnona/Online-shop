<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BrandRequest;
use App\Http\Resources\MediaResource;
use App\Models\Brand;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * برندها در پنل ادمین (کنار دسته‌ها و مشخصات).
 *
 * فهرست کامل یک‌جا می‌آید (برندها چند ده تا هستند، نه هزار)، با تعداد
 * کالای هر برند و لوگو. لوگو با همان مسیر تصویر (`media/brand/{id}`)
 * بارگذاری می‌شود.
 *
 * حذف برند کالاها را حذف نمی‌کند؛ فقط برندشان خالی می‌شود.
 */
class BrandController extends Controller
{
    public function index(): JsonResponse
    {
        $brands = Brand::query()
            ->withCount('products')
            ->with('primaryImage')
            ->orderBy('sort')
            ->orderBy('name')
            ->get();

        return ApiResponse::ok([
            'brands' => $brands->map(fn (Brand $brand): array => $this->payload($brand))->all(),
        ]);
    }

    public function show(Brand $brand): JsonResponse
    {
        $brand->loadCount('products')->load(['primaryImage', 'media']);

        return ApiResponse::ok(['brand' => $this->payload($brand, withMedia: true)]);
    }

    public function store(BrandRequest $request): JsonResponse
    {
        $brand = Brand::query()->create($request->validatedAttributes());

        return ApiResponse::created(['brand' => $this->payload($brand->loadCount('products'))]);
    }

    public function update(BrandRequest $request, Brand $brand): JsonResponse
    {
        $brand->update($request->validatedAttributes());

        return ApiResponse::ok(['brand' => $this->payload($brand->loadCount('products')->load('primaryImage'))]);
    }

    public function destroy(Brand $brand): JsonResponse
    {
        $brand->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Brand $brand, bool $withMedia = false): array
    {
        return [
            'id' => $brand->id,
            'name' => $brand->name,
            'name_en' => $brand->name_en,
            'slug' => $brand->slug,
            'country' => $brand->country,
            'description' => $brand->description,
            'is_active' => $brand->is_active,
            'sort' => $brand->sort,
            'products_count' => (int) ($brand->products_count ?? 0),
            'logo' => $brand->logoPayload(),
            ...($withMedia ? ['media' => MediaResource::collection($brand->media)->resolve()] : []),
        ];
    }
}
