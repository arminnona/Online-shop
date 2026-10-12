<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * یک پیام در تیکت — از مشتری یا از کارمند.
 *
 * @property int $id
 * @property int $ticket_id
 * @property string $author customer | staff
 * @property int|null $user_id
 * @property string $body
 * @property int|null $media_id
 * @property string $via site | telegram
 * @property-read Ticket $ticket
 * @property-read Media|null $attachment
 * @property-read User|null $user
 */
class TicketMessage extends Model
{
    public const AUTHOR_CUSTOMER = 'customer';

    public const AUTHOR_STAFF = 'staff';

    /** @var list<string> */
    protected $fillable = [
        'ticket_id',
        'author',
        'user_id',
        'body',
        'media_id',
        'via',
    ];

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'media_id');
    }

    public function fromCustomer(): bool
    {
        return $this->author === self::AUTHOR_CUSTOMER;
    }
}
