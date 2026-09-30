<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    protected $model = Unit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'واحد '.fake()->unique()->numberBetween(1, 99999),
            'symbol' => null,
            'sort' => 0,
        ];
    }

    public function piece(): static
    {
        return $this->state(fn (): array => ['name' => 'عدد', 'symbol' => 'ع']);
    }
}
