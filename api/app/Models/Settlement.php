<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * تسویه با شریک — فقط-درج.
 *
 * مانده طلب شریک ذخیره نمی‌شود، از این جمع می‌آید: جمع
 * `order_line_owner_shares.final_profit_rial` منهای جمع همین مبلغ‌ها.
 * مبلغ مثبت یعنی پرداخت به شریک؛ منفی یعنی شریک برگرداند.
 *
 * @see docs/SPEC.md بخش ۱۸ — «شرکا و تسویه‌ها»
 *
 * @property int $id
 * @property int $owner_id
 * @property int $amount_rial
 * @property string|null $method
 * @property string|null $reference
 * @property string|null $reason
 */
class Settlement extends Model
{
    use LogsActivity;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'owner_id',
        'amount_rial',
        'method',
        'reference',
        'reason',
        'idempotency_key',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_rial' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['*'])->logOnlyDirty();
    }

    /**
     * @return BelongsTo<Owner, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }
}
