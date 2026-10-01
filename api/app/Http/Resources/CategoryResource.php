<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Category $category */
        $category = $this->resource;

        return [
            'id' => $category->id,
            'parent_id' => $category->parent_id,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'sort' => $category->sort,
            'is_active' => $category->is_active,
            'products_count' => $this->whenCounted('products'),

            // تصویر دسته در جدول `media` است، مثل محصول و پکیج.
            'media' => MediaResource::collection($this->whenLoaded('media')),

            // فهرست‌ها فقط همین را لازم دارند، نه گالری کامل.
            'primary_image' => $this->whenLoaded(
                'primaryImage',
                fn (): ?array => $category->primaryImage === null
                    ? null
                    : (new MediaResource($category->primaryImage))->resolve(),
            ),
            'children' => self::collection($this->whenLoaded('children')),
        ];
    }
}
