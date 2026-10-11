<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CustomerGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * گروه مشتری: تعیین‌کننده قیمت، سقف و قوانین چک.
 *
 * @see docs/SPEC.md بخش ۲
 *
 * @property int $id
 * @property string $name
 * @property bool $is_default
 * @property bool $allow_cheque
 * @property bool $ship_before_cheque_clears
 * @property int $payment_deadline_hours
 * @property int $default_credit_rate_bp
 * @property int|null $default_credit_expiry_days
 */
class CustomerGroup extends Model
{
    /** @use HasFactory<CustomerGroupFactory> */
    use HasFactory, LogsActivity;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'is_default',
        'allow_cheque',
        'ship_before_cheque_clears',
        'payment_deadline_hours',
        'default_credit_rate_bp',
        'default_credit_expiry_days',
        'sort',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'allow_cheque' => 'boolean',
            'ship_before_cheque_clears' => 'boolean',
            'payment_deadline_hours' => 'integer',
            'default_credit_rate_bp' => 'integer',
            'default_credit_expiry_days' => 'integer',
            'sort' => 'integer',
        ];
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class, 'group_id');
    }

    /**
     * گروه «عمومی»: مهمان‌ها و مشتری‌های تازه در این گروه‌اند.
     *
     * نبودنش خطای پیکربندی است، نه حالت عادی؛ پس بی‌صدا رد نمی‌شود.
     *
     * @see docs/DECISIONS.md تصمیم ۳۳
     */
    public static function default(): self
    {
        $group = self::query()->where('is_default', true)->first();

        if ($group === null) {
            throw new RuntimeException(
                'گروه مشتری پیش‌فرض وجود ندارد. داده اولیه را اجرا کنید: php artisan db:seed'
            );
        }

        return $group;
    }

    /**
     * تغییر قوانین چک و مهلت پرداخت روی سفارش‌های بعدی اثر دارد، پس باید
     * ردپا داشته باشد.
     *
     * @see docs/SPEC.md بخش ۱۷
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'name',
                'is_default',
                'allow_cheque',
                'ship_before_cheque_clears',
                'payment_deadline_hours',
                'default_credit_rate_bp',
                'default_credit_expiry_days',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('customer_group');
    }
}
