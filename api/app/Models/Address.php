<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * آدرس مشتری.
 *
 * @see docs/SPEC.md بخش ۲
 *
 * @property int $id
 * @property int $customer_id
 * @property string $province
 * @property string $city
 * @property string $address
 * @property string|null $postal_code
 * @property string|null $phone
 * @property bool $is_default
 */
class Address extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'customer_id',
        'province',
        'city',
        'address',
        'postal_code',
        'phone',
        'is_default',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * تصویر آدرس برای ذخیره در سفارش. سفارش به این ردیف وصل نمی‌ماند تا
     * ویرایش بعدی آدرس، فاکتور قبلی را عوض نکند.
     *
     * @return array<string, string|null>
     */
    public function toSnapshot(): array
    {
        return [
            'province' => $this->province,
            'city' => $this->city,
            'address' => $this->address,
            'postal_code' => $this->postal_code,
            'phone' => $this->phone,
        ];
    }
}
