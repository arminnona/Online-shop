<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AttributeDefinition;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AttributeDefinition
 */
class AttributeDefinitionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AttributeDefinition $definition */
        $definition = $this->resource;

        return [
            'id' => $definition->id,
            'category_id' => $definition->category_id,
            'name' => $definition->name,
            'key' => $definition->key,
            'type' => $definition->type->value,
            'type_label' => $definition->type->label(),
            'options' => $definition->options,
            'unit_label' => $definition->unit_label,
            'is_required' => $definition->is_required,
            'is_filterable' => $definition->is_filterable,
            'sort' => $definition->sort,
            // در فهرست مشخصه‌های یک دسته، فرانت باید بداند کدام از دسته
            // بالاتر به ارث رسیده تا ویرایش را همان‌جا پیشنهاد ندهد.
            'is_inherited' => $this->isInherited($request, $definition),
        ];
    }

    /**
     * این مشخصه از دسته بالاتر آمده است، نه از دسته‌ای که فهرستش خواسته
     * شده.
     *
     * پارامتر مسیر با route binding یک مدل است، نه عدد. بیرون از مسیرهای
     * دسته (مثل فرم محصول) پارامتری نیست و مقدار null می‌ماند.
     */
    private function isInherited(Request $request, AttributeDefinition $definition): ?bool
    {
        $routeCategory = $request->route('category');

        $categoryId = match (true) {
            $routeCategory instanceof Category => $routeCategory->id,
            is_numeric($routeCategory) => (int) $routeCategory,
            default => null,
        };

        if ($categoryId === null) {
            return null;
        }

        return $definition->category_id !== $categoryId;
    }
}
