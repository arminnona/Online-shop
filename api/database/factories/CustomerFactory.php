<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\LoyaltyLevel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            // اگر گروه پیش‌فرض ساخته شده باشد همان، وگرنه یک گروه تازه
            'group_id' => CustomerGroup::query()->where('is_default', true)->value('id')
                ?? CustomerGroup::factory(),
            'credit_rate_bp' => 0,
            // سطح پایه اگر وجود دارد (مایگریشن داده می‌سازدش)؛ وگرنه خالی،
            // که ستون اجازه می‌دهد و ChequeLimit به سطح پایه برمی‌گردد.
            'level_id' => LoyaltyLevel::query()->where('min_points', 0)->value('id'),
        ];
    }

    /** درصد اعتبار به درصد معمولی؛ داخل به صدم درصد تبدیل می‌شود. */
    public function withCreditRate(float $percent): static
    {
        return $this->state(fn (): array => [
            'credit_rate_bp' => (int) round($percent * 100),
        ]);
    }

    public function inGroup(CustomerGroup $group): static
    {
        return $this->state(fn (): array => ['group_id' => $group->id]);
    }
}
