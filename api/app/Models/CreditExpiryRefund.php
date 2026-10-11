<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * سودی که انقضای یک اعتبار خرید به مالک برگرداند.
 *
 * @see docs/ACCOUNTING.md بخش ۶ — app/Domain/Ledger/OwnerBalance.php
 *
 * @property int $id
 * @property int $owner_id
 * @property int $credit_entry_id
 * @property int $order_line_owner_share_id
 * @property int $amount_rial
 */
class CreditExpiryRefund extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'owner_id',
        'credit_entry_id',
        'order_line_owner_share_id',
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
}
