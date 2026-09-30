<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CustomerGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerGroup>
 */
class CustomerGroupFactory extends Factory
{
    protected $model = CustomerGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'گروه '.fake()->unique()->numberBetween(1, 9999),
            // پیش‌فرض false است: ایندکس یکتای دیتابیس اجازه دو گروه
            // پیش‌فرض را نمی‌دهد و factory نباید تصادفی آن را بشکند.
            'is_default' => false,
            'allow_cheque' => false,
            'ship_before_cheque_clears' => false,
            'payment_deadline_hours' => 72,
        ];
    }

    public function allowingCheque(bool $shipBeforeClears = false): static
    {
        return $this->state(fn (): array => [
            'allow_cheque' => true,
            'ship_before_cheque_clears' => $shipBeforeClears,
        ]);
    }
}
