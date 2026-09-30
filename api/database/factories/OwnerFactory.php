<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Inventory\OwnerType;
use App\Models\Owner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Owner>
 */
class OwnerFactory extends Factory
{
    protected $model = Owner::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'شریک '.fake()->unique()->numberBetween(1, 99999),
            'type' => OwnerType::Regular,
            'commission_rate_bp' => 0,
            'core_share_bp' => 0,
            'is_active' => true,
        ];
    }

    /** شریک اصلی، با درصد سهم به درصد معمولی. */
    public function core(float $sharePercent = 100.0): static
    {
        return $this->state(fn (): array => [
            'type' => OwnerType::Core,
            'core_share_bp' => (int) round($sharePercent * 100),
            'commission_rate_bp' => 0,
        ]);
    }

    /** شریک عادی، با درصد کارمزد به درصد معمولی. */
    public function regular(float $commissionPercent): static
    {
        return $this->state(fn (): array => [
            'type' => OwnerType::Regular,
            'commission_rate_bp' => (int) round($commissionPercent * 100),
            'core_share_bp' => 0,
        ]);
    }
}
