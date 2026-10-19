<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * انبار. در این نسخه یک ردیف دارد و در رابط کاربری دیده نمی‌شود.
 *
 * @see docs/SPEC.md بخش ۹
 *
 * @property int $id
 * @property string $name
 * @property bool $is_default
 * @property bool $is_active
 */
class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use HasFactory;

    use LogsActivity;

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_default' => false,
        'is_active' => true,
    ];

    /** @var list<string> */
    protected $fillable = ['name', 'is_default', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    /**
     * انبار پیش‌فرض. نبودنش خطای پیکربندی است، نه حالت عادی.
     */
    public static function default(): self
    {
        $warehouse = self::query()->where('is_default', true)->first();

        if ($warehouse === null) {
            throw new RuntimeException(
                'انبار پیش‌فرض وجود ندارد. داده اولیه را اجرا کنید: php artisan db:seed'
            );
        }

        return $warehouse;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'is_default', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('warehouse');
    }
}
