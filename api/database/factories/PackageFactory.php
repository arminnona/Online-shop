<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Catalog\PackageShareMode;
use App\Domain\Catalog\ProductStatus;
use App\Models\Package;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Package>
 */
class PackageFactory extends Factory
{
    protected $model = Package::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'پکیج '.fake()->unique()->numberBetween(1, 99999),
            'status' => ProductStatus::Active,
            'base_price_rial' => 10_000_000,
            'share_mode' => PackageShareMode::Auto,
        ];
    }

    public function manualShares(): static
    {
        return $this->state(fn (): array => ['share_mode' => PackageShareMode::Manual]);
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['status' => ProductStatus::Draft]);
    }

    public function priced(int $rial): static
    {
        return $this->state(fn (): array => ['base_price_rial' => $rial]);
    }
}
