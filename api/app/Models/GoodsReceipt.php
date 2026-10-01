<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * رسید ورود کالا.
 *
 * @see docs/SPEC.md بخش ۹
 *
 * @property int $id
 * @property int $warehouse_id
 * @property CarbonImmutable $received_at
 * @property string|null $note
 * @property int|null $created_by
 */
class GoodsReceipt extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'warehouse_id',
        'received_at',
        'note',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<GoodsReceiptLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** ارزش کل رسید به قیمت خرید، به ریال. */
    public function totalCostRial(): int
    {
        return $this->lines->sum(
            fn (GoodsReceiptLine $line): int => $line->qty * $line->unit_cost_rial
        );
    }
}
