<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * یک تنظیم سراسری که ادمین عوض می‌کند.
 *
 * برای خواندن و نوشتن از `App\Support\Settings` استفاده کنید، نه مستقیم
 * از این مدل: آن کلاس مقدارها را در یک درخواست یک بار می‌خواند و
 * پیش‌فرض‌ها را از `config/shop.php` می‌گیرد.
 *
 * @see docs/SPEC.md بخش ۸
 *
 * @property string $key
 * @property mixed $value
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = ['key', 'value'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
