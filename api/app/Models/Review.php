<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Catalog\ReviewStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * نظر مشتری روی یک محصول یا پکیج، با تأیید ادمین.
 *
 * چندریختی است (همان الگوی `mediable`): هم روی محصول باز می‌شود هم
 * پکیج، با یک جدول و یک کنترلر.
 *
 * @property int $id
 * @property string $reviewable_type
 * @property int $reviewable_id
 * @property int $customer_id
 * @property int $rating
 * @property string|null $body
 * @property ReviewStatus $status
 * @property-read Product|Package $reviewable
 * @property-read Customer $customer
 */
class Review extends Model
{
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = [
        'reviewable_type',
        'reviewable_id',
        'customer_id',
        'rating',
        'body',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'status' => ReviewStatus::class,
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @param  Builder<Review>  $query */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', ReviewStatus::Approved);
    }

    /**
     * تأیید، رد و حذف نظر تصمیم ادمین است و باید ردپا داشته باشد.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['rating', 'body', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('review');
    }
}
