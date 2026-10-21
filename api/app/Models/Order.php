<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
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
 * @property int|null $cheque_max_days دورترین چک (روز از ثبت سفارش)
 * @property int|null $cheque_term_days تاریخ تسویه (رأس چک‌ها)؛ خالی برای سفارش‌های پیش از رأس
 * @property int|null $placed_by_user_id کارمندی که به‌جای مشتری ثبت کرده؛ خالی یعنی خود مشتری
 * @property bool $beyond_standard از سقف یا تاریخ یا نرخ استاندارد چک گذشته
 * @property list<string>|null $beyond_notes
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
        'placed_by_user_id',
        'group_id',
        'stage',
        'payment_mode',
        'cheque_portion_rial',
        'cheque_max_days',
        'cheque_term_days',
        'beyond_standard',
        'beyond_notes',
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
            'cheque_term_days' => 'integer',
            'beyond_standard' => 'boolean',
            'beyond_notes' => 'array',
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

    /** سهم نقدیِ سفارش چکی (مبلغ منهای سهم چکی)؛ برای سفارش نقدی کل مبلغ. */
    public function cashPortionRial(): int
    {
        return $this->isChequeOrder()
            ? max(0, $this->total_rial - $this->cheque_portion_rial)
            : $this->total_rial;
    }

    /** سفارش چکیِ بدون سهم نقدی: فقط با چک پرداخت می‌شود. */
    public function isChequeOnly(): bool
    {
        return $this->isChequeOrder() && $this->cashPortionRial() === 0;
    }

    /**
     * جمع پرداخت‌های غیررد‌شده (در انتظار + تأییدشده) یک سمت سفارش:
     * چک یا غیرچک (فیش، کارت‌به‌کارت، اعتبار).
     */
    public function nonRejectedRial(bool $cheque): int
    {
        return (int) $this->payments()
            ->reorder()
            ->where('status', '<>', PaymentStatus::Rejected->value)
            ->where('method', $cheque ? '=' : '<>', PaymentMethod::Cheque->value)
            ->sum('amount_rial');
    }

    /** جمع پرداخت‌های تأییدشده‌ی یک سمت سفارش (چک یا غیرچک). */
    public function approvedRial(bool $cheque): int
    {
        return (int) $this->payments()
            ->reorder()
            ->where('status', PaymentStatus::Approved->value)
            ->where('method', $cheque ? '=' : '<>', PaymentMethod::Cheque->value)
            ->sum('amount_rial');
    }

    /** جمع مبلغ چک‌های برگشتیِ این سفارش؛ بدهی‌ای که با روش دیگر هم می‌شود تسویه کرد. */
    public function bouncedChequeRial(): int
    {
        return (int) $this->payments()
            ->reorder()
            ->where('method', PaymentMethod::Cheque->value)
            ->where('cheque_status', ChequeStatus::Bounced->value)
            ->sum('amount_rial');
    }

    /**
     * سقف پرداخت‌های غیرچکی (فیش، کارت‌به‌کارت، اعتبار).
     *
     * سفارش نقدی: کل مبلغ. سفارش چکی: سهم نقدی به‌اضافه‌ی چک‌های
     * برگشتی — تا نشود با فیش و کارت، سهم چکی را بخورند، مگر چکی
     * برگشته باشد و بدهی‌اش تسویه شود.
     */
    public function nonChequeCapRial(): int
    {
        return $this->isChequeOrder()
            ? $this->cashPortionRial() + $this->bouncedChequeRial()
            : $this->total_rial;
    }

    /** سفارش پرداخت غیرچکی می‌پذیرد؟ (سفارش چکیِ فقط‌چک نه.) */
    public function acceptsNonChequePayments(): bool
    {
        return ! $this->isChequeOrder() || $this->nonChequeCapRial() > 0;
    }

    /** مبلغ چکی که هنوز باید ثبت شود: سهم چکی منهای چک‌های غیررد‌شده. */
    public function chequeDueRial(): int
    {
        if (! $this->isChequeOrder() || $this->stage->isFinal()) {
            return 0;
        }

        return max(0, min(
            $this->cheque_portion_rial - $this->nonRejectedRial(true),
            $this->payableRial(),
        ));
    }

    /**
     * مبلغ نقدی که هنوز باید پرداخت شود (فیش/کارت/اعتبار)، با احتساب
     * پرداخت‌های در انتظار و تأییدشده. بعد از برگشت چک، مبلغ برگشتی هم
     * به همین سمت اضافه می‌شود (نگاه کنید `nonChequeCapRial`).
     */
    public function cashDueRial(): int
    {
        if ($this->stage->isFinal()) {
            return 0;
        }

        return max(0, min(
            $this->nonChequeCapRial() - $this->nonRejectedRial(false),
            $this->payableRial(),
        ));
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
