<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\ChequeStep;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * یک پرداخت روی یک سفارش.
 *
 * @see docs/SPEC.md بخش ۱۴
 *
 * @property int $id
 * @property int $order_id
 * @property PaymentMethod $method
 * @property PaymentStatus $status
 * @property int $amount_rial
 * @property CarbonImmutable|null $paid_at
 * @property string|null $reference
 * @property string|null $card_last4
 * @property string|null $cheque_number
 * @property string|null $cheque_sayad_id
 * @property string|null $cheque_bank
 * @property CarbonImmutable|null $cheque_due_date
 * @property ChequeStatus|null $cheque_status
 * @property ChequeStep|null $cheque_step مرحله‌ی بررسی؛ خالی برای چک‌های پیش از مراحل
 * @property CarbonImmutable|null $bounced_at
 * @property CarbonImmutable|null $cheque_reminded_at
 * @property int|null $media_id
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $reject_reason
 * @property int|null $created_by
 * @property string|null $note
 */
class Payment extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'method',
        'status',
        'amount_rial',
        'paid_at',
        'reference',
        'card_last4',
        'cheque_number',
        'cheque_sayad_id',
        'cheque_bank',
        'cheque_due_date',
        'cheque_status',
        'cheque_step',
        'bounced_at',
        'cheque_reminded_at',
        'media_id',
        'reviewed_by',
        'reviewed_at',
        'reject_reason',
        'created_by',
        'note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'cheque_status' => ChequeStatus::class,
            'cheque_step' => ChequeStep::class,
            'amount_rial' => 'integer',
            'paid_at' => 'immutable_datetime',
            'cheque_due_date' => 'immutable_date',
            'bounced_at' => 'immutable_datetime',
            'cheque_reminded_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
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
     * @return BelongsTo<Media, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'media_id');
    }

    /**
     * خط زمانی تصمیم‌ها درباره‌ی این چک.
     *
     * @return HasMany<PaymentChequeEvent, $this>
     */
    public function chequeEvents(): HasMany
    {
        return $this->hasMany(PaymentChequeEvent::class)->orderBy('id');
    }

    /**
     * چک هنوز از مراحل بررسی نگذشته و نمی‌تواند به بانک برود.
     *
     * چکِ بی‌مرحله (پیش از این طرح) همیشه آماده است.
     */
    public function awaitsChequeReview(): bool
    {
        return $this->cheque_step !== null && $this->cheque_step !== ChequeStep::Received;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * این پرداخت چک **نقد نشده** است.
     *
     * فقط برای چکِ تأییدشده معنا دارد: چکی که حسابدار ردش کرده، اصلاً
     * پرداخت نیست و هشداری هم ندارد.
     */
    public function isUnclearedCheque(): bool
    {
        return $this->method === PaymentMethod::Cheque
            && $this->status === PaymentStatus::Approved
            && $this->cheque_status?->isUncleared() === true;
    }

    /**
     * پرداخت‌هایی که در مبلغ پرداخت‌شده سفارش شمرده می‌شوند.
     *
     * @param  Builder<Payment>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->where('status', PaymentStatus::Approved);
    }
}
