<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Loyalty\PointsType;
use App\Models\Customer;
use App\Models\PointsEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * ردیف خام دفتر امتیاز، بدون قفل و بدون محاسبه‌ی سطح.
 *
 * تست‌هایی که رفتار `RecordPoints` را می‌سنجند خود آن را صدا بزنند؛
 * این factory فقط برای چیدن داده‌ی از-قبل-موجود است.
 *
 * @extends Factory<PointsEntry>
 */
class PointsEntryFactory extends Factory
{
    protected $model = PointsEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'points' => 10,
            'type' => PointsType::Purchase,
        ];
    }
}
