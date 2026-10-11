<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * جابجایی دستی دفتر مالکیت: تعدادی از یک تخصیص، از مالک/دسته‌ای به
 * مالک/دسته دیگر — فقط-درج. سود، کارمزد و اعتبار همان لحظه دوباره حساب
 * می‌شوند (در `ReassignAllocation`)، این ردیف فقط «چرا و توسط چه کسی».
 *
 * @see docs/SPEC.md بخش ۱۱
 *
 * @property int $id
 * @property int $order_line_id
 * @property int $from_stock_lot_id
 * @property int $from_owner_id
 * @property int $to_stock_lot_id
 * @property int $to_owner_id
 * @property int $qty
 * @property string $reason
 */
class OrderAllocationReassignment extends Model
{
    use LogsActivity;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'order_line_id',
        'from_stock_lot_id',
        'from_owner_id',
        'to_stock_lot_id',
        'to_owner_id',
        'qty',
        'reason',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['*'])->logOnlyDirty();
    }

    /**
     * @return BelongsTo<OrderLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class, 'order_line_id');
    }
}
