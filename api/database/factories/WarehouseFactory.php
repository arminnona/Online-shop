<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    protected $model = Warehouse::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'انبار '.fake()->unique()->numberBetween(1, 99999),
            // ایندکس یکتای شرطی اجازه دو انبار پیش‌فرض را نمی‌دهد، پس
            // factory نباید تصادفی آن را بشکند.
            'is_default' => false,
            'is_active' => true,
        ];
    }
}
