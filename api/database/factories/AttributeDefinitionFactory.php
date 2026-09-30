<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Catalog\AttributeType;
use App\Models\AttributeDefinition;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttributeDefinition>
 */
class AttributeDefinitionFactory extends Factory
{
    protected $model = AttributeDefinition::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name' => 'مشخصه '.fake()->unique()->numberBetween(1, 99999),
            'type' => AttributeType::Text,
            'options' => null,
            'is_required' => false,
            'is_filterable' => false,
            'sort' => 0,
        ];
    }

    /** @param  list<string>  $options */
    public function select(array $options): static
    {
        return $this->state(fn (): array => [
            'type' => AttributeType::Select,
            'options' => $options,
        ]);
    }

    /** @param  list<string>  $options */
    public function multiselect(array $options): static
    {
        return $this->state(fn (): array => [
            'type' => AttributeType::Multiselect,
            'options' => $options,
        ]);
    }

    public function number(?string $unitLabel = null): static
    {
        return $this->state(fn (): array => [
            'type' => AttributeType::Number,
            'unit_label' => $unitLabel,
        ]);
    }

    public function boolean(): static
    {
        return $this->state(fn (): array => ['type' => AttributeType::Boolean]);
    }

    public function required(): static
    {
        return $this->state(fn (): array => ['is_required' => true]);
    }

    public function filterable(): static
    {
        return $this->state(fn (): array => ['is_filterable' => true]);
    }
}
