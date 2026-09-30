<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Identity\UserType;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * کاربر سیستم. سه نوع دارد و نوع، تعیین می‌کند کدام پنل را می‌بیند.
 *
 * ایمیل نداریم: ورود با موبایل و کد یک‌بارمصرف، یا نام کاربری و رمز.
 *
 * @see docs/SPEC.md بخش ۱
 *
 * @property int $id
 * @property string $name
 * @property string $mobile
 * @property string|null $username
 * @property string|null $password
 * @property UserType $type
 * @property bool $is_active
 * @property Carbon|null $last_login_at
 * @property-read Customer|null $customer
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'mobile',
        'username',
        'password',
        'type',
        'is_active',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'type' => UserType::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * @return HasOne<Customer, $this>
     */
    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class);
    }

    /**
     * کاربری که فقط با کد پیامکی وارد می‌شود رمز ندارد، پس ورود با رمز
     * برای او در دسترس نیست.
     */
    public function canLoginWithPassword(): bool
    {
        return $this->password !== null && $this->password !== '';
    }
}
