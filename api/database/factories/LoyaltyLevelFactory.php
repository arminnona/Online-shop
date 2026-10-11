<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\LoyaltyLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoyaltyLevel>
 */
class LoyaltyLevelFactory extends Factory
{
    protected $model = LoyaltyLevel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'سطح '.fake()->unique()->numberBetween(1, 9999),
            // از ۱ شروع می‌شود: صفر مال سطح پایه است و یکتاست.
            'min_points' => fake()->unique()->numberBetween(1, 1_000_000),
            'cheque_limit_rial' => 0,
            'ship_before_cheque_clears' => false,
            'sort' => 0,
        ];
    }

    public function atPoints(int $minPoints): static
    {
        return $this->state(fn (): array => ['min_points' => $minPoints]);
    }

    public function withChequeLimit(int $limitRial): static
    {
        return $this->state(fn (): array => ['cheque_limit_rial' => $limitRial]);
    }
}
