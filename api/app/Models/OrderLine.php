<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Pricing\PaymentType;
use App\Domain\Pricing\PriceSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * ردیف سفارش. نام و کد کالا نسخه ثابت‌اند.
 *
 * @see docs/SPEC.md بخش ۱۲
 *
 * @property int|null $cheque_days روزی که قیمت چکی این ردیف برایش حساب شد
 * @property float|null $cheque_percent درصد افزوده‌ی چک روی قیمت نقد
 * @property int $id
 * @property int $order_id
 * @property string $item_type
 * @property int $item_id
 * @property string $item_name
 * @property string|null $item_sku
 * @property int $qty
 * @property int $base_qty
 * @property int $factor
 * @property int|null $unit_id
 * @property string|null $unit_name
 * @property int $unit_price_rial
 * @property int|null $compare_at_rial
 * @property PriceSource $price_source
 * @property PaymentType $price_type
 * @property int $gross_rial
 * @property int $net_rial
 * @property int $vat_rial
 * @property int|null $credit_cap_per_unit_rial
 * @property int $earned_credit_rial
 */
class OrderLine extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'item_type',
        'item_id',
        'item_name',
        'item_sku',
        'qty',
        'returned_qty',
        'base_qty',
        'factor',
        'unit_id',
        'unit_name',
        'unit_price_rial',
        'compare_at_rial',
        'price_source',
        'price_type',
        'cheque_days',
        'cheque_percent',
        'gross_rial',
        'net_rial',
        'vat_rial',
        'credit_cap_per_unit_rial',
        'credit_rate_bp',
        'earned_credit_rial',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_source' => PriceSource::class,
            'price_type' => PaymentType::class,
            'cheque_days' => 'integer',
            'cheque_percent' => 'float',
            'qty' => 'integer',
            'returned_qty' => 'integer',
            'base_qty' => 'integer',
            'factor' => 'integer',
            'unit_price_rial' => 'integer',
            'compare_at_rial' => 'integer',
            'gross_rial' => 'integer',
            'net_rial' => 'integer',
            'vat_rial' => 'integer',
            'credit_cap_per_unit_rial' => 'integer',
            'credit_rate_bp' => 'integer',
            'earned_credit_rial' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return HasMany<OrderLineShare, $this>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(OrderLineShare::class);
    }

    /**
     * @return HasMany<OrderAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(OrderAllocation::class);
    }

    /**
     * @return HasMany<OrderLineOwnerShare, $this>
     */
    public function ownerShares(): HasMany
    {
        return $this->hasMany(OrderLineOwnerShare::class);
    }

    /**
     * @return HasMany<OrderLineReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(OrderLineReturn::class);
    }

    /** تعداد باقی‌مانده پس از کسر مرجوعی‌ها. */
    public function remainingQty(): int
    {
        return $this->qty - $this->returned_qty;
    }

    /**
     * محصول یا پکیج — اگر هنوز حذف نشده باشد.
     *
     * @return MorphTo<Model, $this>
     */
    public function item(): MorphTo
    {
        return $this->morphTo();
    }

    /** قیمت هر واحد **انتخابی** — همان عددی که در فاکتور می‌آید. */
    public function unitPriceForUnitRial(): int
    {
        return $this->unit_price_rial * $this->factor;
    }
}
