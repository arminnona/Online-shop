<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * سهم یک مالک از هزینه یک اعتبار دستی — ثابت، هرگز عوض نمی‌شود.
 *
 * مانده بدهی ذخیره نشده: `amount_rial` منهای جمع
 * `unabsorbedCreditAbsorptions`. دلیلش در migration.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 *
 * @property int $id
 * @property int $owner_id
 * @property int $credit_entry_id
 * @property int $amount_rial
 * @property CarbonImmutable $created_at
 */
class UnabsorbedCreditCharge extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'owner_id',
        'credit_entry_id',
        'amount_rial',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_rial' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Owner, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }

    /**
     * @return BelongsTo<CreditEntry, $this>
     */
    public function creditEntry(): BelongsTo
    {
        return $this->belongsTo(CreditEntry::class);
    }

    /**
     * @return HasMany<UnabsorbedCreditAbsorption, $this>
     */
    public function absorptions(): HasMany
    {
        return $this->hasMany(UnabsorbedCreditAbsorption::class, 'charge_id');
    }
}
