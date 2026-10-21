<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Banner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Banner>
 */
class BannerFactory extends Factory
{
    protected $model = Banner::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'بنر '.fake()->unique()->numberBetween(1, 99999),
            'link' => null,
            'desktop_path' => 'banner/'.fake()->uuid().'.webp',
            'desktop_width' => 2048,
            'desktop_height' => 768,
            'mobile_path' => null,
            'mobile_width' => null,
            'mobile_height' => null,
            'is_active' => true,
            'sort' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
