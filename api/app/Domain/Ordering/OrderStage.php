<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Identity\Permissions;

/**
 * مراحل سفارش و گذارهای مجاز بینشان.
 *
 * ```
 * ثبت‌شده → در انتظار پرداخت → بررسی پرداخت → تأییدشده → جمع‌آوری
 *   → بسته‌بندی → ارسال‌شده → تحویل‌شده → بسته‌شده
 *        └──── لغو (دستی، تا قبل از ارسال) ────┘
 * ```
 *
 * نقشه گذارها **اینجا** است و نه در کنترلر: هر جایی که مرحله را عوض
 * می‌کند (پنل ادمین، تأیید پرداخت، دستور معوق) باید از یک قاعده تبعیت
 * کند. نقشه پراکنده یعنی یک مسیر فراموش شود و سفارش از «لغوشده» به
 * «ارسال‌شده» برود.
 *
 * دسترسی هر گذار هم همین‌جاست، طبق نگاشت SPEC بخش ۱۷.
 *
 * @see docs/SPEC.md بخش ۱۳ و ۱۷
 */
enum OrderStage: string
{
    case Placed = 'placed';

    case AwaitingPayment = 'awaiting_payment';

    case PaymentReview = 'payment_review';

    case Confirmed = 'confirmed';

    case Picking = 'picking';

    case Packing = 'packing';

    case Shipped = 'shipped';

    case Delivered = 'delivered';

    case Closed = 'closed';

    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Placed => 'ثبت‌شده',
            self::AwaitingPayment => 'در انتظار پرداخت',
            self::PaymentReview => 'بررسی پرداخت',
            self::Confirmed => 'تأییدشده',
            self::Picking => 'جمع‌آوری',
            self::Packing => 'بسته‌بندی',
            self::Shipped => 'ارسال‌شده',
            self::Delivered => 'تحویل‌شده',
            self::Closed => 'بسته‌شده',
            self::Cancelled => 'لغوشده',
        };
    }

    /**
     * مرحله‌هایی که از این مرحله می‌شود رفت.
     *
     * لغو تا **قبل از ارسال** ممکن است: پس از ارسال، کالا از انبار بیرون
     * رفته و برگشتش «مرجوعی» است نه لغو — دو کار مختلف با دو اثر مالی
     * مختلف.
     *
     * @return list<self>
     */
    public function nextStages(): array
    {
        return match ($this) {
            self::Placed => [self::AwaitingPayment, self::PaymentReview, self::Confirmed, self::Cancelled],
            self::AwaitingPayment => [self::PaymentReview, self::Confirmed, self::Cancelled],
            self::PaymentReview => [self::Confirmed, self::AwaitingPayment, self::Cancelled],
            self::Confirmed => [self::Picking, self::Cancelled],
            self::Picking => [self::Packing, self::Cancelled],
            self::Packing => [self::Shipped, self::Cancelled],
            self::Shipped => [self::Delivered],
            self::Delivered => [self::Closed],
            // پایانی‌ها: از اینجا جایی نیست
            self::Closed, self::Cancelled => [],
        };
    }

    public function canMoveTo(self $target): bool
    {
        return in_array($target, $this->nextStages(), true);
    }

    /** دسترسی لازم برای رفتن **به** این مرحله. */
    public function permissionToEnter(): string
    {
        return match ($this) {
            self::Placed => Permissions::ORDERS_VIEW,
            self::AwaitingPayment, self::PaymentReview => Permissions::PAYMENTS_REVIEW,
            self::Confirmed => Permissions::ORDERS_CONFIRM,
            self::Picking => Permissions::ORDERS_PICK,
            self::Packing => Permissions::ORDERS_PACK,
            self::Shipped => Permissions::ORDERS_SHIP,
            self::Delivered, self::Closed => Permissions::ORDERS_DELIVER,
            self::Cancelled => Permissions::ORDERS_CANCEL,
        };
    }

    /** سفارش در این مرحله تمام شده است. */
    public function isFinal(): bool
    {
        return $this === self::Closed || $this === self::Cancelled;
    }

    /**
     * موجودی این سفارش هنوز رزرو است.
     *
     * رزرو با **ارسال** به خروج واقعی تبدیل می‌شود و با **لغو** آزاد؛
     * در بقیه مرحله‌ها سر جایش است.
     */
    public function holdsReservation(): bool
    {
        return match ($this) {
            self::Shipped, self::Delivered, self::Closed, self::Cancelled => false,
            default => true,
        };
    }

    /** کالا از انبار بیرون رفته است. */
    public function hasShipped(): bool
    {
        return match ($this) {
            self::Shipped, self::Delivered, self::Closed => true,
            default => false,
        };
    }

    /**
     * مرحله‌هایی که «معوق» برایشان معنا دارد.
     *
     * سفارش ارسال‌شده یا لغوشده معوق نمی‌شود: یکی پولش را گرفته‌ایم یا
     * ریسکش را پذیرفته‌ایم، و آن یکی تمام شده است.
     *
     * @return list<string>
     */
    public static function awaitingPaymentValues(): array
    {
        return [
            self::Placed->value,
            self::AwaitingPayment->value,
            self::PaymentReview->value,
        ];
    }
}
