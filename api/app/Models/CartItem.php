<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * ردیف سبد. مبلغ ذخیره نمی‌شود؛ دلیلش در migration نوشته شده.
 *
 * @see docs/SPEC.md بخش ۱۲
 *
 * @property int $id
 * @property int $cart_id
 * @property string $item_type
 * @property int $item_id
 * @property int $qty
 * @property int|null $unit_id
 * @property string $payment_type `cash` یا `cheque`
 * @property int|null $cheque_days مدت چک (روز از امروز)؛ فقط ردیف چکی
 */
class CartItem extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'cart_id',
        'item_type',
        'item_id',
        'qty',
        'unit_id',
        'payment_type',
        'cheque_days',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['qty' => 'integer', 'cheque_days' => 'integer'];
    }

    /**
     * @return BelongsTo<Cart, $this>
     */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /**
     * محصول یا پکیج.
     *
     * @return MorphTo<Model, $this>
     */
    public function item(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
