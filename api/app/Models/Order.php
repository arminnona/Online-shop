<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Pricing\PaymentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * سفارش.
 *
 * @see docs/SPEC.md بخش ۱۲ و ۱۳
 *
 * @property int $id
 * @property string $number
 * @property int $customer_id
 * @property int $group_id
 * @property OrderStage $stage
 * @property PaymentType $payment_mode
 * @property int $cheque_portion_rial
 * @property int|null $cheque_max_days
 * @property int|null $address_id
 * @property string|null $ship_to_name
 * @property string|null $ship_to_province
 * @property string|null $ship_to_city
 * @property string|null $ship_to_address
 * @property string|null $ship_to_postal_code
 * @property string|null $ship_to_phone
 * @property int $items_gross_rial
 * @property int $items_net_rial
 * @property int $vat_rial
 * @property int $shipping_rial
 * @property int $credit_used_rial
 * @property int $total_rial
 * @property int $paid_rial
 * @property int $vat_rate_bp
 * @property int $earned_credit_rial
 * @property CarbonImmutable $placed_at
 * @property CarbonImmutable|null $payment_due_at
 * @property CarbonImmutable|null $overdue_notified_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $profit_recognized_at
 * @property string|null $cancel_reason
 * @property string|null $customer_note
 */
class Order extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'number',
        'idempotency_key',
        'customer_id',
        'group_id',
        'stage',
        'payment_mode',
        'cheque_portion_rial',
        'cheque_max_days',
        'address_id',
        'ship_to_name',
        'ship_to_province',
        'ship_to_city',
        'ship_to_address',
        'ship_to_postal_code',
        'ship_to_phone',
        'items_gross_rial',
        'items_net_rial',
        'vat_rial',
        'shipping_rial',
        'credit_used_rial',
        'total_rial',
        'paid_rial',
        'vat_rate_bp',
        'earned_credit_rial',
        'placed_at',
        'payment_due_at',
        'overdue_notified_at',
        'cancelled_at',
        'profit_recognized_at',
        'cancel_reason',
        'customer_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage' => OrderStage::class,
            'payment_mode' => PaymentType::class,
            'cheque_portion_rial' => 'integer',
            'cheque_max_days' => 'integer',
            'items_gross_rial' => 'integer',
            'items_net_rial' => 'integer',
            'vat_rial' => 'integer',
            'shipping_rial' => 'integer',
            'credit_used_rial' => 'integer',
            'total_rial' => 'integer',
            'paid_rial' => 'integer',
            'vat_rate_bp' => 'integer',
            'earned_credit_rial' => 'integer',
            'placed_at' => 'immutable_datetime',
            'payment_due_at' => 'immutable_datetime',
            'overdue_notified_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'profit_recognized_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<OrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }

    /**
     * @return HasMany<OrderStageChange, $this>
     */
    public function stageChanges(): HasMany
    {
        return $this->hasMany(OrderStageChange::class)->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /**
     * @return HasMany<CreditEntry, $this>
     */
    public function creditEntries(): HasMany
    {
        return $this->hasMany(CreditEntry::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<CustomerGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'group_id');
    }

    /** سفارش چکی است: کلش با قیمت چکی حساب شده و سهم چکی از سقف رزرو است. */
    public function isChequeOrder(): bool
    {
        return $this->payment_mode === PaymentType::Cheque;
    }

    /** سود و اعتبار این سفارش به‌حساب آمده (کامل پرداخت شده). */
    public function earningsRecognized(): bool
    {
        return $this->profit_recognized_at !== null;
    }

    /** مبلغی که هنوز پرداخت نشده. */
    public function outstandingRial(): int
    {
        return max(0, $this->total_rial - $this->paid_rial);
    }

    /**
     * مجموع پرداخت‌هایی که ثبت شده ولی هنوز بررسی نشده‌اند.
     *
     * این‌ها هنوز پول نیستند و در `paid_rial` نمی‌آیند، ولی برای
     * «چقدر هنوز می‌شود پرداخت کرد» حساب می‌شوند: دو فیش هم‌زمان، هر
     * کدام به‌تنهایی کل بدهی، نباید با هم از بدهی بیشتر شوند.
     */
    public function pendingRial(): int
    {
        return (int) $this->payments()
            ->reorder()
            ->where('status', PaymentStatus::Pending)
            ->sum('amount_rial');
    }

    /** مبلغی که هنوز می‌شود پرداخت ثبت کرد: بدهی منهای پرداخت‌های در انتظار بررسی. */
    public function payableRial(): int
    {
        return max(0, $this->outstandingRial() - $this->pendingRial());
    }

    /**
     * سفارش معوق است.
     *
     * **مشتق است و ذخیره نمی‌شود:** ستون جداگانه یعنی ردیفی که سرِ وقت
     * به‌روز نشده تا ابد دروغ بگوید.
     */
    public function isOverdue(): bool
    {
        return $this->payment_due_at !== null
            && $this->payment_due_at->isPast()
            && $this->outstandingRial() > 0
            && in_array($this->stage->value, OrderStage::awaitingPaymentValues(), true);
    }

    /**
     * سفارش چک پاس‌نشده دارد — برچسب قرمز SPEC بخش ۱۴.
     *
     * فقط چکِ **تأییدشده**: چکی که حسابدار ردش کرده پرداخت نیست و
     * هشداری هم ندارد.
     */
    public function hasUnclearedCheque(): bool
    {
        return $this->payments
            ->contains(fn (Payment $payment): bool => $payment->isUnclearedCheque());
    }

    /**
     * «در انتظار تسویه چک»: ارسال یا تحویل شده، ولی چکش هنوز نقد نشده.
     *
     * **مشتق است، نه مرحله:** کانبان و گذارها دست نمی‌خورند؛ سفارش در
     * مرحله‌ی «ارسال‌شده/تحویل‌شده» می‌ماند و فقط این برچسب را می‌گیرد.
     */
    public function isAwaitingChequeSettlement(): bool
    {
        return in_array($this->stage, [OrderStage::Shipped, OrderStage::Delivered], true)
            && $this->hasUnclearedCheque();
    }

    /**
     * همان قاعده‌ی `isAwaitingChequeSettlement`، در SQL.
     *
     * @param  Builder<Order>  $query
     */
    public function scopeAwaitingChequeSettlement(Builder $query): void
    {
        $query->whereIn('stage', [OrderStage::Shipped->value, OrderStage::Delivered->value])
            ->whereHas('payments', fn (Builder $payment) => $payment
                ->where('method', 'cheque')
                ->where('status', 'approved')
                ->whereNot('cheque_status', 'cleared'));
    }

    /**
     * سفارش‌های معوق — همان قاعده `isOverdue`، در SQL.
     *
     * دو جا نوشته شدن قاعده ریسک دارد، ولی جایگزینش کشیدن همه سفارش‌ها
     * به حافظه بود. تست هر دو را با هم می‌سنجد.
     *
     * @param  Builder<Order>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->whereNotNull('payment_due_at')
            ->where('payment_due_at', '<', now())
            ->whereColumn('paid_rial', '<', 'total_rial')
            ->whereIn('stage', OrderStage::awaitingPaymentValues());
    }
}
