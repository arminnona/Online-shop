<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ordering\CreditAbsorptionSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * یک پرداخت جزئی یا کامل از بدهی «اعتبار جذب‌نشده» یک مالک.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 *
 * @property int $id
 * @property int $charge_id
 * @property int|null $order_line_owner_share_id
 * @property CreditAbsorptionSource $source
 * @property int $amount_rial
 * @property CarbonImmutable $created_at
 */
class UnabsorbedCreditAbsorption extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'charge_id',
        'order_line_owner_share_id',
        'source',
        'amount_rial',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => CreditAbsorptionSource::class,
            'amount_rial' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<UnabsorbedCreditCharge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(UnabsorbedCreditCharge::class, 'charge_id');
    }

    /**
     * @return BelongsTo<OrderLineOwnerShare, $this>
     */
    public function orderLineOwnerShare(): BelongsTo
    {
        return $this->belongsTo(OrderLineOwnerShare::class);
    }
}
