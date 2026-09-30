<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Identity\UserType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /** شماره‌های ساخته‌شده باید یکتا باشند، پس شمارنده نگه می‌داریم. */
    private static int $mobileCounter = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        self::$mobileCounter++;

        return [
            'name' => fake('fa_IR')->name(),
            // بازه 0912 0000 000 به بالا؛ یکتا و شکل درست
            'mobile' => sprintf('0912%07d', self::$mobileCounter),
            'username' => null,
            'password' => Hash::make('password'),
            'type' => UserType::Customer,
            'is_active' => true,
            // ردیف واقعی این ستون را دارد (null). بی آن، مدل ساخته‌شده
            // صفت را ندارد و حالت سخت‌گیر مدل‌ها روی خواندنش خطا می‌دهد.
            'remember_token' => null,
        ];
    }

    /** کاربری که فقط با کد پیامکی وارد می‌شود. */
    public function withoutPassword(): static
    {
        return $this->state(fn (): array => ['password' => null]);
    }

    public function staff(?string $username = null): static
    {
        return $this->state(fn (): array => [
            'type' => UserType::Staff,
            'username' => $username ?? 'staff'.self::$mobileCounter,
        ]);
    }

    public function partner(): static
    {
        return $this->state(fn (): array => ['type' => UserType::Partner]);
    }

    public function blocked(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
