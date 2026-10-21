<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Payments\ChequeStep;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * یک تصمیم درباره‌ی یک چک: چه کسی، کی، کدام مرحله را تأیید یا رد کرد.
 *
 * فقط اضافه می‌شود و هرگز عوض نمی‌شود؛ خط زمانی چک در پنل ادمین و
 * پاسخ «چه کسی صیادی این چک را تأیید کرد؟» از همین جدول می‌آید.
 *
 * @property int $id
 * @property int $payment_id
 * @property string $action submit | approve | reject
 * @property ChequeStep $step
 * @property int|null $user_id
 * @property string|null $note
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
class PaymentChequeEvent extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['payment_id', 'action', 'step', 'user_id', 'note'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'step' => ChequeStep::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
