<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Catalog\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sku' => 'SKU-'.fake()->unique()->numberBetween(10000, 9999999),
            'name' => 'محصول '.fake()->unique()->numberBetween(1, 99999),
            'category_id' => Category::factory(),
            // واحد «عدد» بین محصول‌ها مشترک است، پس اگر ساخته شده همان.
            'unit_id' => Unit::query()->where('name', 'عدد')->value('id')
                ?? Unit::factory()->piece(),
            'status' => ProductStatus::Active,
            'is_tax_exempt' => false,
            'base_price_rial' => 1_000_000,
            'attributes' => [],
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['status' => ProductStatus::Draft]);
    }

    public function hidden(): static
    {
        return $this->state(fn (): array => ['status' => ProductStatus::Hidden]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['status' => ProductStatus::Archived]);
    }

    public function taxExempt(): static
    {
        return $this->state(fn (): array => ['is_tax_exempt' => true]);
    }

    public function inCategory(Category $category): static
    {
        return $this->state(fn (): array => ['category_id' => $category->id]);
    }

    /** قیمت پایه به ریال. */
    public function priced(int $rial): static
    {
        return $this->state(fn (): array => ['base_price_rial' => $rial]);
    }

    /** @param  array<string, mixed>  $values */
    public function withAttributes(array $values): static
    {
        return $this->state(fn (): array => ['attributes' => $values]);
    }
}
