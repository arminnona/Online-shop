<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Support\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * تیکت پشتیبانی یک مشتری.
 *
 * @property int $id
 * @property int $customer_id
 * @property int|null $order_id
 * @property string $subject
 * @property TicketStatus $status
 * @property bool $unread_by_staff
 * @property bool $unread_by_customer
 * @property CarbonImmutable|null $last_message_at
 * @property CarbonImmutable|null $closed_at
 * @property-read Customer $customer
 * @property-read Order|null $order
 */
class Ticket extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'customer_id',
        'order_id',
        'subject',
        'status',
        'unread_by_staff',
        'unread_by_customer',
        'last_message_at',
        'closed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'unread_by_staff' => 'boolean',
            'unread_by_customer' => 'boolean',
            'last_message_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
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
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return HasMany<TicketMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }
}
